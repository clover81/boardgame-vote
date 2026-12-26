<?php

namespace App\Providers;

use App\Passkeys\LoggedPasskeyRegistrationRequest;
use App\Passkeys\LoggedPasskeyVerificationRequest;
use App\Passkeys\LoggedStorePasskey;
use App\Passkeys\LoggedVerifyPasskey;
use App\Support\AccountPushDevice;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Las claves de acceso anotan en el registro el motivo real de cada
        // fallo; el paquete solo devuelve un mensaje genérico.
        $this->app->bind(PasskeyRegistrationRequest::class, LoggedPasskeyRegistrationRequest::class);
        $this->app->bind(PasskeyVerificationRequest::class, LoggedPasskeyVerificationRequest::class);
        $this->app->bind(StorePasskey::class, LoggedStorePasskey::class);
        $this->app->bind(VerifyPasskey::class, LoggedVerifyPasskey::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Al cerrar sesión, este móvil deja de recibir los avisos de la cuenta.
        Event::listen(Logout::class, [AccountPushDevice::class, 'detachOnLogout']);

        // Limitar escrituras publicas sin afectar a las consultas.
        RateLimiter::for('public-meetup-write', function (Request $request) {
            return Limit::perMinute(30)->by((string) $request->ip());
        });

        // Consultas periódicas del enlace personal para detectar fases nuevas.
        // Un grupo entero puede compartir la misma IP (misma wifi).
        RateLimiter::for('public-meetup-read', function (Request $request) {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        // «Me apetece jugar»: por cuenta, con margen para pulsaciones rápidas.
        RateLimiter::for('game-wishlist', function (Request $request) {
            return Limit::perMinute(120)->by('wishlist:'.($request->user()->id ?? $request->ip()));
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
