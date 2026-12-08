import {
    BarChart3,
    CalendarHeart,
    Gamepad2,
    HeartHandshake,
    House,
    History,
    LibraryBig,
    Users,
    Vote,
} from '@lucide/vue';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

/**
 * Menú principal agrupado por intención: organizar la próxima quedada,
 * cuidar la ludoteca y mirar al grupo. Lo comparten la barra lateral,
 * la barra superior y la barra inferior del móvil.
 */
export function navGroups(canAccessGroup: boolean): NavGroup[] {
    return [
        {
            items: [{ title: 'Inicio', href: '/dashboard', icon: House }],
        },
        {
            label: 'Organizar',
            items: [
                {
                    title: 'Organizar partidas',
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

/** Sección a la que pertenece una ruta, para marcarla como activa. */
export function sectionForPath(
    groups: NavGroup[],
    path: string,
): NavItem | null {
    const clean = path.split(/[?#]/)[0];

    for (const group of groups) {
        for (const item of group.items) {
            const href = toUrl(item.href);

            if (clean === href || clean.startsWith(`${href}/`)) {
                return item;
            }
        }
    }

    return null;
}
