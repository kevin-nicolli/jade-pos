import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';

const buildRevision = Date.now().toString();

export default defineConfig({
    plugins: [
        laravel([
            'resources/sass/app.scss',
            'resources/js/app.js',
            'resources/js/chart-config.js',
                    'resources/js/analytics.js',
            'resources/js/analytics-workspace.js',
            'resources/css/pos.css',
            'resources/js/pos/main.js',
        ]),
        VitePWA({
            strategies: 'generateSW',
            registerType: 'prompt',
            injectRegister: false,
            buildBase: '/build/',
            filename: 'sw.js',
            manifestFilename: 'manifest.webmanifest',
            manifest: {
                id: '/app/pos',
                name: 'Jade POS',
                short_name: 'Jade POS',
                description: 'Touch-screen, offline-first point of sale for Jade Store',
                start_url: '/app/pos',
                scope: '/',
                display: 'standalone',
                orientation: 'any',
                background_color: '#fafaf9',
                theme_color: '#059669',
                categories: ['business', 'productivity'],
                icons: [
                    {
                        src: '/icons/icon-192.png',
                        sizes: '192x192',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/icons/icon-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/icons/maskable-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'maskable',
                    },
                ],
            },
            workbox: {
                globPatterns: ['**/*.{js,css,woff,woff2}'],
                // The POS shell only loads pos-*.css and main-*.js; skip the admin bundles.
                globIgnores: [
                    '**/app-*.js',
                    '**/app-*.css',
                    '**/chart-config-*.js',
                    '**/analytics-*.js',
                    '**/analytics-workspace-*.js',
                    '**/auto-*.js',
                ],
                maximumFileSizeToCacheInBytes: 5 * 1024 * 1024,
                cleanupOutdatedCaches: true,
                inlineWorkboxRuntime: true,
                clientsClaim: true,
                skipWaiting: false,
                // Fetch the neutral shell URL so prefetching never follows the auth redirect to /login.
                // Only fall back for /app/pos itself; /app/pos/held must remain a server-rendered page.
                navigateFallback: '/app/pos?shell=1',
                navigateFallbackAllowlist: [/^\/app\/pos\/?$/],
                additionalManifestEntries: [
                    { url: '/app/pos?shell=1', revision: buildRevision },
                    { url: '/images/fallback_product_image.png', revision: '1' },
                    { url: '/icons/icon-192.png', revision: '1' },
                    { url: '/icons/icon-512.png', revision: '1' },
                    { url: '/icons/maskable-512.png', revision: '1' },
                ],
                manifestTransforms: [
                    async (entries) => ({
                        manifest: entries.map((entry) => ({
                            ...entry,
                            url: entry.url.startsWith('/') ? entry.url : `/build/${entry.url}`,
                        })),
                        warnings: [],
                    }),
                ],
                runtimeCaching: [
                    {
                        urlPattern: ({ url }) => url.pathname === '/app/pos/session',
                        handler: 'NetworkOnly',
                    },
                    {
                        urlPattern: ({ url }) => url.pathname.startsWith('/build/assets/'),
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'pos-static-v1',
                            expiration: {
                                maxEntries: 100,
                                maxAgeSeconds: 60 * 60 * 24 * 365,
                            },
                        },
                    },
                    {
                        urlPattern: ({ url }) =>
                            url.pathname.startsWith('/storage/') ||
                            url.pathname.startsWith('/images/') ||
                            /\.(png|jpe?g|webp|gif|svg|avif)$/i.test(url.pathname),
                        handler: 'StaleWhileRevalidate',
                        options: {
                            cacheName: 'pos-images-v1',
                            expiration: {
                                maxEntries: 200,
                                maxAgeSeconds: 60 * 60 * 24 * 30,
                            },
                            cacheableResponse: {
                                statuses: [0, 200],
                            },
                        },
                    },
                ],
            },
        }),
    ],
    build: {
        // Keep the POS shell self-contained; assets are precached by Workbox.
        target: 'es2020',
    },
});
