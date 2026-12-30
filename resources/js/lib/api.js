// The mobile app sets VITE_API_URL to the server address; the web app uses its own.
const BASE = import.meta.env.VITE_API_URL || '/api/v1';

export class ApiError extends Error {
    constructor(status, body) {
        const first = body?.errors && Object.values(body.errors).flat()[0];
        super(first || body?.message || 'Something went wrong on the server. Try again.');
        this.status = status;
        this.body = body;
    }
}

/** No answer from the server: offline, timed out, or the server is down. */
export class NetworkError extends Error {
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
