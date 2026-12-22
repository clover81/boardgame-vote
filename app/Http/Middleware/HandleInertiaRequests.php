<?php

namespace App\Http\Middleware;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Services\GroupAccessService;
use App\Services\GroupStatisticsService;
use App\Services\GuestPushSender;
use App\Support\UiPalette;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'can_discover_games' => $user?->canEditSharedCatalog() === true,
            'ui_palette' => UiPalette::for($user),
            'can_access_group' => fn () => $user !== null
                && app(GroupAccessService::class)
                    ->canAccess($user),
            // Amigo con cuenta que no organiza nada: el menú se queda en lo suyo.
            'guest_only_nav' => fn () => $user !== null
                && app(GroupStatisticsService::class)->linkedPlayer($user) !== null
                && ! Player::query()->where('created_by', $user->id)->exists()
                && ! Meetup::query()->where('created_by', $user->id)->exists()
                && ! Poll::query()->where('created_by', $user->id)->exists()
                && ! Play::query()->where('created_by', $user->id)->exists(),
            'auth' => [
                // Compartir solo los datos de cuenta necesarios en Vue.
                'user' => $user ? Arr::only($user->toArray(), [
                    'id',
                    'name',
                    'email',
                    'email_verified_at',
                    'created_at',
                    'updated_at',
                    'avatar',
                ]) : null,
            ],
            // Una cuenta puede representar de forma explícita un jugador de
            // otra colección. Solo compartimos su color, nunca sus datos privados.
            'profile_player_color' => fn () => $request->user()?->profilePlayer?->color,

            // Colores guardados de los jugadores propios para toda la interfaz privada.
            'player_colors' => fn () => $request->user()
                ? Player::query()
                    ->where('created_by', $request->user()->id)
                    ->whereNotNull('color')
                    ->get(['name', 'color'])
                    ->mapWithKeys(fn ($player) => [mb_strtolower(trim($player->name), 'UTF-8') => $player->color])
                    ->all()
                : [],
            // Clave pública para activar las notificaciones de la cuenta.
            'push_public_key' => fn () => $user ? GuestPushSender::publicKey() : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
