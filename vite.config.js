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
    // (et public/hot) doit le joindre par localhost (docs/docker.md, section 4).
    server: {
        host: true,
        hmr: { host: 'localhost' },
        // Le projet est monté depuis la machine hôte : sous Docker Desktop (Windows, macOS), les
        // modifications faites sur l'hôte n'émettent aucun événement de fichier dans le conteneur. Sans
        // sondage, Vite ne voit pas qu'une vue Blade a changé : Tailwind ne régénère pas le CSS (une classe
        // nouvelle reste sans style) et la page ne se recharge pas. On sonde donc les fichiers, chaque
        // seconde, et seulement ceux qui comptent pour le CSS et le rechargement (resources/, app/,
        // routes/, lang/, config/) : sonder vendor/ (plus de 10 000 fichiers) coûterait cher en processeur.
        watch: {
            usePolling: true,
            interval: 1000,
            ignored: [
                '**/vendor/**', '**/storage/**', '**/public/**', '**/bootstrap/**', '**/database/**',
                '**/tests/**', '**/docs/**', '**/docker/**', '**/.github/**',
            ],
        },
    },
});
