import '../css/app.css';

import { Toaster } from '@/components/ui/sonner';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { toast } from 'sonner';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { handleInertiaPageAnalytics } from './lib/analytics';
import type { Flash } from './types';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Mitlance';

/** Surface server-side flash messages (->with('success', ...)) as toasts. */
function showFlash(flash?: Flash) {
    if (flash?.success) toast.success(flash.success);
    if (flash?.error) toast.error(flash.error);
}

router.on('success', (event) => showFlash(event.detail.page.props.flash as Flash | undefined));
router.on('navigate', (event) => handleInertiaPageAnalytics(event.detail.page));

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <MotionConfig reducedMotion="user">
                <App {...props} />
                <Toaster />
            </MotionConfig>,
        );

        showFlash(props.initialPage.props.flash as Flash | undefined);
    },
    progress: {
        color: '#6366f1',
        showSpinner: false,
    },
});

initializeTheme();
