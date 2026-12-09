import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    // Built files point to each other with relative paths, so the page also works when served under
    // a sub-path (alrasikhoon.ae/final-year-offers/build/...) and not only from /build/.
    experimental: {
        renderBuiltUrl: (_filename, { hostType }) => (hostType === 'js' || hostType === 'css' ? { relative: true } : undefined),
    },
    esbuild: {
        jsx: 'automatic',
    },
});
