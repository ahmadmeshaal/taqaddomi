import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/user.css', 'resources/css/auth.css', 'resources/css/application.css', 'resources/css/landing.css', 'resources/js/user.js', 'resources/js/landing.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
