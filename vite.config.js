import { existsSync, readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

// Ogni plugin che ha un resources/js/main.tsx viene compilato come entry a
// parte, caricato solo dalle sue pagine: il core non deve conoscerne i nomi.
const pluginEntries = readdirSync('packages')
    .map((name) => `packages/${name}/resources/js/main.tsx`)
    .filter((entry) => existsSync(entry));

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/customer-record/main.tsx', ...pluginEntries],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    build: {
        rolldownOptions: {
            // framer-motion marca i suoi file con "use client", che qui non
            // serve: si nasconde solo quell'avviso, tutti gli altri restano.
            onLog(level, log, defaultHandler) {
                if (log.code === 'MODULE_LEVEL_DIRECTIVE' && /node_modules[\\/]framer-motion[\\/]/.test(log.id ?? log.message)) {
                    return;
                }

                defaultHandler(level, log);
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
