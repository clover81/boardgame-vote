<?php

use App\Http\Controllers\AppLaunchController;
use App\Http\Controllers\AvailabilityPollController;
use App\Http\Controllers\BggController;
use App\Http\Controllers\BggDiscoveryController;
use App\Http\Controllers\BggImportController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpansionController;
use App\Http\Controllers\FriendCollectionController;
use App\Http\Controllers\GameCollectionController;
use App\Http\Controllers\GameCollectionMembershipController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameWishlistController;
use App\Http\Controllers\GroupActivityController;
use App\Http\Controllers\GroupHistoryController;
use App\Http\Controllers\GroupStatisticsController;
use App\Http\Controllers\GuestAccountController;
use App\Http\Controllers\GuestPushController;
use App\Http\Controllers\MeetupCalendarController;
use App\Http\Controllers\MeetupController;
use App\Http\Controllers\MeetupGuestAccountController;
use App\Http\Controllers\MeetupGuestController;
use App\Http\Controllers\MeetupStatusController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\PlayerAccountLinkController;
use App\Http\Controllers\PlayerAlertsController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PlayerInvitationController;
use App\Http\Controllers\PlayerNotificationController;
use App\Http\Controllers\PlayerSelfController;
use App\Http\Controllers\PlayExportController;
use App\Http\Controllers\PollCandidateController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PollParticipantController;
use App\Http\Controllers\PollSettingsController;
use App\Http\Controllers\PollStatusController;
use App\Http\Controllers\PollTieBreakController;
use App\Http\Controllers\PublicAvailabilityController;
use App\Http\Controllers\PublicCatalogController;
use App\Http\Controllers\PublicMeetupController;
use App\Http\Controllers\PublicPollController;
use App\Http\Controllers\SimpleStatisticsController;
use App\Http\Controllers\WishlistSharingController;
use App\Http\Middleware\PrivateDiscovery;
use App\Http\Middleware\PrivateWhenAuthenticated;
use App\Http\Middleware\ProtectPublicVote;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\PlayerAlertsLink;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas públicas
|--------------------------------------------------------------------------
*/

// Arranque de la app instalada en el móvil.
Route::get('/app', [AppLaunchController::class, 'start'])->name('app.start');
Route::middleware([ProtectPublicVote::class, 'throttle:60,1'])->group(function () {
    Route::get('/app/{invitation}/{code}', [AppLaunchController::class, 'guest'])
        ->whereNumber('invitation')->where('code', '[A-Za-z0-9_-]{43}')
        ->name('app.guest');
    Route::get('/app/{invitation}/{code}/manifest.webmanifest', [AppLaunchController::class, 'manifest'])
        ->whereNumber('invitation')->where('code', '[A-Za-z0-9_-]{43}')
        ->name('app.guest.manifest');
});

// La app instalada sin sesión conocida vuelve a la última con el permiso del móvil.
Route::post('/app/resume', [AppLaunchController::class, 'resume'])
    ->middleware('throttle:30,1')
    ->name('app.resume');

// Enlace de avisos de un jugador (un solo uso): instalar la app y activar avisos.
Route::prefix('avisos/{player}/{token}')
    ->where(['player' => '[0-9]+', 'token' => PlayerAlertsLink::TOKEN_PATTERN])
    ->middleware([ProtectPublicVote::class, 'throttle:30,1'])
    ->group(function () {
        Route::get('/', [PlayerAlertsController::class, 'show'])->name('player-alerts.show');
        Route::get('/manifest.webmanifest', [PlayerAlertsController::class, 'manifest'])->name('player-alerts.manifest');
        Route::post('/push', [PlayerAlertsController::class, 'subscribe'])->name('player-alerts.subscribe');
    });

// «Buscar fecha entre todos»: enlace personal de cada invitado.
Route::prefix('fechas/{participant}/{code}')
    ->where(['participant' => '[0-9]+', 'code' => AvailabilityPersonalLink::CODE_PATTERN])
    ->middleware(ProtectPublicVote::class)
    ->group(function () {
        Route::get('/', [PublicAvailabilityController::class, 'show'])
            ->middleware('throttle:public-meetup-read')
            ->name('availability.guest');
        Route::put('/', [PublicAvailabilityController::class, 'save'])
            ->middleware('throttle:public-meetup-write')
            ->name('availability.guest.save');
    });

