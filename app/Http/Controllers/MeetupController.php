<?php

namespace App\Http\Controllers;

use App\Actions\Meetups\CreateMeetup;
use App\Actions\Meetups\UpdateMeetup;
use App\Models\Meetup;
use App\Support\MeetupForm;
use App\Support\MeetupFormPage;
use App\Support\MeetupIndexPage;
use App\Support\MeetupShowPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class MeetupController extends Controller
{
    public function index(Request $request): Response
    {
        return MeetupIndexPage::render($request);
    }

    public function create(Request $request): Response
    {
        return MeetupFormPage::create($request);
    }

    public function store(Request $request, CreateMeetup $createMeetup): RedirectResponse
    {
        [$validated, $deadline] = MeetupForm::validated($request);

        $meetup = $createMeetup->handle($request->user()->id, $validated, $deadline);

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('success', 'Quedada guardada correctamente.');
    }

    public function show(Request $request, Meetup $meetup): Response
    {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        return MeetupShowPage::render($request, $meetup);
    }

    public function edit(
        Request $request,
        Meetup $meetup
    ): Response {
        abort_unless(
            $meetup->created_by === $request->user()->id
            && MeetupForm::canEdit($meetup),
            403
        );

        return MeetupFormPage::edit($request, $meetup);
    }

    public function duplicate(
        Request $request,
        Meetup $meetup
    ): Response {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        return MeetupFormPage::duplicate($request, $meetup);
    }

    public function update(
        Request $request,
        Meetup $meetup,
        UpdateMeetup $updateMeetup
    ): RedirectResponse {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        $updateMeetup->handle($request, $meetup);

        $next = route('meetups.show', $meetup);
        if ($request->query('volver') === 'asistencia') {
            return redirect()->to($next.'#asistencia')
                ->with('meetup_attendance_updated', $meetup->id);
        }

        return redirect()->to($next)->with('success', 'Quedada actualizada.');
    }
}
