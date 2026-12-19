<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Me apetece jugar»: lista privada de juegos de cada cuenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->timestamps();

            // Un juego solo puede estar una vez en la lista de cada cuenta.
            $table->unique(['user_id', 'game_id']);
            $table->index('game_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_wishlist_items');
    }
};
