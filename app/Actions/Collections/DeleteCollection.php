<?php

namespace App\Actions\Collections;

use App\Models\GameCollection;
use Illuminate\Support\Facades\DB;

/**
 * Elimina una colección que no es la predeterminada ni se está
 * sincronizando con BGG. Si no se puede, devuelve el motivo.
 */
final class DeleteCollection
{
    public function handle(int $ownerId, GameCollection $collection): ?string
    {
        return DB::transaction(function () use ($ownerId, $collection): ?string {
            // Mantener el mismo orden de bloqueo que MakeDefaultCollection.
            $owner = DB::table('users')
                ->where('id', $ownerId)
                ->lockForUpdate()
                ->first();

            abort_unless($owner !== null, 403);

            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            // Comprobar el estado actual bajo bloqueo.
            if ($current->is_default) {
                return 'No puedes eliminar la colección predeterminada. Marca primero otra colección como predeterminada.';
            }

            if (in_array(
                $current->bgg_sync_status,
                ['pending', 'running'],
                true
            )) {
                return 'No puedes eliminar esta colección mientras se sincroniza con BGG. Espera a que termine.';
            }

            $current->delete();

            return null;
        }, 3);
    }
}
