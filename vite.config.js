import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/mobile-app.css',
                'resources/js/app.js',
                'resources/js/pdf/interactive-app.js',
            ],
            refresh: true,
        }),
    ],
});
