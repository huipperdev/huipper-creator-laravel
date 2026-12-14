import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export interface RealtimeConnectionConfig {
    key: string;
    host: string;
    port: number;
    scheme: string;
}

type ReverbEcho = Echo<'reverb'>;

let cachedEcho: ReverbEcho | null = null;
let cachedKey = '';

/**
 * SSR-safe lazy Laravel Echo singleton backed by Laravel Reverb (Pusher wire protocol).
 * Returns null during SSR or when no public Reverb app key is configured.
 */
export function getReverbEcho(config?: RealtimeConnectionConfig): ReverbEcho | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const key = config?.key || '';
    if (!key) {
        return null;
    }

    const signature = `${key}@${config?.host}:${config?.port}/${config?.scheme}`;
    if (cachedEcho && cachedKey === signature) {
        return cachedEcho;
    }

    (window as unknown as { Pusher?: typeof Pusher }).Pusher = Pusher;
    const isTls = (config?.scheme ?? 'http') === 'https';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    cachedEcho = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: config?.host || window.location.hostname,
        wsPort: config?.port || (isTls ? 443 : 8080),
        wssPort: config?.port || 443,
        forceTLS: isTls,
        enabledTransports: ['ws', 'wss'],
        auth: {
            headers: {
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                Accept: 'application/json',
            },
        },
    });
    cachedKey = signature;

    return cachedEcho;
}
