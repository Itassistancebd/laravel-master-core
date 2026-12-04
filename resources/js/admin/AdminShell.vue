<script setup lang="ts">
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { authenticatedUser } from '@itassistance-bd/auth';
import { getCurrentPermissions } from '@itassistance-bd/roles-permissions';
import AdminIcon from './AdminIcon.vue';
import { applyAdminFavicon } from './branding';

interface NavItem { label: string; to: string; ability: string | null; icon: string; group: 'Workspace' | 'System' | 'Account' }
interface CoreNotification { id: string; title: string; message: string; created_at: string; read_at: string | null }
const route = useRoute();
const router = useRouter();
const mountPoint = document.querySelector<HTMLElement>('#master-core-auth, #master-core-settings');
const notificationsApiBase = mountPoint?.dataset.notificationsApiBase ?? '/api/v1/notifications';
const settingsPublicApiBase = mountPoint?.dataset.settingsPublicApiBase ?? '/api/v1/settings/public';
const masterCoreName = ref(mountPoint?.dataset.masterCoreName ?? 'Master Core');
const masterCoreDescription = ref(mountPoint?.dataset.masterCoreDescription ?? 'Administration');
const masterCoreLogo = ref(mountPoint?.dataset.masterCoreLogo ?? '');
// Keep the Core version visible even when a host page omits its optional data attribute.
const masterCoreVersion = mountPoint?.dataset.masterCoreVersion?.trim() || '1.0.0';
const brandingReady = ref(mountPoint?.dataset.masterCoreBrandingReady === 'true');
const showBackToTop = ref(false);
const access = ref<Record<string, boolean>>({});
const unread = ref<number | null>(null);
const notifications = ref<CoreNotification[]>([]);
const notificationError = ref('');
const mobileOpen = ref(false);
const collapsed = ref(false);
const profileOpen = ref(false);
const appMenuOpen = ref(false);
const notificationOpen = ref(false);
const userGroupOpen = ref(false);
const mobileViewportQuery = window.matchMedia('(max-width: 760px)');
const isMobileViewport = ref(mobileViewportQuery.matches);
const pageSearchOpen = ref(false);
const pageSearchQuery = ref('');
const pageSearchInput = ref<HTMLInputElement | null>(null);
const pageSearchTrigger = ref<HTMLButtonElement | null>(null);
const mobileMenuTrigger = ref<HTMLButtonElement | null>(null);
const profileTrigger = ref<HTMLButtonElement | null>(null);
const logoutError = ref('');
const signingOut = ref(false);
const navigationExpanded = computed(() => isMobileViewport.value ? mobileOpen.value : !collapsed.value);

const items: NavItem[] = [
    { label: 'Dashboard', to: '/app', ability: null, icon: 'grid', group: 'Workspace' },
    { label: 'Users', to: '/app/users', ability: 'users', icon: 'users', group: 'Workspace' },
    { label: 'Roles & Permissions', to: '/app/roles', ability: 'roles', icon: 'shield', group: 'Workspace' },
    { label: 'Permissions', to: '/app/permissions', ability: 'permissions', icon: 'key', group: 'Workspace' },
    { label: 'Module Manager', to: '/app/modules', ability: 'modules', icon: 'layers', group: 'System' },
    { label: 'Plugin Management', to: '/app/plugins', ability: 'plugins', icon: 'layers', group: 'System' },
    { label: 'Plugin Publications', to: '/app/plugin-publications', ability: 'plugin_publications', icon: 'shield', group: 'System' },
    { label: 'System Health', to: '/app/system-health', ability: 'health', icon: 'heart', group: 'System' },
    { label: 'Audit Logs', to: '/app/audit-logs', ability: 'audit', icon: 'clock', group: 'System' },
    { label: 'Notifications', to: '/app/notifications', ability: null, icon: 'bell', group: 'System' },
    { label: 'Account Security', to: '/app/account-security', ability: null, icon: 'key', group: 'Account' },
    { label: 'Settings', to: '/admin/settings', ability: 'settings', icon: 'settings', group: 'Account' },
];
const visibleItems = computed(() => items.filter((item) => item.ability === null || access.value[item.ability]));
const navigationGroups = computed(() => (['Workspace', 'System', 'Account'] as const)
    .map((label) => ({ label, items: visibleItems.value.filter((item) => item.group === label) }))
    .filter((group) => group.items.length > 0));
