<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->foreignId('meetup_id')
                ->nullable()
                ->constrained('meetups')
                ->nullOnDelete();

            $table->unsignedTinyInteger('meetup_slot')
                ->nullable();

            $table->unique(
                ['meetup_id', 'meetup_slot'],
                'polls_meetup_slot_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->dropUnique('polls_meetup_slot_unique');
            $table->dropConstrainedForeignId('meetup_id');
            $table->dropColumn('meetup_slot');
        });
    }
};
