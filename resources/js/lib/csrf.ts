import { trackGaEvent } from '@/lib/analytics';

export function readCsrfHeaders(): Record<string, string> {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const xsrf = document.cookie
        .split('; ')
        .find((r) => r.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    return {
        Accept: 'application/json',
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
    };
}

export async function requestToggleGigSave(gigId: number): Promise<boolean> {
    const res = await fetch(route('gigs.save', gigId), {
        method: 'POST',
        headers: readCsrfHeaders(),
    });
    if (!res.ok) {
        throw new Error('Failed to toggle saved status');
    }
    const json = await res.json();
    const saved = Boolean(json.saved);
    if (saved) {
        trackGaEvent('add_to_wishlist', { item_id: `gig_${gigId}` });
    }
    return saved;
}
