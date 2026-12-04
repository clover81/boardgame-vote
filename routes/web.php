<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PollTieBreakController;
use App\Http\Controllers\PublicPollController;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ExpansionController;
use App\Http\Controllers\GameCollectionController;
use App\Http\Controllers\GameCollectionMembershipController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BggImportController;
use App\Http\Controllers\BggController;
/*
|--------------------------------------------------------------------------
| Rutas públicas
|--------------------------------------------------------------------------
*/


Route::get('/voy/{invitation}/{code}', [\App\Http\Controllers\PublicMeetupController::class, 'redirectGuest'])
    ->whereNumber('invitation')->where('code', '[A-Za-z0-9_-]{43}')
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->name('meetups.public.guest.short');

Route::prefix('invitation/{token}')
    ->where(['token' => '[a-f0-9]{64}'])
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\PublicMeetupController::class, 'show'])
            ->name('meetups.public.show');


        Route::get('/guest/{invitation}/{credential}', [\App\Http\Controllers\PublicMeetupController::class, 'showForGuest'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest');

        Route::post('/guest/{invitation}/{credential}/respond', [\App\Http\Controllers\PublicMeetupController::class, 'respondForGuest'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.respond');

        Route::post('/guest/{invitation}/{credential}/suggestions/{slot}', [\App\Http\Controllers\PublicMeetupController::class, 'saveSuggestions'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')->where('slot', '[12]')
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.guest.suggestions');

        Route::get('/guest/{invitation}/{credential}/suggestions/games/{game}', [\App\Http\Controllers\PublicMeetupController::class, 'suggestionGame'])
            ->whereNumber(['invitation', 'game'])->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest.suggestion-game');

        Route::get('/guest/{invitation}/{credential}/calendar', [\App\Http\Controllers\MeetupCalendarController::class, 'personalDownload'])
            ->whereNumber('invitation')->where('credential', '[a-f0-9]{64}')
            ->name('meetups.public.guest.calendar');

        Route::get('/calendar', [\App\Http\Controllers\MeetupCalendarController::class, 'publicDownload'])
            ->name('meetups.public.calendar');

        Route::post('/respond', [\App\Http\Controllers\PublicMeetupController::class, 'respond'])
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.respond');

        Route::post('/recover', [\App\Http\Controllers\PublicMeetupController::class, 'recover'])
            ->middleware('throttle:public-meetup-write')
            ->name('meetups.public.recover');
    });


// Registro privado mediante invitación personal.
Route::prefix('join/{token}')
    ->where(['token' => '[a-f0-9]{64}'])
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\PlayerInvitationController::class, 'show'])
            ->name('players.account.join');

        Route::get('/login', [\App\Http\Controllers\PlayerInvitationController::class, 'login'])
            ->name('players.account.login');

        Route::get('/verify', [\App\Http\Controllers\PlayerInvitationController::class, 'verify'])
            ->middleware('auth')
            ->name('players.account.verify');

        Route::post('/register', [\App\Http\Controllers\PlayerInvitationController::class, 'register'])
            ->middleware('throttle:5,1')
            ->name('players.account.register');
    });

Route::redirect('/', '/games')
    ->name('home');

/*
|--------------------------------------------------------------------------
| Votación pública
|--------------------------------------------------------------------------
*/

Route::get('/vota/{voteToken}', [PublicPollController::class, 'redirectParticipant'])
    ->where('voteToken', '[A-Za-z0-9]{1,64}')
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->name('vote.participant.short');

Route::get(
    '/vote/{token}/{voteToken}',
    [PublicPollController::class, 'showForParticipant']
)
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->name('vote.participant.show');

Route::get('/resultados/{token}', [PublicPollController::class, 'showSharedResults'])
    ->middleware([\App\Http\Middleware\ProtectPublicVote::class, 'signed:relative'])
    ->name('vote.results.show');

Route::get('/vote/{token}', fn () => abort(404))
    ->name('vote.participant.incomplete');

Route::post(
    '/vote/{token}/{voteToken}',
    [PublicPollController::class, 'voteForParticipant']
)
    ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
    ->middleware('throttle:public-vote-write')
    ->name('vote.participant.store');

Route::get(
    '/catalog/{token}',
    [\App\Http\Controllers\PublicCatalogController::class, 'index']
)->name('catalog.public');

Route::get(
    '/catalog/{token}/games/{game}',
    [\App\Http\Controllers\PublicCatalogController::class, 'show']
)
->whereNumber('game')
->name('catalog.games.show');

/*
|--------------------------------------------------------------------------
| Rutas privadas
|--------------------------------------------------------------------------
*/

