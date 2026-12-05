export function voteCelebrationKey(
    pollId: number,
    participantId: number | null,
): string {
    return `boardgame-vote:confetti:${pollId}:${participantId ?? 'shared'}`;
}
