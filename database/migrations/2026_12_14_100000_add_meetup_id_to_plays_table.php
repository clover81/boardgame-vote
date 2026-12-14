<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quedada sin votación a la que pertenece una partida manual.
 *
 * Antes se deducía por organizador y fecha, y dos quedadas el mismo día
 * mostraban las partidas de ambas. Solo se enlazan las partidas existentes
 * cuando ese día hay exactamente una quedada sin votación: las dudosas se
 * quedan sin quedada en lugar de asignarse mal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->foreignId('meetup_id')->nullable()->after('poll_id')->constrained()->nullOnDelete();
        });

        $meetups = DB::table('meetups')
            ->where('skip_voting', true)
            ->whereIn('status', ['open', 'closed'])
            ->get(['id', 'created_by', 'starts_on'])
            ->groupBy(fn ($meetup) => $meetup->created_by.'|'.substr((string) $meetup->starts_on, 0, 10));

        foreach ($meetups as $sameDay) {
            if ($sameDay->count() !== 1) {
                continue;
            }

            $meetup = $sameDay->first();

            DB::table('plays')
                ->where('created_by', $meetup->created_by)
                ->whereNull('poll_id')
                ->whereNull('meetup_id')
                ->whereDate('played_at', substr((string) $meetup->starts_on, 0, 10))
                ->update(['meetup_id' => $meetup->id]);
        }
    }

    public function down(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meetup_id');
        });
    }
};