Route::middleware(Authenticate::class)->group(function () {


    Route::patch('/meetups/{meetup}/open', [\App\Http\Controllers\MeetupStatusController::class, 'open'])
        ->whereNumber('meetup')
        ->name('meetups.open');

    Route::patch('/meetups/{meetup}/close', [\App\Http\Controllers\MeetupStatusController::class, 'close'])
        ->whereNumber('meetup')
        ->name('meetups.close');


    Route::patch('/meetups/{meetup}/cancel', [\App\Http\Controllers\MeetupStatusController::class, 'cancel'])
        ->whereNumber('meetup')
        ->name('meetups.cancel');

    Route::delete('/meetups/{meetup}', [\App\Http\Controllers\MeetupStatusController::class, 'destroy'])
        ->whereNumber('meetup')
        ->name('meetups.destroy');

    Route::patch('/meetups/{meetup}/guests/{invitation}', [\App\Http\Controllers\MeetupGuestController::class, 'update'])
        ->whereNumber(['meetup', 'invitation'])
        ->name('meetups.guests.update');

    Route::post('/meetups/{meetup}/guests/{invitation}/recovery', [\App\Http\Controllers\MeetupGuestController::class, 'regenerateLink'])
        ->whereNumber(['meetup', 'invitation'])
        ->name('meetups.guests.recovery');


    Route::get('/meetups/{meetup}/edit', [\App\Http\Controllers\MeetupController::class, 'edit'])
        ->whereNumber('meetup')
        ->name('meetups.edit');

    Route::get('/meetups/{meetup}/duplicate', [\App\Http\Controllers\MeetupController::class, 'duplicate'])
        ->whereNumber('meetup')
        ->name('meetups.duplicate');

    Route::patch('/meetups/{meetup}', [\App\Http\Controllers\MeetupController::class, 'update'])
        ->whereNumber('meetup')
        ->name('meetups.update');


    Route::get('/meetups/{meetup}/calendar', [\App\Http\Controllers\MeetupCalendarController::class, 'download'])
        ->whereNumber('meetup')
        ->name('meetups.calendar');

    // Partidas: organizacion privada de sesiones de juego.
    Route::get('/meetups', [\App\Http\Controllers\MeetupController::class, 'index'])
        ->name('meetups.index');

    Route::get('/meetups/create', [\App\Http\Controllers\MeetupController::class, 'create'])
        ->name('meetups.create');

    Route::post('/meetups', [\App\Http\Controllers\MeetupController::class, 'store'])
        ->name('meetups.store');

    Route::get('/meetups/{meetup}', [\App\Http\Controllers\MeetupController::class, 'show'])
        ->whereNumber('meetup')
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
        ->name('meetups.show');



    // Vinculaciones personales de jugadores y cuentas.
    Route::post('/players/{player}/account/invite', [\App\Http\Controllers\PlayerAccountLinkController::class, 'invite'])
        ->whereNumber('player')
        ->middleware('throttle:10,1')
        ->name('players.account.invite');

    Route::patch('/players/{player}/account', [\App\Http\Controllers\PlayerAccountLinkController::class, 'update'])
        ->whereNumber('player')
        ->name('players.account.update');

    Route::delete('/players/{player}/account/invitation', [\App\Http\Controllers\PlayerAccountLinkController::class, 'revokeInvitation'])
        ->whereNumber('player')
        ->name('players.account.invitation.revoke');

    Route::delete('/players/{player}/account', [\App\Http\Controllers\PlayerAccountLinkController::class, 'unlink'])
        ->whereNumber('player')
        ->name('players.account.unlink');

    Route::post('/join/{token}/accept', [\App\Http\Controllers\PlayerAccountLinkController::class, 'accept'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware([\App\Http\Middleware\ProtectPublicVote::class, 'throttle:10,1'])
        ->name('players.account.accept');

    Route::get('/group', [\App\Http\Controllers\GroupHistoryController::class, 'index'])
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
        ->name('group.index');

    Route::get('/group/activity', [\App\Http\Controllers\GroupActivityController::class, 'index'])
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
        ->name('group.activity');

    Route::get('/group/activity/{meetup}/invitation', [\App\Http\Controllers\GroupActivityController::class, 'invitation'])
        ->whereNumber('meetup')
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
        ->name('group.activity.invitation');

    Route::get('/group/statistics', [\App\Http\Controllers\GroupStatisticsController::class, 'index'])
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
        ->name('group.statistics');

    // Vista sencilla de estadisticas de la coleccion y partidas.
    Route::get('/statistics', [\App\Http\Controllers\SimpleStatisticsController::class, 'index'])
        ->middleware(\App\Http\Middleware\ProtectPublicVote::class)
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
        ->middleware('auth')
        ->name('dashboard');

    /*
    |--------------------------------------------------------------------------
    | Juegos
    |--------------------------------------------------------------------------
    */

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
        [PollController::class, 'updateVotingMode']
    )->name('polls.voting-mode.update');

    Route::post(
        '/polls/{poll}/candidates',
        [PollController::class, 'addCandidate']
    )->name('polls.candidates.store');

    Route::delete(
        '/polls/{poll}/candidates/{candidate}',
        [PollController::class, 'removeCandidate']
    )->whereNumber('candidate')->name('polls.candidates.destroy');

    Route::delete(
        '/polls/{poll}/participants/{participant}',
        [PollController::class, 'removeDraftParticipant']
    )->whereNumber('participant')->name('polls.participants.destroy');

    Route::post(
        '/polls/{poll}/confirmed-guests/{invitation}',
        [PollController::class, 'addConfirmedGuest']
    )->whereNumber('invitation')->name('polls.confirmed-guests.store');

    Route::patch(
        '/polls/{poll}/open',
        [PollController::class, 'open']
    )->name('polls.open');

    Route::patch(
        '/polls/{poll}/close',
        [PollController::class, 'close']
    )->name('polls.close');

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
    )->middleware(\App\Http\Middleware\ProtectPublicVote::class)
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
        [\App\Http\Controllers\FriendCollectionController::class, 'index']
    )->name('friends.collections.index');

    Route::get(
        '/friends/collections/{collection}/games/{game}',
        [\App\Http\Controllers\FriendCollectionController::class, 'show']
    )->whereNumber('game')->name('friends.collections.games.show');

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
