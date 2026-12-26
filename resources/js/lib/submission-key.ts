/**
 * Clave de un envío, para que el servidor reconozca un reenvío del mismo
 * formulario. Sin crypto.randomUUID (contexto no seguro) no se manda: el
 * servidor la trata como opcional.
 */
export function newSubmissionKey(): string | null {
    return typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : null;
}
