import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// Prototype note: the bearer token is read from browser localStorage.
// Any script running on this page can read it, so this is acceptable
// only for local development. A production client should obtain a
// short-lived token from a secure endpoint (or use a session cookie)
// instead of persisting it in localStorage.
const token = localStorage.getItem('access_token');

console.log('Echo token exists:', !!token);

window.Echo = new Echo({
    broadcaster: 'reverb',

    key: import.meta.env.VITE_REVERB_APP_KEY,

    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,

    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',

    enabledTransports: ['ws', 'wss'],

    authEndpoint: '/api/broadcasting/auth',

    auth: {
        headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/json',
        },
    },
});