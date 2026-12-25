import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    // Vite tourne dans un conteneur : il écoute sur toutes les interfaces, mais le navigateur
    // (et public/hot) doit le joindre par localhost (references/docker.md, section 4).
    server: {
        host: true,
        hmr: { host: 'localhost' },
    },
});
