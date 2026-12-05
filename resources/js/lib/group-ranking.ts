export function rankGroupItems<T extends { id: number; name: string }>(
    items: readonly T[],
    metric: (item: T) => number | null,
): (T & { position: number | null })[] {
    const sorted = [...items].sort((a, b) => {
        const av = metric(a);
        const bv = metric(b);

        if (av === null && bv !== null) return 1;
        if (bv === null && av !== null) return -1;

        return (
            (bv ?? 0) - (av ?? 0) ||
            a.name.localeCompare(b.name, 'es') ||
            a.id - b.id
        );
    });

    let position = 1;

    return sorted.map((item, index) => {
        const value = metric(item);
        if (value === null) return { ...item, position: null };
        if (index > 0 && value !== metric(sorted[index - 1]!)) {
            position = index + 1;
        }
        return { ...item, position };
    });
}
