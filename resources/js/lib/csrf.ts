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
    return Boolean(json.saved);
}
