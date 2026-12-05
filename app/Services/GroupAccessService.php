<?php

namespace App\Services;

use App\Models\Player;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @phpstan-type GroupContext array{
 *     owner_id: int,
 *     player: Player|null,
 *     view: array{
 *         is_owner: bool,
 *         preview_player_id: int|null,
 *         player_name: string|null,
 *         players: array<int, array{id: int, name: string}>
 *     }
 * }
 */
class GroupAccessService
{
    public function __construct(private GroupStatisticsService $statistics) {}

    public function canAccess(User $user): bool
    {
        return $this->statistics->authorizedPlayer($user) !== null
            || Player::query()->where('created_by', $user->id)->exists();
    }

    /**
     * Resolve the group from server-side ownership or the existing grant.
     * Preview never changes the authenticated account or the grant.
     *
     * @return GroupContext
     */
    public function resolve(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'preview_player_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $previewId = $validated['preview_player_id'] ?? null;
        $linked = $this->statistics->authorizedPlayer($user);

        // Preserve the existing shared group for an authorized friend.
        if ($linked !== null) {
            abort_if($previewId !== null, 403);

            return $this->context((int) $linked->created_by, $linked, false);
        }

        $ownerId = (int) $user->id;
        $ownPlayers = Player::query()->where('created_by', $ownerId);
        abort_unless((clone $ownPlayers)->exists(), 403);

        $player = $previewId !== null
            ? (clone $ownPlayers)->where('is_active', true)
                ->findOrFail((int) $previewId)
            : null;

        $context = $this->context($ownerId, $player, true);
        $context['view']['players'] = $ownPlayers
            ->where('is_active', true)
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (Player $player) => ['id' => $player->id, 'name' => $player->name])
            ->all();

        return $context;
    }

    /** @return GroupContext */
    private function context(int $ownerId, ?Player $player, bool $isOwner): array
    {
        return [
            'owner_id' => $ownerId,
            'player' => $player,
            'view' => [
                'is_owner' => $isOwner,
                'preview_player_id' => $isOwner ? $player?->id : null,
                'player_name' => $player?->name,
                'players' => [],
            ],
        ];
    }
}
