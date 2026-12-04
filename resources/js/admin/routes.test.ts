import { describe, expect, it } from 'vitest';
import { createAdminRoutes } from './routes';

describe('Admin route registry', () => {
    it('does not register the removed Categories page', () => {
        const paths = createAdminRoutes(document.createElement('div')).map((route) => route.path);
        expect(paths).not.toContain('/app/categories');
    });

    it('registers plugin management screens behind the catalog permission', () => {
        const routes = createAdminRoutes(document.createElement('div'));
        const catalog = routes.find((route) => route.path === '/app/plugins');
        const details = routes.find((route) => route.path === '/app/plugins/:pluginId');
        const publications = routes.find((route) => route.path === '/app/plugin-publications');
        expect(catalog?.meta?.requiresPermission).toBe('view-plugin-management');
        expect(details?.meta?.requiresPermission).toBe('view-plugin-management');
        expect(publications?.meta?.requiresPermission).toBe('view-plugin-management');
    });
});
