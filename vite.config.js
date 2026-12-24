import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Bewusst KEINE Webfonts von fremden Servern (Google Fonts, Bunny Fonts …):
// Jeder Abruf überträgt die IP-Adresse an Dritte (DSGVO, Review-Befund K7).
// Die Hausschrift Inter liegt im Projekt (resources/schriften/inter) und wird mit dem Build selbst ausgeliefert.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/portal.js', 'resources/css/filament/verwaltung/theme.css', 'resources/js/verwaltung.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
