<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * «Buscar fecha entre todos»: consultas de disponibilidad, separadas de las
 * sesiones mientras no haya fecha. Los instantes se guardan en UTC; el día
 * local (Europe/Madrid) solo agrupa y se muestra.
 *
 * En producción (MySQL 8):
 * - Solo crea tablas nuevas: no toca datos existentes ni bloquea nada.
 * - Se aplica con `php artisan migrate --force` antes del código nuevo.
 * - Se deshace con `php artisan migrate:rollback --step=1`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            // Para qué se busca fecha. Hoy solo «meetup»; el motor no depende de ello.
            $table->string('purpose', 20)->default('meetup');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('timezone', 64)->default('Europe/Madrid');
            $table->unsignedSmallInteger('min_duration_minutes')->nullable();
            $table->unsignedTinyInteger('slot_minutes')->default(30);
            $table->string('status', 20)->default('open');
            $table->timestamp('responses_close_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('closed_notice_sent_at')->nullable();
            $table->char('public_token', 64)->unique();
            $table->uuid('submission_key');
            // Sube cuando el organizador cambia días u horarios.
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('meetup_id')->nullable()->unique()->constrained('meetups')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'submission_key']);
            $table->index(['created_by', 'status']);
            $table->index(['status', 'responses_close_at']);
        });

        Schema::create('availability_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('availability_poll_id')->constrained()->cascadeOnDelete();
            $table->date('local_date');
            // Horario tal como lo escribió el organizador; el fin puede ser del día siguiente.
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();

            $table->unique(['availability_poll_id', 'local_date']);
        });

        Schema::create('availability_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('availability_poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name', 100);
            $table->string('color', 20)->nullable();
            // El propio organizador, que también marca su disponibilidad.
            $table->boolean('is_organizer')->default(false);
            $table->string('response_token_hash', 64)->nullable();
            $table->timestamp('responded_at')->nullable();
            // «No puedo ningún día»: respondido, sin ninguna franja.
            $table->boolean('unavailable')->default(false);
            // Respondido por el organizador en su nombre (por otros medios).
            $table->boolean('answered_by_organizer')->default(false);
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();

            $table->unique(['availability_poll_id', 'player_id']);
        });

        Schema::create('availability_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('availability_participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('availability_window_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('state', 10);
            $table->timestamps();

            $table->index(['availability_window_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_ranges');
        Schema::dropIfExists('availability_participants');
        Schema::dropIfExists('availability_windows');
        Schema::dropIfExists('availability_polls');
    }
};
