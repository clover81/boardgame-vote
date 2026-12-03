<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetup_game_suggestions', function (Blueprint $table) {
            $table->foreignId('meetup_invitation_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('meetup_slot');
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->primary(['meetup_invitation_id', 'meetup_slot', 'game_id'], 'meetup_game_suggestions_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meetup_game_suggestions');
    }
};