const workspaceItems = computed(() => navigationGroups.value.find((group) => group.label === 'Workspace')?.items ?? []);
const standaloneWorkspaceItems = computed(() => workspaceItems.value.filter((item) => item.to === '/app'));
const userManagementItems = computed(() => workspaceItems.value.filter((item) => item.to !== '/app'));
const userManagementActive = computed(() => userManagementItems.value.some((item) => route.path.startsWith(item.to)));
const hasUserManagementBreadcrumb = computed(() => ['/app/users', '/app/roles', '/app/permissions'].some((path) => route.path === path || route.path.startsWith(`${path}/`)));
const pageSearchResults = computed(() => {
    const query = pageSearchQuery.value.trim().toLocaleLowerCase();
    return visibleItems.value.filter((item) => !query || item.label.toLocaleLowerCase().includes(query));
});
const title = computed(() => {
    if (route.path === '/app') return 'Dashboard';
    if (route.path.startsWith('/app/account-security')) return 'Account security';
    return items.find((item) => item.to !== '/app' && route.path.startsWith(item.to))?.label ?? 'Master Core';
});
function syncDocumentTitle(): void {
    document.title = `${title.value} · ${masterCoreName.value}`;
}
function setFavicon(url: unknown): void {
    applyAdminFavicon(url);
}
setFavicon(mountPoint?.dataset.masterCoreFavicon);
syncDocumentTitle();
watch([title, masterCoreName], async () => {
    await nextTick();
    syncDocumentTitle();
}, { immediate: true });
function focusableElements(container: HTMLElement | null): HTMLElement[] {
    return Array.from(container?.querySelectorAll<HTMLElement>('a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])') ?? [])
        .filter((element) => !element.closest('[aria-hidden="true"], [hidden]'));
}
async function openMobileNavigation(): Promise<void> {
    mobileOpen.value = true;
    await nextTick();
    focusableElements(document.querySelector('.mc-admin__sidebar'))[0]?.focus();
}
async function closeMobileNavigation(): Promise<void> {
    if (!mobileOpen.value) return;
    mobileOpen.value = false;
    await nextTick();
    mobileMenuTrigger.value?.focus();
}
function toggleSidebar(): void {
    if (isMobileViewport.value) {
        if (mobileOpen.value) void closeMobileNavigation();
        else void openMobileNavigation();
    } else collapsed.value = !collapsed.value;
}
function handleMobileViewportChange(event: MediaQueryListEvent): void {
    isMobileViewport.value = event.matches;
    if (!event.matches) mobileOpen.value = false;
}
async function openPageSearch(): Promise<void> { pageSearchOpen.value = true; await nextTick(); pageSearchInput.value?.focus(); }
async function closePageSearch(): Promise<void> { pageSearchOpen.value = false; pageSearchQuery.value = ''; await nextTick(); pageSearchTrigger.value?.focus(); }
async function closeProfileMenu(returnFocus = true): Promise<void> {
    profileOpen.value = false;
    if (returnFocus) { await nextTick(); profileTrigger.value?.focus(); }
}
function handlePageSearchShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLocaleLowerCase() === 'k' && !mobileOpen.value) { event.preventDefault(); void openPageSearch(); }
    else if (event.key === 'Escape') {
        if (pageSearchOpen.value) { event.preventDefault(); void closePageSearch(); }
        else if (mobileOpen.value) { event.preventDefault(); void closeMobileNavigation(); }
        else if (profileOpen.value) { event.preventDefault(); void closeProfileMenu(); }
        else if (appMenuOpen.value || notificationOpen.value) { event.preventDefault(); closePopups(); }
    } else if (event.key === 'Tab' && mobileOpen.value) {
        const items = focusableElements(document.querySelector('.mc-admin__sidebar'));
        const first = items[0];
        const last = items[items.length - 1];
        if (!first || !last) { event.preventDefault(); return; }
        if (event.shiftKey && (document.activeElement === first || !document.querySelector('.mc-admin__sidebar')?.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && (document.activeElement === last || !document.querySelector('.mc-admin__sidebar')?.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
    }
}
function closePopups(): void { appMenuOpen.value = false; notificationOpen.value = false; profileOpen.value = false; }
function handlePopupOutsidePointer(event: PointerEvent): void {
    if (!(event.target instanceof Element) || event.target.closest('.mc-admin__popup-wrap, .mc-admin__profile-wrap')) return;
    closePopups();
}
watch(() => route.fullPath, closePopups);
function formatNotificationDate(value: string): string {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}
function scrollToTop(): void {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, behavior: prefersReducedMotion ? 'instant' : 'smooth' });
}
function updateBackToTopVisibility(): void {
    showBackToTop.value = window.scrollY > 200;
}
function handleApplicationNameUpdate(event: Event): void {
    const name = (event as CustomEvent<unknown>).detail;
    if (typeof name === 'string' && name.trim()) {
        masterCoreName.value = name.trim();
        if (mountPoint) mountPoint.dataset.masterCoreName = name.trim();
    }
}
function handleApplicationDescriptionUpdate(event: Event): void {
    const description = (event as CustomEvent<unknown>).detail;
    if (typeof description === 'string') {
        masterCoreDescription.value = description.trim() || 'Administration';
        if (mountPoint) mountPoint.dataset.masterCoreDescription = masterCoreDescription.value;
    }
}
async function loadApplicationName(): Promise<void> {
    try {
        const response = await axios.get(settingsPublicApiBase, { timeout: 1500 });
        const settings = response.data?.data;
        const name = settings?.general?.application_name;
        const description = settings?.general?.description;
        if (typeof name === 'string' && name.trim()) masterCoreName.value = name.trim();
        if (typeof description === 'string') masterCoreDescription.value = description.trim() || 'Administration';
        masterCoreLogo.value = typeof settings?.branding?.logo_url === 'string' ? settings.branding.logo_url : '';
        setFavicon(settings?.branding?.favicon_url);
    } catch { /* Keep the configured shell name when public settings are unavailable. */ }
}
async function loadNotifications(): Promise<void> {
    try {
        const [countResponse, listResponse] = await Promise.all([
            axios.get(`${notificationsApiBase}/unread-count`),
            axios.get(notificationsApiBase, { params: { status: 'all', page: 1, per_page: 10 } }),
        ]);
        unread.value = Number.isInteger(countResponse.data?.data?.unread_count) ? countResponse.data.data.unread_count : null;
        notifications.value = Array.isArray(listResponse.data?.data) ? listResponse.data.data.slice(0, 5) : [];
        notificationError.value = '';
    } catch { unread.value = null; notificationError.value = 'Notifications could not be loaded.'; }
}
onMounted(async () => {
    updateBackToTopVisibility();
    window.addEventListener('scroll', updateBackToTopVisibility, { passive: true });
    mobileViewportQuery.addEventListener('change', handleMobileViewportChange);
    window.addEventListener('keydown', handlePageSearchShortcut);
    window.addEventListener('master-core:application-name-updated', handleApplicationNameUpdate);
    window.addEventListener('master-core:application-description-updated', handleApplicationDescriptionUpdate);
    window.addEventListener('master-core:branding-updated', loadApplicationName);
    document.addEventListener('pointerdown', handlePopupOutsidePointer);
    // A stale or direct entry bundle may skip the entry-point preload; keep defaults hidden until this fetch settles.
    if (!brandingReady.value) {
        await loadApplicationName();
        brandingReady.value = true;
    }
    try {
        const permissions = new Set(await getCurrentPermissions());
        access.value = {
            users: permissions.has('view-users') || permissions.has('manage-users'),
            roles: permissions.has('view-roles'),
            permissions: permissions.has('view-permissions'),
            audit: permissions.has('view-audit-logs'),
            modules: permissions.has('view-modules'),
            plugins: permissions.has('view-plugin-management'),
            plugin_publications: permissions.has('view-plugin-management') && permissions.has('view-plugin-publications') && permissions.has('view-plugin-publication-history'),
            health: permissions.has('view-system-health'),
            settings: permissions.has('view-settings'),
        };
    } catch { /* Protected pages remain usable if the dashboard summary endpoint is unavailable. */ }
    await loadNotifications();
});
onBeforeUnmount(() => {
    window.removeEventListener('scroll', updateBackToTopVisibility);
    mobileViewportQuery.removeEventListener('change', handleMobileViewportChange);
    window.removeEventListener('keydown', handlePageSearchShortcut);
    window.removeEventListener('master-core:application-name-updated', handleApplicationNameUpdate);
    window.removeEventListener('master-core:application-description-updated', handleApplicationDescriptionUpdate);
    window.removeEventListener('master-core:branding-updated', loadApplicationName);
    document.removeEventListener('pointerdown', handlePopupOutsidePointer);
});
async function logout(): Promise<void> {
    signingOut.value = true; logoutError.value = '';
    try { await axios.post('/logout'); authenticatedUser.value = null; await router.replace('/login'); }
    catch { logoutError.value = 'Sign out could not be completed. Please try again.'; }
    finally { signingOut.value = false; }
}
</script>

