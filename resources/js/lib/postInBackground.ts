import { getXsrfToken } from '@/lib/csrf';

/**
 * Best-effort save from the feed. Failures are swallowed rather than surfaced,
 * because the page already shows the change and there's nothing useful the viewer
 * could do about it.
 */
export function postInBackground(url: string, body: Record<string, unknown>) {
    try {
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify(body),
        }).catch(() => {});
    } catch {
        // getXsrfToken() throws when the session cookie is missing.
    }
}
