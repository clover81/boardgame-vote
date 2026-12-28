<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Avisos de problemas que envían los usuarios desde la app. Se guardan aquí
 * para que ninguno se pierda aunque falle el correo o la notificación.
 *
 * En producción (MySQL 8):
 * - Solo crea una tabla nueva: no toca datos existentes ni bloquea nada.
 * - Se aplica con `php artisan migrate --force` antes del código nuevo.
 * - Se deshace con `php artisan migrate:rollback --step=1`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problem_reports', function (Blueprint $table) {
            $table->id();
            // Si se borra la cuenta, el aviso se conserva sin autor.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('message');
            $table->string('page', 2048)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['resolved_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('problem_reports');
    }
};
