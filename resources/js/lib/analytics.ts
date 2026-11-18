import type { AnalyticsSettingsState, SharedData } from '@/types';

declare global {
    interface Window {
        dataLayer?: Record<string, unknown>[];
        gtag?: (...args: unknown[]) => void;
    }
}

let latestAnalyticsConfig: AnalyticsSettingsState | null = null;
let latestUserIsStaff = false;
let latestUserRole = 'guest';
let latestCurrencyCode = 'USD';
let isFirstNavigate = true;

function canDispatchAnalytics(force = false): boolean {
    if (typeof window === 'undefined') return false;
    if (force) return true;
    if (!latestAnalyticsConfig || !latestAnalyticsConfig.enabled) return false;
    if (!latestAnalyticsConfig.measurement_id && !latestAnalyticsConfig.gtm_container_id) return false;
    if (latestAnalyticsConfig.exclude_staff_traffic && latestUserIsStaff) return false;
    return true;
}

/**
 * Push a structured GA4 / GTM event to window.gtag and window.dataLayer.
 */
export function trackGaEvent(eventName: string, params: Record<string, unknown> = {}, force = false): boolean {
    if (!canDispatchAnalytics(force)) return false;

    const payload: Record<string, unknown> = {
        ...params,
        ...(latestAnalyticsConfig?.track_user_role_dimension
            ? {
                  user_role: latestUserRole,
                  marketplace_currency: latestCurrencyCode,
              }
            : {}),
        ...(latestAnalyticsConfig?.debug_mode ? { debug_mode: true } : {}),
    };

    if (typeof window.gtag === 'function') {
        window.gtag('event', eventName, payload);
    } else {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ event: eventName, ...payload });
    }

    return true;
}

/**
 * Synchronize Google Consent Mode v2 when the user accepts or restricts cookies.
 */
export function syncAnalyticsConsent(mode: 'all' | 'essential'): void {
    if (typeof window === 'undefined') return;

    const granted = mode === 'all' ? 'granted' : 'denied';
    if (typeof window.gtag === 'function') {
        window.gtag('consent', 'update', {
            analytics_storage: granted,
        });
    } else if (Array.isArray(window.dataLayer)) {
        window.dataLayer.push({
            event: 'consent_update',
            analytics_storage: granted,
        });
    }
}

/**
 * Handle Inertia SPA route transitions: updates cached config, fires GA4 page_view,
 * and dispatches automated GA4 E-Commerce funnel events (view_item, begin_checkout, purchase, search).
 */
export function handleInertiaPageAnalytics(page: { component?: string; url?: string; props?: Partial<SharedData> & Record<string, unknown> }): void {
    const props = page.props ?? {};
    if (props.analytics) {
        latestAnalyticsConfig = props.analytics;
    }

    const user = props.auth?.user;
    latestUserIsStaff = Boolean(user?.is_staff);
    latestUserRole = !user ? 'guest' : user.is_staff ? 'staff' : user.active_mode === 'seller' ? 'seller' : 'buyer';
    latestCurrencyCode = props.currency?.code ?? 'USD';

    if (!canDispatchAnalytics()) {
        isFirstNavigate = false;
        return;
    }

    // 1. SPA Pageview tracking (skip initial hydration if server gtag config already sent initial page_view)
    if (latestAnalyticsConfig?.track_spa_pageviews && !isFirstNavigate) {
        trackGaEvent('page_view', {
            page_title: typeof document !== 'undefined' ? document.title : 'Mitlance',
            page_location: typeof window !== 'undefined' ? window.location.href : page.url,
            page_path: page.url ?? '/',
        });
    }
    isFirstNavigate = false;

    if (!latestAnalyticsConfig?.track_ecommerce_events) {
        return;
    }

    const component = page.component ?? '';

    // 2. GA4 E-Commerce: view_item on Gig Detail page
    if (component === 'gigs/show' && props.gig && typeof props.gig === 'object') {
        const gig = props.gig as {
            id?: number;
            title?: string;
            min_price_cents?: number | null;
            category?: { name?: string } | null;
        };
        const priceDollars = gig.min_price_cents ? Number((gig.min_price_cents / 100).toFixed(2)) : 5.0;

        trackGaEvent('view_item', {
            currency: 'USD',
            value: priceDollars,
            items: [
                {
                    item_id: `gig_${gig.id ?? 0}`,
                    item_name: gig.title ?? 'Gig Service',
                    item_category: gig.category?.name ?? 'Marketplace',
                    price: priceDollars,
                    quantity: 1,
                },
            ],
        });
    }

    // 3. GA4 E-Commerce: begin_checkout on Checkout page
    if (component === 'orders/checkout' && props.gig && typeof props.gig === 'object') {
        const gig = props.gig as { id?: number; title?: string };
        const breakdown = props.sampleBreakdown as { total_cents?: number } | undefined;
        const valueDollars = breakdown?.total_cents ? Number((breakdown.total_cents / 100).toFixed(2)) : 0;

        trackGaEvent('begin_checkout', {
            currency: 'USD',
            value: valueDollars,
            items: [
                {
                    item_id: `gig_${gig.id ?? 0}`,
                    item_name: gig.title ?? 'Gig Order',
                    price: valueDollars,
                    quantity: 1,
                },
            ],
        });
    }

    // 4. GA4 E-Commerce: purchase when an order's escrow payment is captured
    if (component === 'orders/show' && props.order && typeof props.order === 'object') {
        const flashSuccess = props.flash?.success ?? '';
        if (typeof flashSuccess === 'string' && flashSuccess.toLowerCase().includes('escrow payment captured')) {
            const order = props.order as {
                order_number?: string;
                gig_title?: string;
                package_name?: string;
                total_cents?: number;
            };
            const totalDollars = order.total_cents ? Number((order.total_cents / 100).toFixed(2)) : 0;

            trackGaEvent('purchase', {
                transaction_id: order.order_number ?? `ord_${Date.now()}`,
                currency: 'USD',
                value: totalDollars,
                items: [
                    {
                        item_name: order.gig_title ?? 'Marketplace Order',
                        item_variant: order.package_name ?? 'Standard',
                        price: totalDollars,
                        quantity: 1,
                    },
                ],
            });
        }
    }

    // 5. GA4 Search Event on Catalog search
    if (component === 'gigs/index' && props.filters && typeof props.filters === 'object') {
        const filters = props.filters as { q?: string; category?: string };
        if (filters.q && filters.q.trim() !== '') {
            trackGaEvent('search', {
                search_term: filters.q.trim(),
                search_category: filters.category || 'all',
            });
        }
    }
}
