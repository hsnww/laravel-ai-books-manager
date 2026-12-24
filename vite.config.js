import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            // icons.css وحده لصفحتين في الإدارة لا تحمّلان app.css
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/icons.css'],
            refresh: true,
        }),
    ],
});
