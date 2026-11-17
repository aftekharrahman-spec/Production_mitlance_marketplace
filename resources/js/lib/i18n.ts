import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

type TranslationCatalog = Record<string, string>;

const DICTIONARIES: Record<string, TranslationCatalog> = {
    en: {
        'nav.explore_gigs': 'Explore Gigs',
        'nav.find_work': 'Find Work',
        'nav.categories': 'Categories',
        'nav.help': 'Help',
        'nav.become_seller': 'Become a Seller',
        'nav.seller_studio': 'Seller Studio',
        'nav.dashboard': 'Dashboard',
        'nav.sign_in': 'Sign in',
        'nav.join': 'Join Mitlance',
        'search.placeholder': 'Search services...',
        'support.live': 'Live Support',
    },
    bn: {
        'nav.explore_gigs': 'গিগ দেখুন',
        'nav.find_work': 'কাজ খুঁজুন',
        'nav.categories': 'ক্যাটাগরি',
        'nav.help': 'সহায়তা',
        'nav.become_seller': 'সেলার হোন',
        'nav.seller_studio': 'সেলার স্টুডিও',
        'nav.dashboard': 'ড্যাশবোর্ড',
        'nav.sign_in': 'লগইন',
        'nav.join': 'Mitlance-এ যোগ দিন',
        'search.placeholder': 'সার্ভিস খুঁজুন...',
        'support.live': 'লাইভ সাপোর্ট',
    },
    es: {
        'nav.explore_gigs': 'Explorar Gigs',
        'nav.find_work': 'Buscar Trabajo',
        'nav.categories': 'Categorías',
        'nav.help': 'Ayuda',
        'nav.become_seller': 'Vender Servicios',
        'nav.seller_studio': 'Estudio Vendedor',
        'nav.dashboard': 'Panel',
        'nav.sign_in': 'Iniciar sesión',
        'nav.join': 'Únete a Mitlance',
        'search.placeholder': 'Buscar servicios...',
        'support.live': 'Soporte en Vivo',
    },
    ar: {
        'nav.explore_gigs': 'تصفح الخدمات',
        'nav.find_work': 'ابحث عن عمل',
        'nav.categories': 'الفئات',
        'nav.help': 'المساعدة',
        'nav.become_seller': 'كن بائعاً',
        'nav.seller_studio': 'استوديو البائع',
        'nav.dashboard': 'لوحة التحكم',
        'nav.sign_in': 'تسجيل الدخول',
        'nav.join': 'انضم إلى Mitlance',
        'search.placeholder': 'ابحث عن الخدمات...',
        'support.live': 'الدعم المباشر',
    },
};

export function useI18n() {
    const { locale } = usePage<SharedData>().props;
    const current = locale?.current ?? 'en';
    const dir = locale?.dir ?? 'ltr';
    const available = locale?.available ?? [
        { code: 'en', name: 'English', native: 'English', dir: 'ltr' as const },
        { code: 'bn', name: 'Bengali', native: 'বাংলা', dir: 'ltr' as const },
        { code: 'es', name: 'Spanish', native: 'Español', dir: 'ltr' as const },
        { code: 'ar', name: 'Arabic', native: 'العربية', dir: 'rtl' as const },
    ];

    useEffect(() => {
        if (typeof document !== 'undefined') {
            document.documentElement.lang = current;
            document.documentElement.dir = dir;
        }
    }, [current, dir]);

    const t = (key: string, fallback?: string): string => {
        return DICTIONARIES[current]?.[key] ?? DICTIONARIES.en[key] ?? fallback ?? key;
    };

    const switchLocale = (code: string) => {
        router.post(
            route('locale.update'),
            { locale: code },
            {
                preserveScroll: true,
            },
        );
    };

    return { locale: current, dir, isRtl: dir === 'rtl', available, t, switchLocale };
}
