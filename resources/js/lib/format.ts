const nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** Note ou moyenne au format français (« 77,5 ») ; tiret si elle manque. */
export const note = (valeur: number | string | null | undefined): string => {
    if (valeur === null || valeur === undefined || valeur === '') {
        return '—';
    }

    const n = Number(valeur);

    return Number.isFinite(n) ? nombre.format(n) : String(valeur);
};
