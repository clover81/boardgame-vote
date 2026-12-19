<?php

namespace App\Actions\Collections;

use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Comparte una colección en el catálogo público del propietario o la vuelve
 * privada. Al compartir la primera se crea el enlace del catálogo.
 */
final class SetCollectionVisibility
{
    public function handle(int $ownerId, GameCollection $collection, bool $isPublic): void
    {
        DB::transaction(function () use ($ownerId, $collection, $isPublic) {
            // Mismo orden de bloqueo que MakeDefaultCollection y DeleteCollection.
            $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            // Repetir «Hacer privada» desde otra pestaña nunca debe publicarla.
            if ((bool) $current->is_public !== $isPublic) {
                $current->is_public = $isPublic;
                $current->save();
            }

            // Todas las colecciones del propietario comparten un unico token.
            if ($isPublic && ! $owner->catalog_share_token) {
                $owner->forceFill([
                    'catalog_share_token' => (string) Str::uuid(),
                ])->save();
            }
        }, 3);
    }
}
