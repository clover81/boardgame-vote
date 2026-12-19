<?php

namespace App\Actions\Collections;

use App\Models\GameCollection;
use Illuminate\Support\Facades\DB;

/**
 * Marca una colección como la predeterminada de su propietario y quita la
 * marca de las demás.
 */
final class MakeDefaultCollection
{
    public function handle(int $ownerId, GameCollection $collection): void
    {
        DB::transaction(function () use ($ownerId, $collection) {
            // Serializar los cambios de colección predeterminada
            // y las eliminaciones del mismo propietario.
            $owner = DB::table('users')
                ->where('id', $ownerId)
                ->lockForUpdate()
                ->first();

            abort_unless($owner !== null, 403);

            // El modelo recibido por la ruta puede estar desactualizado.
            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            GameCollection::query()
                ->where('created_by', $ownerId)
                ->where('id', '<>', $current->id)
                ->where('is_default', '<>', 0)
                ->update(['is_default' => false]);

            // Normalizar tambien una marca historica distinta de 0 y 1.
            // Una actualizacion directa evita que el cast booleano oculte el cambio.
            GameCollection::query()
                ->whereKey($current->id)
                ->where('is_default', '<>', 1)
                ->update(['is_default' => true]);
        }, 3);
    }
}
