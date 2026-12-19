/** El elemento con el foco desapareció y el navegador lo dejó en el documento. */
export const focusWasLost = (): boolean =>
    !document.activeElement || document.activeElement === document.body;
