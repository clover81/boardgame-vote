import {
    BarChart3,
    CalendarHeart,
    Compass,
    Gamepad2,
    HeartHandshake,
    House,
    History,
    LibraryBig,
    Users,
    Vote,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

export type BottomNavTab = { label: string; href: string; icon: LucideIcon };

/**
 * Lo que más se usa desde el móvil, a un toque en la barra inferior.
 * El resto vive en "Más", que abre el menú lateral sin repetir estas.
 *
 * Quien organiza ve las votaciones dentro de cada sesión y en Inicio, así
 * que a un toque tiene sus partidas. El amigo que no organiza no tiene
 * partidas propias: para él, Votaciones es donde están sus votos abiertos.
 */
export function bottomNavTabs(guestOnly = false): BottomNavTab[] {
    return [
        { label: 'Inicio', href: '/dashboard', icon: House },
        { label: 'Sesiones', href: '/meetups', icon: CalendarHeart },
        guestOnly
            ? { label: 'Votaciones', href: '/polls', icon: Vote }
            : { label: 'Partidas', href: '/plays', icon: History },
        { label: 'Colección', href: '/games', icon: Gamepad2 },
    ];
}

/** Menú sin las secciones que ya están en la barra inferior del móvil. */
export function withoutBottomNav(
    groups: NavGroup[],
    guestOnly = false,
): NavGroup[] {
    const inBar = new Set(bottomNavTabs(guestOnly).map((tab) => tab.href));

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => !inBar.has(toUrl(item.href))),
        }))
        .filter((group) => group.items.length > 0);
}

/**
 * Menú principal agrupado por intención: organizar la próxima sesión,
 * cuidar la ludoteca y mirar al grupo. Lo comparten la barra lateral,
 * la barra superior y la barra inferior del móvil.
 */
export function navGroups(
    canAccessGroup: boolean,
    guestOnly = false,
    canDiscover = false,
): NavGroup[] {
    // Amigo que no organiza: lo suyo es el grupo; sin las páginas del
    // organizador (partidas propias, jugadores, estadísticas de su colección),
    // que para él estarían vacías.
    if (guestOnly) {
        return [
            {
                items: [{ title: 'Inicio', href: '/dashboard', icon: House }],
            },
            {
                items: [
                    {
                        title: 'Sesiones',
                        href: '/meetups',
                        icon: CalendarHeart,
                    },
                    { title: 'Votaciones', href: '/polls', icon: Vote },
                ],
            },
            ...(canAccessGroup
                ? [
                      {
                          label: 'Grupo',
                          items: [
                              {
                                  title: 'Nuestro grupo',
                                  href: '/group',
                                  icon: HeartHandshake,
                              },
                          ],
                      },
                  ]
                : []),
            {
                label: 'Ludoteca',
                items: [
                    { title: 'Mi colección', href: '/games', icon: Gamepad2 },
                    {
                        title: 'Colecciones',
                        href: '/collections',
                        icon: LibraryBig,
                    },
                    ...(canDiscover
                        ? [
                              {
                                  title: 'Descubrir juegos',
                                  href: '/discover',
                                  icon: Compass,
                              },
                          ]
                        : []),
                ],
            },
        ];
    }

    return [
        {
            items: [{ title: 'Inicio', href: '/dashboard', icon: House }],
        },
        {
            label: 'Organizar',
            items: [
                {
                    title: 'Sesiones',
                    href: '/meetups',
                    icon: CalendarHeart,
                },
                { title: 'Votaciones', href: '/polls', icon: Vote },
                { title: 'Mis partidas', href: '/plays', icon: History },
            ],
        },
        {
            label: 'Ludoteca',
            items: [
                { title: 'Mi colección', href: '/games', icon: Gamepad2 },
                {
                    title: 'Colecciones',
                    href: '/collections',
                    icon: LibraryBig,
                },
                ...(canDiscover
                    ? [
                          {
                              title: 'Descubrir juegos',
                              href: '/discover',
                              icon: Compass,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Grupo',
            items: [
                { title: 'Jugadores', href: '/players', icon: Users },
                { title: 'Estadísticas', href: '/statistics', icon: BarChart3 },
                ...(canAccessGroup
                    ? [
                          {
                              title: 'Nuestro grupo',
                              href: '/group',
                              icon: HeartHandshake,
                          },
                      ]
                    : []),
            ],
        },
    ];
}

/** Las consultas de disponibilidad forman parte de Sesiones. */
export function isSectionActive(href: string, path: string): boolean {
    const clean = path.split(/[?#]/)[0];
    const section =
        clean === '/availability' || clean.startsWith('/availability/')
            ? '/meetups'
            : clean;

    return section === href || section.startsWith(`${href}/`);
}

/** Sección a la que pertenece una ruta, para marcarla como activa. */
export function sectionForPath(
    groups: NavGroup[],
    path: string,
): NavItem | null {
    for (const group of groups) {
        for (const item of group.items) {
            const href = toUrl(item.href);

            if (isSectionActive(href, path)) {
                return item;
            }
        }
    }

    return null;
}
