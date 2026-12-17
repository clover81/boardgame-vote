const pageSize = 20;

export function playHistoryPage<T extends { id: number }>(
    plays: readonly T[],
    requested: unknown,
    returnId?: number,
) {
    const total = plays.length;
    const pages = Math.max(1, Math.ceil(total / pageSize));
    const index =
        returnId === undefined
            ? -1
            : plays.findIndex((play) => play.id === returnId);
    const saved =
        typeof requested === 'number' && Number.isSafeInteger(requested)
            ? requested
            : 1;
    const page =
        index < 0
            ? Math.min(pages, Math.max(1, saved))
            : Math.floor(index / pageSize) + 1;
    const start = (page - 1) * pageSize;

    return {
        page,
        pages,
        first: total ? start + 1 : 0,
        last: Math.min(start + pageSize, total),
        items: plays.slice(start, start + pageSize),
    };
}