<template>
    <div class="mc-admin" :class="{ 'mc-admin--branding-loading': !brandingReady, 'mc-admin--collapsed': collapsed, 'mc-admin--roles-reference': route.path.startsWith('/app/roles'), 'mc-admin--users-reference': route.path.startsWith('/app/users'), 'mc-admin--permissions-reference': route.path.startsWith('/app/permissions') }">
        <!-- Give keyboard users a direct route past the repeated admin navigation. -->
        <a class="mc-admin__skip-link" href="#mc-main-content" :inert="mobileOpen">Skip to main content</a>
        <button v-if="mobileOpen" class="mc-admin__scrim" aria-label="Close navigation" @click="closeMobileNavigation" />
        <!-- Native inert removes the closed mobile drawer from keyboard and assistive-technology navigation. -->
        <aside id="mc-admin-sidebar" class="mc-admin__sidebar" :class="{ 'mc-admin__sidebar--open': mobileOpen }" :inert="isMobileViewport && !mobileOpen" :role="mobileOpen ? 'dialog' : undefined" :aria-modal="mobileOpen ? 'true' : undefined" :aria-label="mobileOpen ? 'Main navigation' : undefined" @keydown.esc.stop.prevent="closeMobileNavigation">
            <RouterLink to="/app" class="mc-admin__brand" :class="{ 'mc-admin__brand--branded': masterCoreLogo }" @click="closeMobileNavigation">
                <span class="mc-admin__brand-mark"><img v-if="masterCoreLogo" class="mc-admin__brand-logo" :src="masterCoreLogo" :alt="masterCoreName" @error="masterCoreLogo = ''"><AdminIcon v-else-if="route.path === '/app/roles'" name="layers" /><template v-else>M</template></span><span class="mc-admin__brand-copy"><strong>{{ masterCoreName }}</strong><small>{{ masterCoreDescription }}</small></span>
            </RouterLink>
            <nav aria-label="Main navigation" class="mc-admin__nav">
                <section v-if="standaloneWorkspaceItems.length" class="mc-admin__nav-group" aria-label="Workspace">
                    <p class="mc-admin__nav-group-title">Workspace</p>
                    <RouterLink v-for="item in standaloneWorkspaceItems" :key="item.to" :to="item.to" class="mc-admin__nav-link" :class="{ 'is-active': route.path === item.to }" :aria-current="route.path === item.to ? 'page' : undefined" :title="item.label" @click="closeMobileNavigation">
                        <span class="mc-admin__nav-icon"><AdminIcon :name="item.icon" /></span><span class="mc-admin__nav-label">{{ item.label }}</span>
                    </RouterLink>
                    <div v-if="userManagementItems.length" class="mc-admin__nav-subgroup">
                        <button type="button" class="mc-admin__nav-link mc-admin__nav-parent" :class="{ 'is-active': userManagementActive }" :aria-expanded="userGroupOpen || userManagementActive" @click="userGroupOpen = !userGroupOpen">
                            <span class="mc-admin__nav-icon"><AdminIcon name="users" /></span><span class="mc-admin__nav-label">User Management</span><AdminIcon name="chevron" class="mc-admin__nav-chevron" />
                        </button>
                        <div v-if="userGroupOpen || userManagementActive" class="mc-admin__nav-children">
                            <RouterLink v-for="item in userManagementItems" :key="item.to" :to="item.to" class="mc-admin__nav-child" :class="{ 'is-active': route.path.startsWith(item.to) }" :aria-current="route.path.startsWith(item.to) ? 'page' : undefined" @click="closeMobileNavigation">
                                <span class="mc-admin__nav-child-dot" /><span>{{ item.label }}</span>
                            </RouterLink>
                        </div>
                    </div>
                </section>
                <section v-for="group in navigationGroups.filter((entry) => entry.label !== 'Workspace')" :key="group.label" class="mc-admin__nav-group" :aria-label="group.label">
                    <p class="mc-admin__nav-group-title">{{ group.label }}</p>
                    <RouterLink v-for="item in group.items" :key="item.to" :to="item.to" class="mc-admin__nav-link" :class="{ 'is-active': route.path.startsWith(item.to) }" :aria-current="route.path.startsWith(item.to) ? 'page' : undefined" :title="item.label" @click="closeMobileNavigation">
                        <span class="mc-admin__nav-icon"><AdminIcon :name="item.icon" /></span><span class="mc-admin__nav-label">{{ item.label }}</span><span v-if="item.icon === 'bell' && unread" class="mc-admin__count">{{ unread }}</span>
                    </RouterLink>
                </section>
            </nav>
            <div class="mc-admin__sidebar-footer"><span class="mc-admin__footer-mark">MC</span><span class="mc-admin__footer-copy"><strong>{{ masterCoreName }}</strong><small>Core version {{ masterCoreVersion }}</small></span></div>
        </aside>
        <div class="mc-admin__main" :inert="mobileOpen">
            <header class="mc-admin__topbar">
                <button ref="mobileMenuTrigger" class="mc-admin__menu-button" :aria-label="navigationExpanded ? 'Close navigation' : 'Open navigation'" aria-controls="mc-admin-sidebar" :aria-expanded="navigationExpanded" @click="toggleSidebar"><AdminIcon name="menu" /></button>
                <!-- Keep the user-management section visible in the shared topbar context. -->
                <div class="mc-admin__crumb" :class="{ 'mc-admin__crumb--user-management': hasUserManagementBreadcrumb }">
                    <span class="mc-admin__crumb-workspace">Workspace</span><span class="mc-admin__crumb-workspace-separator">/</span>
                    <template v-if="hasUserManagementBreadcrumb"><span class="mc-admin__crumb-parent">User Management</span><span class="mc-admin__crumb-parent-separator">/</span></template>
                    <strong>{{ title }}</strong>
                </div>
                <div class="mc-admin__top-actions">
                    <div class="mc-admin__search-wrap">
                        <button ref="pageSearchTrigger" type="button" class="mc-admin__search-button" aria-label="Search pages" :aria-expanded="pageSearchOpen" aria-haspopup="dialog" @click="pageSearchOpen ? closePageSearch() : openPageSearch()"><AdminIcon name="search" /><span>Search pages</span><kbd>Ctrl K</kbd></button>
                        <section v-if="pageSearchOpen" class="mc-admin__search-panel" role="dialog" aria-modal="false" aria-labelledby="mc-page-search-title" @keydown.esc.stop.prevent="closePageSearch">
                            <header class="mc-admin__search-header"><h2 id="mc-page-search-title">Search admin pages</h2><button type="button" class="mc-admin__search-close" aria-label="Close page search" @click="closePageSearch">×</button></header>
                            <label class="mc-admin__search-field"><AdminIcon name="search" /><input ref="pageSearchInput" v-model="pageSearchQuery" type="search" aria-label="Search admin pages" placeholder="Search pages" autocomplete="off"></label>
                            <nav class="mc-admin__search-results" aria-label="Page search results"><RouterLink v-for="item in pageSearchResults" :key="item.to" :to="item.to" @click="closePageSearch"><span class="mc-admin__search-result-icon"><AdminIcon :name="item.icon" /></span><span>{{ item.label }}</span><AdminIcon name="arrow" /></RouterLink><p v-if="pageSearchResults.length === 0" role="status">No matching pages.</p></nav>
                        </section>
                    </div>
                    <div class="mc-admin__popup-wrap">
                        <button class="mc-admin__top-icon" type="button" aria-label="Quick navigation" :aria-expanded="appMenuOpen" aria-haspopup="menu" @click="appMenuOpen = !appMenuOpen; notificationOpen = false; profileOpen = false"><AdminIcon name="apps" /></button>
                        <nav v-if="appMenuOpen" class="mc-admin__app-menu" aria-label="Quick navigation">
                            <p>Quick navigation</p><RouterLink v-for="item in visibleItems" :key="item.to" :to="item.to" @click="closePopups"><span><AdminIcon :name="item.icon" /></span>{{ item.label }}</RouterLink>
                        </nav>
                    </div>
                    <div class="mc-admin__popup-wrap">
                        <button class="mc-admin__top-icon mc-admin__notification-trigger" type="button" :aria-label="unread ? `Notifications, ${unread} unread` : 'Notifications'" :aria-expanded="notificationOpen" aria-haspopup="dialog" aria-controls="mc-notification-panel" @click="notificationOpen = !notificationOpen; appMenuOpen = false; profileOpen = false"><AdminIcon name="bell" aria-hidden="true" /><span v-if="unread" class="mc-admin__notification-dot" aria-hidden="true" /></button>
                        <section v-if="notificationOpen" id="mc-notification-panel" class="mc-admin__notification-menu" role="dialog" aria-label="Recent notifications" aria-live="polite">
                            <header><div><strong>Notifications</strong><span v-if="unread">{{ unread }} unread</span></div><RouterLink to="/app/notifications" @click="closePopups">View all</RouterLink></header>
                            <p v-if="notificationError" class="mc-admin__notification-empty" role="status">{{ notificationError }}</p>
                            <ul v-else-if="notifications.length"><li v-for="notification in notifications" :key="notification.id" :class="{ 'is-unread': !notification.read_at }"><span class="mc-admin__notification-mark"><AdminIcon name="bell" /></span><div><strong>{{ notification.title }}</strong><p>{{ notification.message }}</p><time>{{ formatNotificationDate(notification.created_at) }}</time></div></li></ul>
                            <p v-else class="mc-admin__notification-empty">You’re all caught up.</p>
                        </section>
                    </div>
                    <div class="mc-admin__profile-wrap">
                        <button ref="profileTrigger" class="mc-admin__profile" type="button" aria-controls="mc-profile-menu" :aria-expanded="profileOpen" @click="profileOpen ? closeProfileMenu(false) : (profileOpen = true); appMenuOpen = false; notificationOpen = false"><span class="mc-admin__avatar" aria-hidden="true">{{ (authenticatedUser?.name ?? authenticatedUser?.email ?? 'A').slice(0, 1).toUpperCase() }}</span><span class="mc-admin__profile-name">{{ authenticatedUser?.name ?? authenticatedUser?.email }}</span><span class="mc-admin__profile-chevron" aria-hidden="true" /></button>
                        <div v-if="profileOpen" id="mc-profile-menu" class="mc-admin__profile-menu" @keydown.esc.stop.prevent="closeProfileMenu()"><div class="mc-admin__profile-summary"><strong>{{ authenticatedUser?.name }}</strong><small>{{ authenticatedUser?.email }}</small></div><RouterLink to="/app/account-security" @click="closeProfileMenu(false)">Account security</RouterLink><button type="button" :disabled="signingOut" @click="logout">Sign out</button></div>
                    </div>
                </div>
            </header>
            <p v-if="logoutError" class="mc-admin__logout-error" role="alert">{{ logoutError }}</p>
            <main id="mc-main-content" class="mc-admin__content" tabindex="-1"><RouterView /></main>
            <footer class="mc-admin__footer">Design &amp; Develop by IT assistance BD</footer>
        </div>
        <button v-if="showBackToTop" type="button" class="mc-admin__back-to-top" aria-label="Back to top" title="Back to top" @click="scrollToTop"><AdminIcon name="arrow-up" /></button>
    </div>
</template>
