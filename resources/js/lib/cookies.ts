export function setCookie(name: string, value: string, days = 365): void {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    // biome-ignore lint/suspicious/noDocumentCookie: the server reads these, so they can't live in localStorage
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
}

export function getCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const prefix = `${name}=`;
    const entry = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith(prefix));

    return entry?.slice(prefix.length) ?? null;
}
