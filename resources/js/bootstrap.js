import _ from 'lodash';
window._ = _;

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allows your team to easily build robust real-time web applications.
 */

import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'pusher',
    key: import.meta.env.VITE_PUSHER_APP_KEY,
    cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1',
    wsHost: import.meta.env.VITE_PUSHER_HOST ? import.meta.env.VITE_PUSHER_HOST : `ws-${import.meta.env.VITE_PUSHER_APP_CLUSTER}.pusher.com`,
    wsPort: import.meta.env.VITE_PUSHER_PORT ?? 80,
    wssPort: import.meta.env.VITE_PUSHER_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_PUSHER_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});

/**
 * El navegador puede guardar esta página en su "Back-Forward Cache": al
 * navegar a otra página y volver con el botón Atrás, la congela y CIERRA el
 * WebSocket de Pusher (por eso Chrome registra "failed: Page entered
 * Back-Forward Cache"). Al restaurarla, el socket queda muerto y el tiempo
 * real deja de funcionar. Aquí se reconecta para que los cambios hechos en el
 * web/telefono sigan llegando sin tener que recargar a mano.
 */
window.addEventListener('pageshow', (event) => {
    // `persisted` = true solo cuando la página vuelve desde la BFCache.
    if (!event.persisted) return;

    const pusher = window.Echo?.connector?.pusher;
    if (!pusher) return;

    try {
        pusher.disconnect();
        pusher.connect();
    } catch (error) {
        // Si la reconexión falla, un recargado manual lo soluciona.
    }
});
