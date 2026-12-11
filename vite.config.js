import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin.js'],
            refresh: true,
        }),
        tailwindcss(),
        {
            name: 'application-css-fallback',
            enforce: 'post',
            generateBundle(_, bundle) {
                // Keep old open tabs styled after their deployment's hash is removed.
                const stylesheet = Object.values(bundle).find(
                    (asset) => asset.type === 'asset' && /^assets\/app-[\w-]+\.css$/.test(asset.fileName),
                );
                if (!stylesheet) throw new Error('Application CSS is missing from the Vite build.');
                this.emitFile({ type: 'asset', fileName: 'assets/current.css', source: stylesheet.source });
            },
        },
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
