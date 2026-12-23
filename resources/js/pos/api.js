export class ApiError extends Error {
    constructor(message, status = 0) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
    }
}

export function createApi(config) {
    const base = String(config.apiBase || '/api/v1/sync').replace(/\/+$/, '');
    const sessionUrl = String(config.sessionUrl || '/app/pos/session');
    let syncToken = '';

    // Older builds persisted the token in localStorage. Remove it so no token survives logout.
    try {
        localStorage.removeItem('jade_pos_sync_token');
    } catch {
        // Storage can be unavailable in private mode.
    }

    async function loadSession() {
        let response;
        try {
            response = await fetch(sessionUrl, {
                method: 'GET',
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
        } catch {
            return { ok: false, offline: true };
        }

        const type = response.headers.get('content-type') || '';
        if (response.status === 401 || response.status === 419 || (response.redirected && !type.includes('application/json'))) {
            syncToken = '';
            return { ok: false, unauthorized: true };
        }
        if (!response.ok || !type.includes('application/json')) {
            syncToken = '';
            return { ok: false };
        }

        try {
            const json = await response.json();
            syncToken = typeof json?.syncToken === 'string' ? json.syncToken : '';
            return { ok: Boolean(syncToken), user: json?.user || null };
        } catch {
            syncToken = '';
            return { ok: false };
        }
    }

    async function request(path, { method = 'GET', body = null, query = null, headers: extraHeaders = null } = {}) {
        if (!syncToken) await loadSession();

        const url = new URL(base + path, window.location.origin);
        if (query) {
            Object.entries(query).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') {
                    url.searchParams.set(key, String(value));
                }
            });
        }

        const headers = {
            Accept: 'application/vnd.api+json',
            Authorization: `Bearer ${syncToken}`,
            ...(extraHeaders || {}),
        };
        if (body !== null) {
            headers['Content-Type'] = 'application/vnd.api+json';
        }

        let response;
        try {
            response = await fetch(url.toString(), {
                method,
                headers,
                body: body !== null ? JSON.stringify(body) : undefined,
                cache: 'no-store',
            });
        } catch {
            throw new ApiError('Network unavailable', 0);
        }

        const text = await response.text();
        let json = null;
        try {
            json = text ? JSON.parse(text) : null;
        } catch {
            json = null;
        }

        if (!response.ok) {
            const detail = (Array.isArray(json?.errors) ? json.errors : [])
                .map((e) => e.detail || e.title)
                .filter(Boolean)
                .join('; ') || `Request failed (${response.status})`;
            throw new ApiError(detail, response.status);
        }

        return json;
    }

    return {
        request,
        get: (path, query) => request(path, { query }),
        post: (path, body, options = {}) => request(path, { method: 'POST', body, headers: options?.headers || null }),
        loadSession,
        getToken: () => syncToken,
    };
}
