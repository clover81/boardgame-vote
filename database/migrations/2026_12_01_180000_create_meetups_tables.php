<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetups', function (Blueprint $table) {
            $table->id();

            $table->foreignId('created_by')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('name');
            $table->date('starts_on');
            $table->string('timezone', 64)->default('Europe/Madrid');

            $table->time('first_game_time')->nullable();
            $table->boolean('has_second_game')->default(false);
            $table->time('second_game_time')->nullable();

            $table->boolean('has_dinner')->default(false);
            $table->time('dinner_time')->nullable();

            $table->text('description')->nullable();
            $table->timestamp('response_deadline_at')->nullable();

            $table->string('status', 20)->default('draft');
            $table->string('public_token', 64)->unique();

            $table->boolean('notify_by_email')->default(true);
            $table->uuid('submission_key')->nullable();

            $table->timestamps();

            $table->index(['created_by', 'starts_on']);
            $table->unique(['created_by', 'submission_key']);
        });

        Schema::create('meetup_invitations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('meetup_id')
                ->constrained('meetups')
                ->cascadeOnDelete();

            $table->foreignId('player_id')
                ->nullable()
                ->constrained('players')
                ->nullOnDelete();

            $table->string('display_name');
            $table->string('color', 30)->nullable();

            // null = sin respuesta o actividad no disponible.
            // yes / no / maybe = respuesta del invitado.
            $table->string('first_game', 10)->nullable();
            $table->string('second_game', 10)->nullable();
            $table->string('dinner', 10)->nullable();

            $table->text('comment')->nullable();
            $table->timestamp('responded_at')->nullable();

            $table->string('response_token_hash', 64)
                ->nullable()
                ->unique();

            $table->timestamps();

            $table->unique(['meetup_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meetup_invitations');
        Schema::dropIfExists('meetups');
    }
};
