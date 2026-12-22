<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bgg_discovery_games', function (Blueprint $table) {
            $table->unsignedBigInteger('bgg_id')->primary();
            $table->string('name');
            $table->integer('year')->nullable();
            $table->unsignedInteger('rank')->nullable()->index();
            $table->decimal('rating', 4, 2)->nullable();
            $table->unsignedInteger('ratings_count')->nullable();
            $table->unsignedSmallInteger('min_players')->nullable();
            $table->unsignedSmallInteger('max_players')->nullable();
            $table->unsignedSmallInteger('min_playtime')->nullable();
            $table->unsignedSmallInteger('max_playtime')->nullable();
            $table->decimal('complexity', 3, 2)->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->text('categories')->nullable();
            $table->text('mechanisms')->nullable();
            $table->timestamp('details_at')->nullable();
            $table->timestamp('refresh_after')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('bgg_discovery_votes', function (Blueprint $table) {
            $table->unsignedBigInteger('bgg_id');
            $table->foreign('bgg_id')->references('bgg_id')->on('bgg_discovery_games')->cascadeOnDelete();
            $table->unsignedSmallInteger('players');
            $table->unsignedInteger('best_votes');
            $table->unsignedInteger('recommended_votes');
            $table->unsignedInteger('not_recommended_votes');
            $table->primary(['bgg_id', 'players']);
            $table->index('players');
        });

        Schema::create('bgg_purchase_candidates', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('bgg_id');
            $table->foreign('bgg_id')->references('bgg_id')->on('bgg_discovery_games')->cascadeOnDelete();
            $table->unsignedTinyInteger('priority')->default(2);
            $table->decimal('target_price', 8, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->primary(['user_id', 'bgg_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bgg_purchase_candidates');
        Schema::dropIfExists('bgg_discovery_votes');
        Schema::dropIfExists('bgg_discovery_games');
    }
};
