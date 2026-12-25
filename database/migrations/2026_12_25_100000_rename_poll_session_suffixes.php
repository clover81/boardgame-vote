<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Los turnos de una sesión se llaman «Primera partida» y «Segunda partida»
 * en toda la app. Las votaciones creadas antes terminaban en «· Juego 1» o
 * «· Juego 2»: se renombran para que no convivan los dos nombres.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('/\s*·\s*Juego\s*([12])\s*$/u', fn (string $slot) => $slot === '2' ? 'Segunda partida' : 'Primera partida');
    }

    public function down(): void
    {
        $this->rename('/\s*·\s*(Primera|Segunda) partida\s*$/u', fn (string $slot) => $slot === 'Segunda' ? 'Juego 2' : 'Juego 1');
    }

    /** @param  callable(string): string  $label */
    private function rename(string $pattern, callable $label): void
    {
        DB::table('polls')->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($polls) use ($pattern, $label) {
            foreach ($polls as $poll) {
                if (preg_match($pattern, $poll->name, $match) !== 1) {
                    continue;
                }

                $base = mb_substr(trim((string) preg_replace($pattern, '', $poll->name)), 0, 230);
                DB::table('polls')->where('id', $poll->id)->update(['name' => $base.' · '.$label($match[1])]);
            }
        });
    }
};
