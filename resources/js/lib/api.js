// The mobile app sets VITE_API_URL to the server address; the web app uses its own.
const BASE = import.meta.env.VITE_API_URL || '/api/v1';

/** An error whose message is written for the person using the app. Any other error is hidden behind a plain one, see explain(). */
export class Notice extends Error {}

const byStatus = {
    401: 'Your session ended. Sign in again.',
    403: 'Your login is not allowed to do this. Ask the owner or manager.',
    404: 'This could not be found. It may have been removed. Refresh the page.',
    413: 'This file is too large. Choose a smaller one.',
    419: 'This page is out of date. Refresh it and try again.',
    429: 'Too many tries. Wait a minute, then try again.',
};

export class ApiError extends Notice {
    constructor(status, body) {
        // Only 409 and 422 carry a message written by us; the others would show the framework's own words.
        const ours = [409, 422].includes(status) && ((body?.errors && Object.values(body.errors).flat()[0]) || body?.message);
        super(ours || byStatus[status] || 'Something went wrong on the server. Wait a moment and try again. If it keeps happening, tell the owner.');
        this.status = status;
        this.body = body;
    }
}

/** No answer from the server: offline, timed out, or the server is down. */
export class NetworkError extends Notice {
    constructor() {
        super('No connection to the server. Check the internet and try again.');
        this.offline = true;
    }
}

let token = localStorage.getItem('token');
let onExpired = () => {};
let onReach = () => {};

export const setToken = (value) => {
    token = value;
    value ? localStorage.setItem('token', value) : localStorage.removeItem('token');
};
export const hasToken = () => !!token;
export const whenSessionExpires = (fn) => (onExpired = fn);
/** Called with true or false each time we learn whether the server can be reached. */
export const whenReachChanges = (fn) => (onReach = fn);

async function send(method, path, { body, timeout = 20000, once } = {}) {
    const isForm = body instanceof FormData;
    let response;
    try {
        response = await fetch(BASE + path, {
            method,
            headers: {
                Accept: 'application/json',
                ...(body && !isForm && { 'Content-Type': 'application/json' }),
                ...(once && { 'Idempotency-Key': once }),
                ...(token && { Authorization: `Bearer ${token}` }),
            },
            body: isForm ? body : body && JSON.stringify(body),
            signal: AbortSignal.timeout(timeout),
        });
    } catch {
        onReach(false);
        throw new NetworkError();
    }
    // A gateway answering for a stopped server is the same as no server.
    if ([502, 503, 504].includes(response.status)) {
        onReach(false);
        throw new NetworkError();
    }
    onReach(true);
    if (response.ok) return response;

    const error = new ApiError(response.status, await response.json().catch(() => null));
    if (response.status === 401 && path !== '/login') onExpired();
    throw error;
}

const json = async (method, path, options) => {
    const response = await send(method, path, options);
    return response.status === 204 ? null : response.json();
};

const query = (params = {}) => {
    const used = Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false);
    return used.length ? '?' + new URLSearchParams(used.map(([k, v]) => [k, v === true ? 1 : v])) : '';
};

export const api = {
    get: (path, params) => json('GET', path + query(params)),
    post: (path, body, options) => json('POST', path, { body, ...options }),
    put: (path, body) => json('PUT', path, { body }),
    delete: (path) => json('DELETE', path),
    async download(path, params, name) {
        const blob = await (await send('GET', path + query(params), { timeout: 120000 })).blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    },
};
