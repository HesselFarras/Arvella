import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/gesture.js', 'resources/js/duo.js', 'resources/js/bluetooth-printer.js', 'resources/js/thermal.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        host: '127.0.0.1',
        hmr: { host: '127.0.0.1', protocol: 'ws', port: 5173 },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
