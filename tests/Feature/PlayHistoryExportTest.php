<?php

use App\Models\Expansion;
use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;

function exportRows(string $csv): array
{
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $lines = preg_split("/\r?\n/", trim(substr($csv, 3)));

    return array_map(fn (string $line) => str_getcsv($line, ';', '"', ''), $lines);
}

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->game = Game::create(['name' => 'Catan', 'min_players' => 3, 'max_players' => 4]);
});

test('descarga el historial propio, una fila por jugador, en orden de fecha', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $bea = Player::create(['created_by' => $this->owner->id, 'name' => 'Bea', 'is_active' => true]);
    $expansion = Expansion::create(['game_id' => $this->game->id, 'name' => 'Navegantes']);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado de juegos', 'starts_on' => '2026-11-07', 'status' => 'closed']);

    $later = Play::create(['created_by' => $this->owner->id, 'game_id' => $this->game->id, 'expansion_id' => $expansion->id, 'meetup_id' => $meetup->id, 'played_at' => '2026-11-07', 'notes' => 'Muy reñida; ¡revancha!']);
    $later->players()->attach([$ana->id => ['is_winner' => true, 'score' => 10.5], $bea->id => ['is_winner' => false, 'score' => -2]]);

    $coop = Game::create(['name' => 'Pandemic', 'min_players' => 2, 'max_players' => 4]);
    $earlier = Play::create(['created_by' => $this->owner->id, 'game_id' => $coop->id, 'played_at' => '2026-10-01', 'team_result' => 'won', 'team_score' => 3]);
    $earlier->players()->attach([$ana->id => ['is_winner' => false]]);

    $alone = Play::create(['created_by' => $this->owner->id, 'game_id' => $this->game->id, 'played_at' => '2026-12-01']);

    // De otra cuenta: no sale.
    Play::create(['created_by' => User::factory()->create()->id, 'game_id' => $this->game->id, 'played_at' => '2026-11-10', 'notes' => 'ajena']);

    $response = $this->actingAs($this->owner)->get('/plays/exportar')->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toContain('clover-partidas-');

    $rows = exportRows($response->streamedContent());

    expect($rows[0])->toBe(['Partida', 'Fecha', 'Juego', 'Expansión', 'Sesión', 'Jugador', 'Ganó', 'Puntuación', 'Resultado del equipo', 'Puntuación del equipo', 'Notas'])
        ->and(array_slice($rows, 1))->toBe([
            [(string) $earlier->id, '01/10/2026', 'Pandemic', '', '', 'Ana', '', '', 'Ganado', '3', ''],
            [(string) $later->id, '07/11/2026', 'Catan', 'Navegantes', 'Sábado de juegos', 'Ana', 'Sí', '10,5', '', '', 'Muy reñida; ¡revancha!'],
            [(string) $later->id, '07/11/2026', 'Catan', 'Navegantes', 'Sábado de juegos', 'Bea', 'No', '-2', '', '', 'Muy reñida; ¡revancha!'],
            [(string) $alone->id, '01/12/2026', 'Catan', '', '', '', '', '', '', '', ''],
        ]);
});

test('los textos que una hoja de cálculo tomaría por fórmula se protegen', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => '=HYPERLINK("http://x")', 'is_active' => true]);
    $play = Play::create(['created_by' => $this->owner->id, 'game_id' => $this->game->id, 'played_at' => '2026-11-07', 'notes' => '+1 a la revancha']);
    $play->players()->attach([$player->id => ['is_winner' => true]]);

    $rows = exportRows($this->actingAs($this->owner)->get('/plays/exportar')->streamedContent());

    expect($rows[1][5])->toBe('\'=HYPERLINK("http://x")')
        ->and($rows[1][10])->toBe("'+1 a la revancha");
});

test('sin partidas sale solo la cabecera, y sin sesión no se descarga', function () {
    $rows = exportRows($this->actingAs($this->owner)->get('/plays/exportar')->streamedContent());
    expect($rows)->toHaveCount(1);

    auth()->logout();
    $this->get('/plays/exportar')->assertRedirect('/login');
});

test('cada partida se exporta según su modalidad guardada, sin derrotas inventadas', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $bea = Player::create(['created_by' => $this->owner->id, 'name' => 'Bea', 'is_active' => true]);
    $coop = Game::create(['name' => 'Pandemic', 'min_players' => 2, 'max_players' => 4]);

    // Cooperativa con cero puntos del equipo y sin victoria ni derrota.
    $teamZero = Play::create(['created_by' => $this->owner->id, 'game_id' => $coop->id, 'played_at' => '2026-10-01', 'team_score' => 0]);
    $teamZero->players()->attach([$ana->id => ['is_winner' => false], $bea->id => ['is_winner' => false]]);

    // Con jugadores pero sin ningún resultado registrado.
    $empty = Play::create(['created_by' => $this->owner->id, 'game_id' => $this->game->id, 'played_at' => '2026-10-02']);
    $empty->players()->attach([$ana->id => ['is_winner' => false]]);

    // Individual con puntos pero sin ganador marcado.
    $noWinner = Play::create(['created_by' => $this->owner->id, 'game_id' => $this->game->id, 'played_at' => '2026-10-03']);
    $noWinner->players()->attach([$ana->id => ['is_winner' => false, 'score' => 0], $bea->id => ['is_winner' => false, 'score' => 7]]);

    $rows = exportRows($this->actingAs($this->owner)->get('/plays/exportar')->streamedContent());

    expect(array_slice($rows, 1))->toBe([
        [(string) $teamZero->id, '01/10/2026', 'Pandemic', '', '', 'Ana', '', '', '', '0', ''],
        [(string) $teamZero->id, '01/10/2026', 'Pandemic', '', '', 'Bea', '', '', '', '0', ''],
        [(string) $empty->id, '02/10/2026', 'Catan', '', '', 'Ana', '', '', '', '', ''],
        [(string) $noWinner->id, '03/10/2026', 'Catan', '', '', 'Ana', '', '0', '', '', ''],
        [(string) $noWinner->id, '03/10/2026', 'Catan', '', '', 'Bea', '', '7', '', '', ''],
    ]);
});