Route::get('/voy/{invitation}/{code}', [PublicMeetupController::class, 'redirectGuest'])
    ->whereNumber('invitation')->where('code', '[A-Za-z0-9_-]{43}')
    ->middleware(ProtectPublicVote::class)
    ->name('meetups.public.guest.short');

// Baja de los avisos por correo de las sesiones (enlace firmado del correo).
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/avisos/baja/{player}', [PlayerNotificationController::class, 'show'])
        ->whereNumber('player')
        ->name('player-notifications.unsubscribe');
    Route::post('/avisos/baja/{player}', [PlayerNotificationController::class, 'destroy'])
        ->whereNumber('player')
        ->name('player-notifications.unsubscribe.confirm');
});

// Calendario al que se suscribe el móvil: el enlace secreto es la credencial.
Route::get('calendario/{token}.ics', [CalendarFeedController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('calendar-feed.show');

Route::prefix('invitation/{token}')
    ->where(['token' => '[a-f0-9]{64}'])
    ->middleware(ProtectPublicVote::class)
    ->group(function () {
        Route::get('/', [PublicMeetupController::class, 'show'])
            ->name('meetups.public.show');

        Route::get('/guest/{invitation}/{credential}', [PublicMeetupController::class, 'showForGuest'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest');

        Route::post('/guest/{invitation}/{credential}/respond', [PublicMeetupController::class, 'respondForGuest'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.respond');

        Route::post('/guest/{invitation}/{credential}/suggestions/{slot}', [PublicMeetupController::class, 'saveSuggestions'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')->where('slot', '[012]')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.suggestions');

        Route::get('/guest/{invitation}/{credential}/suggestions/games/{game}', [PublicMeetupController::class, 'suggestionGame'])
            ->whereNumber(['invitation', 'game'])->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest.suggestion-game');

        Route::get('/guest/{invitation}/{credential}/journey', [PublicMeetupController::class, 'journeyStatus'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-read')
            ->name('meetups.public.guest.journey');

        Route::post('/guest/{invitation}/{credential}/polls/{poll}/vote', [PublicMeetupController::class, 'vote'])
            ->whereNumber(['invitation', 'poll'])->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-vote-write')
            ->name('meetups.public.guest.vote');

        Route::post('/guest/{invitation}/{credential}/account', [GuestAccountController::class, 'store'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.account');

        Route::post('/guest/{invitation}/{credential}/push', [GuestPushController::class, 'store'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.push.store');

        Route::delete('/guest/{invitation}/{credential}/push', [GuestPushController::class, 'destroy'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.push.destroy');

        // «Me apetece jugar»: siempre la cuenta de la sesión, nunca el enlace.
        Route::put('/guest/{invitation}/{credential}/me-apetece/{game}', [GameWishlistController::class, 'meetupUpdate'])
            ->whereNumber(['invitation', 'game'])->where('credential', '[a-f0-9]{64}')
            ->middleware([Authenticate::class, 'throttle:game-wishlist'])
            ->name('meetups.public.guest.wishlist.update');

        Route::delete('/guest/{invitation}/{credential}/me-apetece/{game}', [GameWishlistController::class, 'meetupDestroy'])
            ->whereNumber(['invitation', 'game'])->where('credential', '[a-f0-9]{64}')
            ->middleware([Authenticate::class, 'throttle:game-wishlist'])
            ->name('meetups.public.guest.wishlist.destroy');

        Route::post('/guest/{invitation}/{credential}/me-apetece', [GameWishlistController::class, 'meetupImport'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware([Authenticate::class, 'throttle:game-wishlist'])
            ->name('meetups.public.guest.wishlist.import');

        Route::get('/guest/{invitation}/{credential}/calendar', [MeetupCalendarController::class, 'personalDownload'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest.calendar');

        Route::get('/calendar', [MeetupCalendarController::class, 'publicDownload'])
            ->name('meetups.public.calendar');

        Route::post('/respond', [PublicMeetupController::class, 'respond'])
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.respond');

        Route::post('/recover', [PublicMeetupController::class, 'recover'])
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.recover');
    });

// Registro privado mediante invitación personal.
Route::prefix('join/{token}')
    ->where(['token' => '[a-f0-9]{64}'])
    ->middleware(ProtectPublicVote::class)
    ->group(function () {
        Route::get('/', [PlayerInvitationController::class, 'show'])
            ->name('players.account.join');

        Route::get('/login', [PlayerInvitationController::class, 'login'])
            ->name('players.account.login');

        Route::get('/verify', [PlayerInvitationController::class, 'verify'])
            ->middleware('auth')
            ->name('players.account.verify');

        Route::post('/register', [PlayerInvitationController::class, 'register'])
            ->middleware('throttle:5,1')
            ->name('players.account.register');
    });

Route::redirect('/', '/dashboard')
    ->name('home');

/*
|--------------------------------------------------------------------------
| Votación pública
|--------------------------------------------------------------------------
*/

Route::get('/vota/{voteToken}', [PublicPollController::class, 'redirectParticipant'])
    ->where('voteToken', '[A-Za-z0-9]{1,64}')
    ->middleware(ProtectPublicVote::class)
    ->name('vote.participant.short');

Route::get(
    '/vote/{token}/{voteToken}',
    [PublicPollController::class, 'showForParticipant']
)
    ->middleware(ProtectPublicVote::class)
    ->name('vote.participant.show');

Route::get('/resultados/{token}', [PublicPollController::class, 'showSharedResults'])
    ->middleware([ProtectPublicVote::class, 'signed:relative'])
    ->name('vote.results.show');

Route::get('/vote/{token}', fn () => abort(404))
    ->name('vote.participant.incomplete');

Route::post(
    '/vote/{token}/{voteToken}',
    [PublicPollController::class, 'voteForParticipant']
)
    ->middleware(ProtectPublicVote::class)
    ->middleware('throttle:public-vote-write')
    ->name('vote.participant.store');

Route::get(
    '/catalog/{token}',
    [PublicCatalogController::class, 'index']
)->middleware(PrivateWhenAuthenticated::class)->name('catalog.public');

Route::get(
    '/catalog/{token}/games/{game}',
    [PublicCatalogController::class, 'show']
)
    ->whereNumber('game')
    ->middleware(PrivateWhenAuthenticated::class)
    ->name('catalog.games.show');

// «Me apetece jugar» desde el catálogo público: solo con sesión iniciada.
Route::middleware([Authenticate::class, 'throttle:game-wishlist'])->group(function () {
    Route::put('/catalog/{token}/me-apetece/{game}', [GameWishlistController::class, 'catalogUpdate'])
        ->whereNumber('game')
        ->name('catalog.wishlist.update');

    Route::delete('/catalog/{token}/me-apetece/{game}', [GameWishlistController::class, 'catalogDestroy'])
        ->whereNumber('game')
        ->name('catalog.wishlist.destroy');

    Route::post('/catalog/{token}/me-apetece', [GameWishlistController::class, 'catalogImport'])
        ->name('catalog.wishlist.import');

    Route::put('/friends/collections/{collection}/me-apetece/{game}', [GameWishlistController::class, 'friendUpdate'])
        ->whereNumber('game')
        ->name('friends.collections.wishlist.update');

    Route::delete('/friends/collections/{collection}/me-apetece/{game}', [GameWishlistController::class, 'friendDestroy'])
        ->whereNumber('game')
        ->name('friends.collections.wishlist.destroy');

    Route::post('/friends/collections/{collection}/me-apetece', [GameWishlistController::class, 'friendImport'])
        ->name('friends.collections.wishlist.import');

    // ¿Ve el organizador la lista del amigo en su ficha? Lo decide el amigo.
    Route::put('/me-apetece/compartir', [WishlistSharingController::class, 'update'])
        ->name('wishlist.sharing.update');
});

/*
|--------------------------------------------------------------------------
| Rutas privadas
|--------------------------------------------------------------------------
*/

Route::middleware(Authenticate::class)->group(function () {

    // «Buscar fecha entre todos», lado del organizador.
    Route::prefix('availability')->name('availability.')->group(function () {
        Route::get('/', [AvailabilityPollController::class, 'index'])->name('index');
        Route::get('/create', [AvailabilityPollController::class, 'create'])->name('create');
        Route::post('/', [AvailabilityPollController::class, 'store'])->name('store');
        Route::whereNumber(['availability', 'respondent'])->group(function () {
            Route::get('/{availability}', [AvailabilityPollController::class, 'show'])->name('show');
            Route::get('/{availability}/edit', [AvailabilityPollController::class, 'edit'])->name('edit');
            Route::patch('/{availability}', [AvailabilityPollController::class, 'update'])->name('update');
            Route::delete('/{availability}', [AvailabilityPollController::class, 'destroy'])->name('destroy');
            Route::patch('/{availability}/close', [AvailabilityPollController::class, 'close'])->name('close');
            Route::patch('/{availability}/reopen', [AvailabilityPollController::class, 'reopen'])->name('reopen');
            Route::patch('/{availability}/cancel', [AvailabilityPollController::class, 'cancel'])->name('cancel');
            Route::put('/{availability}/participants/{respondent}', [AvailabilityPollController::class, 'respond'])->name('respond');
            Route::post('/{availability}/participants/{respondent}/link', [AvailabilityPollController::class, 'regenerateLink'])->name('link');
            Route::get('/{availability}/convert', [AvailabilityPollController::class, 'convertPreview'])->name('convert.preview');
            Route::post('/{availability}/convert', [AvailabilityPollController::class, 'convert'])->name('convert');
        });
    });

    Route::patch('/meetups/{meetup}/open', [MeetupStatusController::class, 'open'])
        ->whereNumber('meetup')
        ->name('meetups.open');

    Route::patch('/meetups/{meetup}/close', [MeetupStatusController::class, 'close'])
        ->whereNumber('meetup')
        ->name('meetups.close');

    Route::patch('/meetups/{meetup}/cancel', [MeetupStatusController::class, 'cancel'])
        ->whereNumber('meetup')
        ->name('meetups.cancel');
    Route::patch('/meetups/{meetup}/voting', [MeetupStatusController::class, 'voting'])
        ->whereNumber('meetup')
        ->name('meetups.voting');

    Route::delete('/meetups/{meetup}', [MeetupStatusController::class, 'destroy'])
        ->whereNumber('meetup')
        ->name('meetups.destroy');

    Route::post('/meetups/{meetup}/guests/{invitation}/account-invitation', [MeetupGuestAccountController::class, 'store'])
        ->whereNumber(['meetup', 'invitation'])
        ->middleware('throttle:20,1')
        ->name('meetups.guests.account-invitation');

    Route::patch('/meetups/{meetup}/guests/{invitation}', [MeetupGuestController::class, 'update'])
        ->whereNumber(['meetup', 'invitation'])
        ->name('meetups.guests.update');

    Route::post('/meetups/{meetup}/guests/{invitation}/recovery', [MeetupGuestController::class, 'regenerateLink'])
        ->whereNumber(['meetup', 'invitation'])
        ->name('meetups.guests.recovery');

    Route::get('/meetups/{meetup}/edit', [MeetupController::class, 'edit'])
        ->whereNumber('meetup')
        ->name('meetups.edit');

    Route::get('/meetups/{meetup}/duplicate', [MeetupController::class, 'duplicate'])
        ->whereNumber('meetup')
        ->name('meetups.duplicate');

    Route::patch('/meetups/{meetup}', [MeetupController::class, 'update'])
        ->whereNumber('meetup')
        ->name('meetups.update');

    Route::get('/meetups/{meetup}/calendar', [MeetupCalendarController::class, 'download'])
        ->whereNumber('meetup')
        ->name('meetups.calendar');

    // Partidas: organizacion privada de sesiones de juego.
    Route::get('/meetups', [MeetupController::class, 'index'])
        ->name('meetups.index');

    Route::get('/meetups/create', [MeetupController::class, 'create'])
        ->name('meetups.create');

    Route::post('/meetups', [MeetupController::class, 'store'])
        ->name('meetups.store');

    Route::get('/meetups/{meetup}', [MeetupController::class, 'show'])
        ->whereNumber('meetup')
        ->middleware(ProtectPublicVote::class)
        ->name('meetups.show');

    // Vinculaciones personales de jugadores y cuentas.
    Route::post('/players/{player}/account/invite', [PlayerAccountLinkController::class, 'invite'])
        ->whereNumber('player')
        ->middleware('throttle:10,1')
        ->name('players.account.invite');

    Route::patch('/players/{player}/account', [PlayerAccountLinkController::class, 'update'])
        ->whereNumber('player')
        ->name('players.account.update');

    Route::delete('/players/{player}/account/invitation', [PlayerAccountLinkController::class, 'revokeInvitation'])
        ->whereNumber('player')
        ->name('players.account.invitation.revoke');

    Route::delete('/players/{player}/account', [PlayerAccountLinkController::class, 'unlink'])
        ->whereNumber('player')
        ->name('players.account.unlink');

    // El organizador marca qué jugador es él, para participar como uno más.
    Route::post('/players/{player}/self', [PlayerSelfController::class, 'store'])
        ->whereNumber('player')
        ->name('players.self.store');

    Route::delete('/players/{player}/self', [PlayerSelfController::class, 'destroy'])
        ->whereNumber('player')
        ->name('players.self.destroy');

    // Avisos en el móvil del jugador.
    Route::post('/players/{player}/alerts-link', [PlayerAlertsController::class, 'issue'])
        ->whereNumber('player')
        ->middleware('throttle:10,1')
        ->name('players.alerts.issue');

    Route::delete('/players/{player}/alerts-devices', [PlayerAlertsController::class, 'removeDevices'])
        ->whereNumber('player')
        ->name('players.alerts.devices.destroy');

    Route::post('/join/{token}/push', [PlayerInvitationController::class, 'push'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware([ProtectPublicVote::class, 'throttle:10,1'])
        ->name('players.account.push');

    Route::post('/join/{token}/accept', [PlayerAccountLinkController::class, 'accept'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware([ProtectPublicVote::class, 'throttle:10,1'])
        ->name('players.account.accept');

    Route::get('/group', [GroupHistoryController::class, 'index'])
        ->middleware(ProtectPublicVote::class)
        ->name('group.index');

    Route::get('/group/activity', [GroupActivityController::class, 'index'])
        ->middleware(ProtectPublicVote::class)
        ->name('group.activity');

    Route::get('/group/availability/{availability}', [PublicAvailabilityController::class, 'fromAccount'])
        ->whereNumber('availability')
        ->middleware(ProtectPublicVote::class)
        ->name('group.availability');

    Route::get('/group/activity/{meetup}/invitation', [GroupActivityController::class, 'invitation'])
        ->whereNumber('meetup')
        ->middleware(ProtectPublicVote::class)
        ->name('group.activity.invitation');

    Route::get('/group/statistics', [GroupStatisticsController::class, 'index'])
        ->middleware(ProtectPublicVote::class)
        ->name('group.statistics');

    // Vista sencilla de estadisticas de la coleccion y partidas.
    Route::get('/statistics', [SimpleStatisticsController::class, 'index'])
        ->middleware(ProtectPublicVote::class)
        ->name('statistics.index');

    // Compatibilidad con enlaces guardados de las estadísticas anteriores.
    Route::redirect('/statistics/decisions', '/statistics');
    Route::redirect('/statistics/games', '/statistics');

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/dashboard',
        [DashboardController::class, 'index']
    )
        ->middleware(['auth', PrivateWhenAuthenticated::class])
        ->name('dashboard');

    /*
    |--------------------------------------------------------------------------
    | Juegos
    |--------------------------------------------------------------------------
    */

    Route::middleware(PrivateDiscovery::class)
        ->prefix('discover')
        ->name('discovery.')
        ->group(function () {
            Route::get('/', [BggDiscoveryController::class, 'index'])->name('index');
            Route::post('/index', [BggDiscoveryController::class, 'import'])->middleware('throttle:3,1,discovery-index')->name('import');
            Route::get('/search', [BggDiscoveryController::class, 'search'])->middleware('throttle:10,1,discovery-bgg')->name('search');
            Route::post('/games', [BggDiscoveryController::class, 'add'])->middleware('throttle:10,1,discovery-bgg')->name('add');
            Route::put('/purchases/{bggId}', [BggDiscoveryController::class, 'save'])->whereNumber('bggId')->middleware('throttle:60,1,discovery-purchases')->name('save');
            Route::delete('/purchases/{bggId}', [BggDiscoveryController::class, 'destroy'])->whereNumber('bggId')->middleware('throttle:60,1,discovery-purchases')->name('destroy');
        });

    Route::get(
        '/games/bgg/search',
        [BggController::class, 'search']
    )->name('games.bgg.search');

    Route::get(
        '/games/bgg/{bggId}',
        [BggController::class, 'show']
    )
        ->whereNumber('bggId')
        ->name('games.bgg.show');

    Route::get(
        '/games/{game}/bgg-expansions',
        [BggController::class, 'expansions']
    )->name('games.bgg.expansions');

    Route::post(
        '/games/{game}/bgg-expansions/{bggId}',
        [BggController::class, 'importExpansion']
    )
        ->whereNumber('bggId')
        ->name('games.bgg.expansions.import');

    Route::get(
        '/games/{game}/bgg-link/search',
        [BggController::class, 'searchForExistingGame']
    )->name('games.bgg-link.search');

    Route::post(
        '/games/{game}/bgg-link/{bggId}',
        [BggController::class, 'linkExistingGame']
    )
        ->whereNumber('bggId')
        ->name('games.bgg-link.store');

    Route::get(
        '/games',
        [GameController::class, 'index']
    )->name('games.index');

    Route::get(
        '/games/create',
        [GameController::class, 'create']
    )->name('games.create');

    Route::post(
        '/games',
        [GameController::class, 'store']
    )->name('games.store');

    Route::get(
        '/games/import/bgg/search',
        [
            BggImportController::class,
            'search',
        ]
    )->name('games.search-bgg');

    Route::get(
        '/games/import/bgg',
        [
            BggImportController::class,
            'preview',
        ]
    )->name('games.import-bgg');

    Route::get(
        '/games/{game}',
        [GameController::class, 'show']
    )->name('games.show');

    Route::get(
        '/games/{game}/edit',
        [GameController::class, 'edit']
    )->name('games.edit');

    Route::put(
        '/games/{game}',
        [GameController::class, 'update']
    )->name('games.update');

    Route::delete(
        '/games/{game}',
        [GameController::class, 'destroy']
    )->name('games.destroy');

    Route::put(
        '/games/{game}/collections',
        [
            GameCollectionMembershipController::class,
            'update',
        ]
    )->name('games.collections.update');

    Route::post(
        '/games/{game}/collections/attach',
        [
            GameCollectionMembershipController::class,
            'attach',
        ]
    )->name('games.collections.attach');

    Route::delete(
        '/games/{game}/collections/{collection}',
        [GameController::class, 'detachCollection']
    )->name('games.collections.detach');

    /*
    |--------------------------------------------------------------------------
    | Expansiones
    |--------------------------------------------------------------------------
    */

    Route::post(
        '/games/{game}/expansions',
        [ExpansionController::class, 'store']
    )->name('expansions.store');

    Route::patch(
        '/games/{game}/expansions/{expansion}',
        [ExpansionController::class, 'update']
    )->name('games.expansions.update');

    Route::delete(
        '/games/{game}/expansions/{expansion}',
        [ExpansionController::class, 'destroy']
    )->name('games.expansions.destroy');

    /*
    |--------------------------------------------------------------------------
    | Votaciones
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/polls',
        [PollController::class, 'index']
    )->name('polls.index');

    Route::get(
        '/polls/create',
        [PollController::class, 'create']
    )->name('polls.create');

    Route::post(
        '/polls',
        [PollController::class, 'store']
    )->name('polls.store');

    Route::get(
        '/polls/recommendations',
        [
            PollController::class,
            'recommendations',
        ]
    )->name(
        'polls.recommendations'
    );

    Route::get(
        '/polls/wishlist-matches',
        [PollController::class, 'wishlistMatches']
    )->name('polls.wishlist-matches');

    Route::get(
        '/polls/{poll}',
        [PollController::class, 'show']
    )->name('polls.show');

    Route::post(
        '/polls/{poll}/tie-break',
        [PollTieBreakController::class, 'store']
    )->name('polls.tie-break.store');

    Route::post(
        '/polls/{poll}/tie-break/draw',
        [PollTieBreakController::class, 'draw']
    )->name('polls.tie-break.draw');

    Route::delete(
        '/polls/{poll}',
        [PollController::class, 'destroy']
    )->name('polls.destroy');

    Route::patch(
        '/polls/{poll}/voting-mode',
        [PollSettingsController::class, 'updateVotingMode']
    )->name('polls.voting-mode.update');

    Route::post(
        '/polls/{poll}/candidates',
        [PollCandidateController::class, 'store']
    )->name('polls.candidates.store');

    Route::delete(
        '/polls/{poll}/candidates/{candidate}',
        [PollCandidateController::class, 'destroy']
    )->whereNumber('candidate')->name('polls.candidates.destroy');

    Route::delete(
        '/polls/{poll}/participants/{participant}',
        [PollParticipantController::class, 'destroy']
    )->whereNumber('participant')->name('polls.participants.destroy');

    Route::post(
        '/polls/{poll}/confirmed-guests/{invitation}',
        [PollParticipantController::class, 'storeConfirmedGuest']
    )->whereNumber('invitation')->name('polls.confirmed-guests.store');

    Route::patch(
        '/polls/{poll}/open',
        [PollStatusController::class, 'open']
    )->name('polls.open');

    Route::patch(
        '/polls/{poll}/close',
        [PollStatusController::class, 'close']
    )->name('polls.close');

    Route::patch(
        '/polls/{poll}/deadline',
        [PollSettingsController::class, 'updateDeadline']
    )->name('polls.deadline');

    Route::get(
        '/polls/{poll}/register-play',
        [PlayController::class, 'createFromPoll']
    )->name('plays.create-from-poll');

    /*
    |--------------------------------------------------------------------------
    | Partidas jugadas
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/plays',
        [PlayController::class, 'index']
    )->name('plays.index');

    // Descargar el historial en CSV (una copia propia o para una hoja de cálculo).
    Route::get('/plays/exportar', PlayExportController::class)
        ->middleware('throttle:10,1')
        ->name('plays.export');

    Route::get(
        '/plays/create',
        [PlayController::class, 'create']
    )->name('plays.create');

    Route::post(
        '/plays',
        [PlayController::class, 'store']
    )->name('plays.store');

    Route::get(
        '/plays/{play}/edit',
        [PlayController::class, 'edit']
    )->name('plays.edit');

    Route::put(
        '/plays/{play}',
        [PlayController::class, 'update']
    )->name('plays.update');

    Route::delete(
        '/plays/{play}',
        [PlayController::class, 'destroy']
    )->name('plays.destroy');

    /*
    |--------------------------------------------------------------------------
    | Jugadores
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/players',
        [PlayerController::class, 'index']
    )->name('players.index');

    Route::get(
        '/players/create',
        [PlayerController::class, 'create']
    )->name('players.create');

    Route::post(
        '/players',
        [PlayerController::class, 'store']
    )->name('players.store');

    Route::get(
        '/players/{player}/edit',
        [PlayerController::class, 'edit']
    )->name('players.edit');

    Route::patch(
        '/players/{player}',
        [PlayerController::class, 'update']
    )->name('players.update');

    Route::get(
        '/players/{player}',
        [
            PlayerController::class,
            'show',
        ]
    )->middleware(ProtectPublicVote::class)
        ->name('players.show');

    Route::patch(
        '/players/{player}/toggle',
        [PlayerController::class, 'toggle']
    )->name('players.toggle');

    /*
    |--------------------------------------------------------------------------
    | Colecciones
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/collections',
        [GameCollectionController::class, 'index']
    )->name('collections.index');

    // Consulta de colecciones ajenas, accesible solo con sesion iniciada.
    // Rutas independientes de las acciones privadas de modificacion.
    Route::get(
        '/friends/collections/{collection}',
        [FriendCollectionController::class, 'index']
    )->middleware(PrivateWhenAuthenticated::class)->name('friends.collections.index');

    Route::get(
        '/friends/collections/{collection}/games/{game}',
        [FriendCollectionController::class, 'show']
    )->whereNumber('game')->middleware(PrivateWhenAuthenticated::class)
        ->name('friends.collections.games.show');

    Route::post(
        '/collections',
        [GameCollectionController::class, 'store']
    )->name('collections.store');

    Route::patch(
        '/collections/{collection}/default',
        [
            GameCollectionController::class,
            'makeDefault',
        ]
    )->name('collections.default');

    Route::patch(
        '/collections/{collection}/public',
        [GameCollectionController::class, 'togglePublic']
    )->name('collections.public.toggle');

    Route::get(
        '/collections/{collection}/bgg/preview',
        [GameCollectionController::class, 'bggPreview']
    )->name('collections.bgg.preview');

    Route::post(
        '/collections/{collection}/bgg/sync',
        [GameCollectionController::class, 'syncBgg']
    )->name('collections.bgg.sync');

    Route::post(
        '/collections/{collection}/bgg/remove/{game}',
        [GameCollectionController::class, 'confirmBggRemoval']
    )->name('collections.bgg.remove');

    Route::post(
        '/collections/{collection}/bgg/remove-expansion/{expansion}',
        [GameCollectionController::class, 'confirmBggExpansionRemoval']
    )->name('collections.bgg.remove-expansion');

    Route::delete(
        '/collections/{collection}',
        [
            GameCollectionController::class,
            'destroy',
        ]
    )->name('collections.destroy');

});

/*
|--------------------------------------------------------------------------
| Configuración del starter
|--------------------------------------------------------------------------
*/

require __DIR__.'/settings.php';
