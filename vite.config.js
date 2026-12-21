import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

/**
 * Two faces, two entry sets (docs/20-architecture/10-stack.md):
 * - Storefront: the design system's own CSS (no Tailwind), the enhance.js core
 *   and its on-demand modules (each one a separate entry, classic scripts with
 *   no imports, so no shared chunks are produced).
 * - Admin: the Filament theme (Tailwind 4, Sharp + Compact).
 */
const storefrontModules = ['address', 'chat', 'content', 'facets', 'fields', 'gallery', 'passkey', 'push', 'quickview', 'search', 'slider'];

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/storefront.css',
                'resources/css/filament/admin/reports.css',
                'resources/js/storefront.js',
                ...storefrontModules.map((name) => `resources/js/modules/${name}.js`),
                'resources/css/filament/admin/theme.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        cssCodeSplit: true,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
