import { defineConfig } from 'vite';

export default defineConfig({
    build: {
        outDir: 'assets/dist',
        emptyOutDir: true,
        manifest: true,
        assetsInlineLimit: 0,
        rollupOptions: {
            input: {
                site: 'assets/src/site.js',
            },
            output: {
                format: 'iife',
                entryFileNames: 'assets/[name]-[hash].js',
            },
        },
    },
});
