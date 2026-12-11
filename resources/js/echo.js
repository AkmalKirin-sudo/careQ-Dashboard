import Echo from 'laravel-echo';

import Pusher from 'pusher-js';

window.Pusher = Pusher;

/*
 * Connection settings are injected at runtime by the app layout
 * (window.__BROADCAST__), so local and hosted environments share one
 * build. The VITE_PUSHER_* build-time values act as a fallback.
 */
const broadcastConfig = window.__BROADCAST__ ?? {
    key: import.meta.env.VITE_PUSHER_APP_KEY,
    cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
};

// Only boot Echo when a Pusher key is configured. Without it, the
// dashboard automatically falls back to 5-second polling.
if (broadcastConfig.key) {
    window.Echo = new Echo({
        broadcaster: 'pusher',
        key: broadcastConfig.key,
        cluster: broadcastConfig.cluster,
        forceTLS: true,
    });
}
