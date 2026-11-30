import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Aucun CDN : Bootstrap, icônes, polices et Chart.js sont compilés en local.
export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js'], refresh: true }),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});
