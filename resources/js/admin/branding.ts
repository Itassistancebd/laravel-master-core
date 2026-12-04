import axios from 'axios';

/** Install the configured icon before the SPA mounts so browsers see the brand favicon on first paint. */
export function applyAdminFavicon(url: unknown): void {
    if (typeof url !== 'string' || !url.trim()) return;

    const faviconUrl = new URL(url.trim(), window.location.href);
    const extension = faviconUrl.pathname.split('.').pop()?.toLocaleLowerCase();
    const mimeTypes: Record<string, string> = {
        ico: 'image/x-icon',
        gif: 'image/gif',
        jpg: 'image/jpeg',
        jpeg: 'image/jpeg',
        png: 'image/png',
        svg: 'image/svg+xml',
        webp: 'image/webp',
    };
    const link = document.querySelector<HTMLLinkElement>('link[rel~="icon"][data-master-core-favicon]')
        ?? document.createElement('link');

    link.rel = 'icon';
    link.type = mimeTypes[extension ?? ''] ?? 'image/png';
    link.dataset.masterCoreFavicon = 'true';
    faviconUrl.searchParams.set('v', String(Date.now()));
    link.href = faviconUrl.toString();
    if (!link.isConnected) document.head.append(link);
}

/** Load public brand settings before mounting the admin shell to prevent a default-brand flash. */
export async function preloadAdminBranding(mountPoint: HTMLElement): Promise<void> {
    const settingsUrl = mountPoint.dataset.settingsPublicApiBase;
    if (!settingsUrl) return;

    try {
        const response = await axios.get(settingsUrl, { timeout: 1500 });
        const settings = response.data?.data;
        const name = settings?.general?.application_name;
        const description = settings?.general?.description;
        const logo = settings?.branding?.logo_url;
        const favicon = settings?.branding?.favicon_url;

        if (typeof name === 'string' && name.trim()) mountPoint.dataset.masterCoreName = name.trim();
        if (typeof description === 'string' && description.trim()) mountPoint.dataset.masterCoreDescription = description.trim();
        if (typeof logo === 'string') mountPoint.dataset.masterCoreLogo = logo;
        if (typeof favicon === 'string') {
            mountPoint.dataset.masterCoreFavicon = favicon;
            applyAdminFavicon(favicon);
        }
        mountPoint.dataset.masterCoreBrandingReady = 'true';
    } catch {
        // Keep the configured fallback stable for this mount instead of swapping it after first paint.
        mountPoint.dataset.masterCoreBrandingReady = 'true';
    }
}
