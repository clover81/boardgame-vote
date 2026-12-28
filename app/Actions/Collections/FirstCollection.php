<?php

namespace App\Actions\Collections;

use App\Models\GameCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Colección personal que se crea al guardar el primer juego de una cuenta
 * sin colecciones, como avisa el formulario. Nunca al registrarse ni al
 * visitar una pantalla.
 *
 * Se llama dentro de la transacción que guarda el juego: si el guardado
 * falla, no queda una colección vacía.
 */
final class FirstCollection
{
    public const NAME = 'Mi colección';

    /** @throws ValidationException */
    public static function resolve(int $userId): int
    {
        // Las pestañas de la misma cuenta esperan aquí su turno, sobre la
        // fila de la cuenta, que siempre existe. Bloquear solo el rango vacío
        // de sus colecciones provoca interbloqueos en MySQL al insertar.
        DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');

        // Lectura con bloqueo: en MySQL ve lo que otra pestaña acaba de
        // confirmar, aunque la transacción empezara antes.
        $existing = self::owned($userId);

        if ($existing->isEmpty()) {
            try {
                // Punto de guardado: si otra pestaña la creó a la vez, el
                // índice único (cuenta, nombre) frena esta y la transacción
                // del juego sigue adelante.
                return DB::transaction(fn (): int => (int) GameCollection::query()->create([
                    'created_by' => $userId,
                    'name' => self::NAME,
                    'is_default' => true,
                ])->id);
            } catch (UniqueConstraintViolationException) {
                $existing = self::owned($userId);
            }
        }

        // Dos envíos del primer juego: los dos acaban en la misma colección.
        $first = $existing->firstWhere('name', self::NAME);

        if ($first !== null) {
            return (int) $first->id;
        }

        // El formulario se abrió sin colecciones, pero ya tiene otras:
        // que elija dónde guardarlo.
        throw ValidationException::withMessages([
            'collection_ids' => 'Ya tienes colecciones. Elige en cuál guardar el juego.',
        ]);
    }

    /** @return Collection<int, GameCollection> */
    private static function owned(int $userId): Collection
    {
        return GameCollection::query()
            ->where('created_by', $userId)
            ->lockForUpdate()
            ->get(['id', 'name'])
            ->toBase();
    }
}
