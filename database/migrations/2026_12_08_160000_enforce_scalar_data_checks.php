<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @return array<literal-string, array{literal-string, literal-string}> */
    private function checks(): array
    {
        return [
            'votes_position_check' => ['votes', 'position BETWEEN 1 AND 3'],
            'polls_ranking_slots_check' => ['polls', 'ranking_slots IS NULL OR ranking_slots BETWEEN 1 AND 3'],
            'plays_team_result_check' => ['plays', "team_result IS NULL OR team_result IN ('won', 'lost')"],
            'collections_bgg_status_check' => ['game_collections', "bgg_sync_status IN ('idle', 'pending', 'running', 'completed', 'failed')"],
            'meetups_status_check' => ['meetups', "status IN ('draft', 'open', 'closed', 'cancelled')"],
            'suggestions_slot_check' => ['meetup_game_suggestions', 'meetup_slot IN (1, 2)'],
        ];
    }

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // Verificar todos los datos antes de modificar el esquema.
        foreach ($this->checks() as $name => [$table, $condition]) {
            if (DB::table($table)->whereRaw('NOT ('.$condition.')')->exists()) {
                throw new RuntimeException('Datos incompatibles con '.$name.'. Revisar antes de migrar.');
            }
        }

        // MySQL confirma cada ALTER por separado: permitir reintentos.
        foreach ($this->checks() as $name => [$table, $condition]) {
            $existing = $this->constraint($table, $name);

            if ($existing === null) {
                DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$condition})");
            } elseif ($existing === 'NO') {
                DB::statement("ALTER TABLE `{$table}` ALTER CHECK `{$name}` ENFORCED");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (array_reverse($this->checks(), true) as $name => [$table]) {
            if ($this->constraint($table, $name) !== null) {
                DB::statement("ALTER TABLE `{$table}` DROP CHECK `{$name}`");
            }
        }
    }

    private function constraint(string $table, string $name): ?string
    {
        $value = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->value('ENFORCED');

        return $value === null ? null : (string) $value;
    }
};
