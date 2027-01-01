<?php

namespace App\Http\Controllers;

use App\Actions\Availability\ChangeAvailabilityStatus;
use App\Actions\Availability\ConvertAvailabilityToMeetup;
use App\Actions\Availability\CreateAvailabilityPoll;
use App\Actions\Availability\SaveAvailability;
use App\Actions\Availability\UpdateAvailabilityPoll;
use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\Player;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\Availability\AvailabilityPollForm;
use App\Support\Availability\AvailabilityPollList;
use App\Support\Availability\AvailabilityPollPresenter;
use App\Support\Availability\StaleAvailabilityOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Buscar fecha entre todos», lado del organizador. Todo se limita a las
 * consultas de su cuenta: las ajenas dan 404.
 */
class AvailabilityPollController extends Controller
{
    /** Todas las consultas: pendientes, recibidas e historial. */
    public function index(Request $request): Response
    {
        return Inertia::render('availability/index', AvailabilityPollList::all($request->user()));
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(Request $request, CreateAvailabilityPoll $create): RedirectResponse
    {
        $poll = $create->handle($request->user(), AvailabilityPollForm::validated($request));

        return redirect()->route('availability.show', $poll)->with('success', 'Consulta creada. Comparte los enlaces.');
    }

    public function show(Request $request, int $poll): Response
    {
        $poll = $this->own($request, $poll);
        $presenter = new AvailabilityPollPresenter($poll);

        return Inertia::render('availability/show', [
            'poll' => $presenter->summary(),
            'windows' => $presenter->windows(),
            'participants' => $presenter->participants(withLinks: true),
            'options' => $presenter->options(12),
            'heat' => $presenter->heat(),
            'meetup' => $poll->meetup()->first(['id', 'name', 'status', 'starts_on'])?->only(['id', 'name', 'status']),
            'organizer' => $request->user()->name,
        ]);
    }

    public function edit(Request $request, int $poll): Response
    {
        $poll = $this->own($request, $poll);
        abort_unless(in_array($poll->status, ['open', 'closed'], true), 403);

        return $this->form($request, $poll);
    }

    public function update(Request $request, int $poll, UpdateAvailabilityPoll $update): RedirectResponse
    {
        $model = $this->own($request, $poll);
        $update->handle($request->user(), $model->id, AvailabilityPollForm::validated($request, $model));

        return redirect()->route('availability.show', $model->id)->with('success', 'Consulta actualizada.');
    }

    /** El organizador marca su disponibilidad o la de alguien que se la ha dicho por otro medio. */
    public function respond(Request $request, int $poll, int $participant, SaveAvailability $save): RedirectResponse
    {
        // Primero la propiedad: otra cuenta recibe 404, no errores de validación.
        $this->own($request, $poll);
        $userId = $request->user()->id;

        $saved = $save->handle(function () use ($userId, $poll, $participant) {
            $model = AvailabilityPoll::query()->whereKey($poll)->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            return [$model, AvailabilityParticipant::query()->whereKey($participant)
                ->where('availability_poll_id', $model->id)->lockForUpdate()->firstOrFail()];
        }, $request->only(['ranges', 'unavailable', 'version', 'revision']), byOrganizer: true);

        return back()->with('success', $saved->is_organizer ? 'Tu disponibilidad está guardada.' : "Disponibilidad de {$saved->display_name} guardada.");
    }

    public function regenerateLink(Request $request, int $poll, int $participant): RedirectResponse
    {
        $model = $this->own($request, $poll);

        DB::transaction(function () use ($model, $participant) {
            AvailabilityPoll::query()->whereKey($model->id)->lockForUpdate()->first();
            $guest = AvailabilityParticipant::query()->whereKey($participant)
                ->where('availability_poll_id', $model->id)->where('is_organizer', false)
                ->lockForUpdate()->firstOrFail();
            AvailabilityPersonalLink::rotate($guest);
        });

        return back()->with('success', 'Enlace nuevo. El anterior ya no funciona.');
    }

    public function close(Request $request, int $poll, ChangeAvailabilityStatus $status): RedirectResponse
    {
        $status->close($request->user(), $poll);

        return back()->with('success', 'Consulta cerrada. Ya puedes elegir fecha.');
    }

    public function reopen(Request $request, int $poll, ChangeAvailabilityStatus $status): RedirectResponse
    {
        $status->reopen($request->user(), $poll);

        return back()->with('success', 'Consulta abierta de nuevo.');
    }

    public function cancel(Request $request, int $poll, ChangeAvailabilityStatus $status): RedirectResponse
    {
        $status->cancel($request->user(), $poll);

        return back()->with('success', 'Consulta cancelada.');
    }

    public function destroy(Request $request, int $poll): RedirectResponse
    {
        $model = $this->own($request, $poll);

        DB::transaction(function () use ($model) {
            AvailabilityPoll::query()->whereKey($model->id)->lockForUpdate()->first()?->delete();
        });

        return redirect()->route('meetups.index')->with('success', 'Consulta eliminada.');
    }

    /** Resumen antes de crear la sesión: fecha, invitados y su disponibilidad previa. */
    public function convertPreview(Request $request, int $poll): Response|RedirectResponse
    {
        $model = $this->own($request, $poll);

        if ($model->meetup_id !== null) {
            return redirect()->route('meetups.show', $model->meetup_id);
        }

        $presenter = new AvailabilityPollPresenter($model);
        $key = $request->query('opcion');
        $options = $presenter->options();

        if ($options === []) {
            return redirect()->route('availability.show', $model->id)->with('error', 'Aún no hay ninguna opción para crear la sesión.');
        }

        // Sin opción pedida, la mejor. Con una que ya no existe, nunca otra en
        // su lugar: se vuelve a las opciones para elegir con lo actual.
        $option = is_string($key) && $key !== '' ? collect($options)->firstWhere('key', $key) : $options[0];

        if ($option === null) {
            return redirect()->route('availability.show', $model->id)->with('error', StaleAvailabilityOption::MESSAGE);
        }

        $active = Player::query()->where('created_by', $request->user()->id)->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return Inertia::render('availability/convert', [
            'poll' => $presenter->summary(),
            'option' => $option,
            'windows' => $presenter->windows(),
            'participants' => array_map(fn (array $participant) => [
                ...$participant,
                'can_invite' => $participant['player_id'] !== null && in_array($participant['player_id'], $active, true),
                'link' => null,
            ], $presenter->participants()),
        ]);
    }

    public function convert(Request $request, int $poll, ConvertAvailabilityToMeetup $convert): RedirectResponse
    {
        $model = $this->own($request, $poll);
        $validated = $request->validate([
            'option' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:150'],
            'player_ids' => ['required', 'array', 'min:1', 'max:100'],
            'player_ids.*' => ['required', 'integer', 'distinct'],
        ], ['player_ids.required' => 'Elige al menos a una persona.']);

        try {
            [$meetup, $created] = $convert->handle(
                $request->user(),
                $model->id,
                $validated['option'],
                array_values(array_map('intval', $validated['player_ids'])),
                trim($validated['name']),
            );
        } catch (StaleAvailabilityOption $stale) {
            return redirect()->route('availability.show', $model->id)->with('error', $stale->getMessage());
        }

        return redirect()->route('meetups.show', $meetup)->with('success', $created
            ? 'Sesión creada en borrador. Revisa los detalles y ábrela para que confirmen asistencia.'
            : 'Esta consulta ya tenía su sesión.');
    }

    private function own(Request $request, int $poll): AvailabilityPoll
    {
        return AvailabilityPoll::query()->whereKey($poll)->where('created_by', $request->user()->id)->firstOrFail();
    }

    private function form(Request $request, ?AvailabilityPoll $poll): Response
    {
        $user = $request->user();
        $participants = $poll?->participants()->get();
        $invited = $participants?->whereNotNull('player_id')->where('is_organizer', false)->pluck('player_id')->map(fn ($id) => (int) $id)->values()->all() ?? [];

        $players = Player::query()
            ->where('created_by', $user->id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $invited))
            ->when($user->self_player_id !== null, fn ($query) => $query->whereKeyNot($user->self_player_id))
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return Inertia::render('availability/create', [
            'players' => $players,
            'selfName' => $user->self_player_id !== null ? Player::query()->whereKey($user->self_player_id)->value('name') ?? $user->name : $user->name,
            'today' => now(AvailabilityPollForm::TIMEZONE)->toDateString(),
            'maxDate' => now(AvailabilityPollForm::TIMEZONE)->addMonthsNoOverflow(AvailabilityPollForm::MAX_MONTHS_AHEAD)->toDateString(),
            'maxDays' => AvailabilityPollForm::MAX_DAYS,
            'submissionKey' => (string) Str::uuid(),
            'editingId' => $poll?->id,
            'initial' => $poll === null ? null : [
                'name' => $poll->name,
                'description' => $poll->description,
                'min_duration_minutes' => $poll->min_duration_minutes,
                'responses_close_at' => $poll->responses_close_at?->setTimezone(AvailabilityPollForm::TIMEZONE)->format('Y-m-d\TH:i'),
                'days' => $poll->windows()->get()->map(fn ($window) => [
                    'date' => $window->local_date->toDateString(),
                    'start' => $window->start_time,
                    'end' => $window->end_time,
                ])->values()->all(),
                'player_ids' => $invited,
                'include_self' => $participants?->contains('is_organizer', true) ?? true,
                'responded_player_ids' => $participants?->whereNotNull('responded_at')->whereNotNull('player_id')->pluck('player_id')->map(fn ($id) => (int) $id)->values()->all() ?? [],
            ],
        ]);
    }
}
