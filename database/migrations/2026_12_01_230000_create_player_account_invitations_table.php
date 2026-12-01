<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_account_invitations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('player_id')
                ->unique()
                ->constrained('players')
                ->cascadeOnDelete();

            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->boolean('share_statistics')->default(true);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_account_invitations');
    }
};
