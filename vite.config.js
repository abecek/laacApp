import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import { readFileSync } from 'node:fs';

export default defineConfig(({ command }) => ({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/filament/admin/theme.css',
                'resources/js/app.js',
            ],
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
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        https: command === 'serve'
            ? {
                cert: readFileSync('/var/www/html/.docker/local-tls/laac.test.crt'),
                key: readFileSync('/var/www/html/.docker/local-tls/laac.test.key'),
            }
            : undefined,
        hmr: command === 'serve'
            ? {
                host: 'laac.test',
                protocol: 'wss',
            }
            : undefined,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
