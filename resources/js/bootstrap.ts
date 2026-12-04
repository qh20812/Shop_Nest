import { configureEcho } from '@laravel/echo-react';
import axios, { AxiosHeaders } from 'axios';

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.withCredentials = true;

if (csrfToken) {
    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;
}

const getCookieValue = (name: string): string | null => {
    const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`));

    if (!match) {
        return null;
    }

    const value = match.substring(name.length + 1);
    return decodeURIComponent(value);
};

axios.defaults.xsrfCookieName = 'XSRF-TOKEN';
axios.defaults.xsrfHeaderName = 'X-XSRF-TOKEN';

axios.interceptors.request.use((config) => {
    const cookieToken = getCookieValue('XSRF-TOKEN');

    if (!config.headers) {
        config.headers = new AxiosHeaders();
    }

    const headers = config.headers instanceof AxiosHeaders ? config.headers : AxiosHeaders.from(config.headers);

    if (csrfToken) {
        headers.set('X-CSRF-TOKEN', csrfToken);
    }

    if (cookieToken) {
        headers.set('X-XSRF-TOKEN', cookieToken);
    }

    config.headers = headers;

    return config;
});

const metaContent = (name: string): string | null => {
    const value = document.querySelector(`meta[name="${name}"]`)?.getAttribute('content')?.trim();

    return value ? value : null;
};

// Production is served over HTTPS by the same host that terminates TLS, so the
// socket is wss://<host>:443 and the edge nginx proxies /app and /apps to
// Reverb. Local development keeps VITE_REVERB_PORT (8080) over plain ws.
const isSecure = window.location.protocol === 'https:';
const envPort = Number(import.meta.env.VITE_REVERB_PORT);
const port = Number.isFinite(envPort) && envPort > 0 ? envPort : isSecure ? 443 : 8080;
const host = import.meta.env.VITE_REVERB_HOST ?? window.location.hostname;
const key = metaContent('reverb-key') ?? import.meta.env.VITE_REVERB_APP_KEY ?? '';

if (key !== '') {
    configureEcho({
        broadcaster: 'reverb',
        key,
        host,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: isSecure,
        enabledTransports: ['ws', 'wss'],
    });
}
