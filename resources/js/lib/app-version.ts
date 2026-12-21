/**
 * Versión que se ve al pie de «Más»: la fecha y hora en que se compiló la
 * app, que coincide con el despliegue. Hora de Madrid, como el resto de la app.
 */
export function formatAppVersion(builtAt: string): string | null {
    const date = new Date(builtAt);
    if (Number.isNaN(date.getTime())) return null;

    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('es-ES', {
            timeZone: 'Europe/Madrid',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(date)
            .map((part) => [part.type, part.value]),
    );

    const month = String(parts.month ?? '').replace('.', '');

    return `Versión del ${parts.day} ${month} ${parts.year}, ${parts.hour}:${parts.minute}`;
}
