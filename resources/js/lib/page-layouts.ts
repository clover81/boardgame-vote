export type LayoutKey = 'app' | 'auth' | 'settings';

export interface PageLayoutRules {
    rules: { page?: string; prefix?: string; layouts: string[] }[];
    default: string[];
}

// Diseños de una página, de fuera hacia dentro. Lista vacía: página sin
// diseño de la aplicación (invitados, catálogo público, inicio de sesión…).
export const pageLayoutKeys = (
    name: string,
    { rules, default: fallback }: PageLayoutRules,
): LayoutKey[] => {
    const rule = rules.find((candidate) =>
        candidate.page !== undefined
            ? candidate.page === name
            : candidate.prefix !== undefined &&
              name.startsWith(candidate.prefix),
    );

    return (rule?.layouts ?? fallback) as LayoutKey[];
};
