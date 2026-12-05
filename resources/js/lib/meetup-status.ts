export const meetupStatusLabels: Record<string, string> = {
    draft: 'Borrador',
    open: 'Abierta',
    expired: 'Plazo vencido',
    closed: 'Cerrada',
    cancelled: 'Cancelada',
};

export function meetupDisplayStatus(
    status: string,
    acceptingResponses: boolean,
): string {
    return status === 'open' && !acceptingResponses ? 'expired' : status;
}
