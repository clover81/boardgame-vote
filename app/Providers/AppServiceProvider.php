<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Nightwatch\Facades\Nightwatch;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Nightwatch identifica al usuario de un error sin enviar su correo.
        Nightwatch::user(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
        ]);

        // Limitar escrituras publicas sin afectar a las consultas.
        RateLimiter::for('public-meetup-write', function (Request $request) {
            return Limit::perMinute(30)->by((string) $request->ip());
        });

        // Consultas periódicas del enlace personal para detectar fases nuevas.
        // Un grupo entero puede compartir la misma IP (misma wifi).
        RateLimiter::for('public-meetup-read', function (Request $request) {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('public-vote-write', function (Request $request) {
            return Limit::perMinute(60)->by((string) $request->ip());
        });

        RateLimiter::for('game-descriptions-ai', function () {
            return [
                Limit::perMinute(4)
                    ->by('game-descriptions-minute'),

                Limit::perDay(30)
                    ->by('game-descriptions-day'),
            ];
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
