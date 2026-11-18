import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ isSsrBuild }) => ({
    server: {
        host: '127.0.0.1',
        cors: true,
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
    build: isSsrBuild
        ? undefined
        : {
              rollupOptions: {
                  output: {
                      manualChunks(id) {
                          const normalized = id.replace(/\\/g, '/');
                          if (!normalized.includes('/node_modules/')) {
                              return undefined;
                          }
                          if (
                              normalized.includes('/node_modules/react/') ||
                              normalized.includes('/node_modules/react-dom/') ||
                              normalized.includes('/node_modules/scheduler/')
                          ) {
                              return 'vendor-react';
                          }
                          if (normalized.includes('/node_modules/@inertiajs/') || normalized.includes('/node_modules/ziggy-js/')) {
                              return 'vendor-inertia';
                          }
                          if (normalized.includes('/node_modules/motion/') || normalized.includes('/node_modules/framer-motion/')) {
                              return 'vendor-motion';
                          }
                          if (normalized.includes('/node_modules/lucide-react/')) {
                              return 'vendor-icons';
                          }
                          if (
                              normalized.includes('/node_modules/@radix-ui/') ||
                              normalized.includes('/node_modules/@headlessui/') ||
                              normalized.includes('/node_modules/sonner/') ||
                              normalized.includes('/node_modules/tailwind-merge/') ||
                              normalized.includes('/node_modules/class-variance-authority/')
                          ) {
                              return 'vendor-ui';
                          }
                          return undefined;
                      },
                  },
              },
          },
}));
