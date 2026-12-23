/** Jeton CSRF posé par Laravel dans un cookie, à renvoyer dans l'en-tête X-XSRF-TOKEN. */
export const xsrfToken = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

/** Appel JSON hors navigation Inertia (enregistrement automatique, aperçu). */
export const sendJson = (
    method: 'POST' | 'PUT',
    url: string,
    data: unknown,
    signal?: AbortSignal,
) =>
    fetch(url, {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(data),
        signal,
    });
