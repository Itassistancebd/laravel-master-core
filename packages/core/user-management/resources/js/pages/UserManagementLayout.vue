<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, RouterView, useRoute } from 'vue-router';
import { getCapabilities } from '../api';
import type { UserCapabilities } from '../types';

const capabilities = ref<UserCapabilities | null>(null);
const route = useRoute();
onMounted(async () => {
    try {
        capabilities.value = await getCapabilities();
    } catch {
        capabilities.value = null;
    }
});

</script>

<template>
    <div class="mc-user-management">
        <nav v-if="route.path !== '/app/users' && route.path !== '/app/users/create' && !route.path.endsWith('/edit')" class="mc-user-management__nav" aria-label="User management navigation">
            <RouterLink v-if="capabilities?.view" to="/app/users">Users</RouterLink>
            <RouterLink v-if="capabilities?.create" to="/app/users/create">Add user</RouterLink>
            <RouterLink v-if="capabilities?.view" to="/app/users/trash">Trash</RouterLink>
        </nav>
        <RouterView />
    </div>
</template>

<style scoped>
/* Keep the module navigation and routed screens on the shared Admin token scale. */
.mc-user-management__nav a {
    color: var(--mc-muted);
    font-size: var(--mc-type-ui);
    min-height: 44px;
    padding: 11px 14px;
}

.mc-user-management__nav a:hover,
.mc-user-management__nav a.router-link-exact-active {
    background: var(--mc-accent-soft);
    border-color: var(--mc-accent);
    color: var(--mc-accent-dark);
}

.mc-user-management__nav a:focus-visible {
    border-radius: var(--mc-radius-compact);
    outline: 3px solid var(--mc-control-focus);
    outline-offset: 2px;
}

.mc-user-management :deep(.mc-users-page) {
    color: var(--mc-ink);
    display: grid;
    gap: var(--mc-space-5);
    min-width: 0;
}

.mc-user-management :deep(.mc-users-page__header) {
    align-items: flex-end;
    border-bottom: 1px solid var(--mc-line);
    display: flex;
    flex-wrap: wrap;
    gap: var(--mc-space-4);
    justify-content: space-between;
    padding-bottom: var(--mc-space-4);
}

.mc-user-management :deep(.mc-users-page__heading) {
    color: var(--mc-ink);
    font-size: var(--mc-type-page-title);
    font-weight: 700;
    line-height: var(--mc-line-height-heading);
    margin: 0;
}

.mc-user-management :deep(.mc-users-page__description) {
    color: var(--mc-muted);
    font-size: var(--mc-type-body);
    line-height: var(--mc-line-height-body);
    margin: var(--mc-space-2) 0 0;
    max-width: 68ch;
}

.mc-user-management :deep(.mc-users-page__actions),
.mc-user-management :deep(.mc-users-page__form-actions) {
    align-items: center;
    display: flex;
    flex-wrap: wrap;
    gap: var(--mc-space-2);
}

.mc-user-management :deep(.mc-users-page__filters) {
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    box-shadow: var(--mc-shadow-card);
    display: grid;
    gap: var(--mc-space-4);
    grid-template-columns: repeat(3, minmax(0, 1fr));
    padding: var(--mc-space-4);
}

.mc-user-management :deep(.mc-users-page__filters--trash) {
    grid-template-columns: minmax(0, 1fr);
    max-width: 45rem;
}

.mc-user-management :deep(.mc-users-page__detail-actions) {
    display: flex;
    flex-wrap: wrap;
    gap: var(--mc-space-2);
    margin-top: var(--mc-space-5);
}

.mc-user-management :deep(.mc-users-page__surface) {
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    box-shadow: var(--mc-shadow-card);
    min-width: 0;
    padding: clamp(18px, 2.2vw, 28px);
}

.mc-user-management :deep(.mc-users-page__facts) {
    border-top: 1px solid var(--mc-line);
    display: grid;
    gap: 0 var(--mc-space-6);
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin: var(--mc-space-6) 0 0;
}

.mc-user-management :deep(.mc-users-page__fact) {
    border-bottom: 1px solid var(--mc-line);
    min-width: 0;
    padding: var(--mc-space-4) 0;
}

.mc-user-management :deep(.mc-users-page__fact dt) {
    color: var(--mc-muted);
    font-size: var(--mc-type-label);
    font-weight: 600;
}

.mc-user-management :deep(.mc-users-page__fact dd) {
    color: var(--mc-ink);
    font-size: var(--mc-type-body);
    margin: var(--mc-space-1) 0 0;
    overflow-wrap: anywhere;
}

.mc-user-management :deep(.mc-users-page__status) {
    border-radius: var(--mc-radius-compact);
    display: inline-flex;
    font-size: var(--mc-type-caption);
    font-weight: 600;
    line-height: 1.4;
    padding: 4px 9px;
}

.mc-user-management :deep(.mc-users-page__status--good) {
    background: var(--mc-good-soft);
    color: var(--mc-good);
}

.mc-user-management :deep(.mc-users-page__status--warning) {
    background: var(--mc-warn-soft);
    color: var(--mc-warn);
}

.mc-user-management :deep(.mc-users-page__status--neutral) {
    background: var(--mc-canvas);
    color: var(--mc-muted);
}

.mc-user-management :deep(.mc-users-page__permission-note) {
    color: var(--mc-muted);
    font-size: var(--mc-type-ui);
    margin: calc(-1 * var(--mc-space-2)) 0 0;
}

.mc-user-management :deep(.mc-users-page__bulk-actions) {
    align-items: center;
    background: var(--mc-accent-soft);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    display: flex;
    flex-wrap: wrap;
    gap: var(--mc-space-2);
    padding: var(--mc-space-3);
}

.mc-user-management :deep(.mc-users-page__bulk-actions > span) {
    color: var(--mc-ink);
    font-size: var(--mc-type-ui);
    font-weight: 600;
    margin-right: var(--mc-space-2);
}

.mc-user-management :deep(.mc-users-page__error) {
    background: var(--mc-bad-soft);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-compact);
    color: var(--mc-bad);
    padding: var(--mc-space-3);
}

.mc-user-management :deep(.mc-users-page__table-region) {
    min-width: 0;
}

/* Match the Users table headings to the shared sidebar color and keep sort controls legible. */
.mc-user-management :deep(.mc-users-page--list .mc-table thead),
.mc-user-management :deep(.mc-users-page--list .mc-table th) {
    background: var(--mc-sidebar);
    border-color: var(--mc-sidebar-hover);
    color: #fff;
    font-size: var(--mc-type-table, 15px);
}

.mc-user-management :deep(.mc-users-page--list .mc-table th .mc-table__sort) {
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-table th .mc-table__sort:hover) {
    background: transparent;
    text-decoration: none;
}

.mc-user-management :deep(.mc-users-page--list .mc-table th .mc-table__sort-indicator) {
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-table th),
.mc-user-management :deep(.mc-users-page--list .mc-table td) {
    border: 1px solid var(--mc-line);
}

.mc-user-management :deep(.mc-users-page--list .mc-table th) {
    border-color: var(--mc-sidebar-hover);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--view) {
    color: var(--mc-muted);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--view:hover) {
    background: var(--mc-sidebar);
    border-color: var(--mc-sidebar);
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--edit) {
    color: var(--mc-accent-dark);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--edit:hover) {
    background: var(--mc-accent-dark);
    border-color: var(--mc-accent-dark);
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--activate) {
    color: var(--mc-good);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--activate:hover) {
    background: #166534;
    border-color: #166534;
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--deactivate) {
    color: var(--mc-warn);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--deactivate:hover) {
    background: var(--mc-warn);
    border-color: var(--mc-warn);
    color: #fff;
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--danger) {
    color: var(--mc-bad);
}

.mc-user-management :deep(.mc-users-page--list .mc-user-actions .mc-icon-action--danger:hover) {
    background: var(--mc-bad);
    border-color: var(--mc-bad);
    color: #fff;
}

.mc-user-management :deep(.mc-users-page__table-scroll-cue) {
    color: var(--mc-muted);
    display: none;
    font-size: var(--mc-type-caption);
    margin: 0 0 var(--mc-space-2);
}

.mc-user-management :deep(.mc-users-page__breadcrumbs) {
    align-items: center;
    color: var(--mc-muted);
    display: flex;
    flex-wrap: wrap;
    font-size: var(--mc-type-ui);
    gap: var(--mc-space-2);
    min-height: 24px;
}

.mc-user-management :deep(.mc-users-page__breadcrumbs a) {
    color: inherit;
    text-decoration: none;
}

.mc-user-management :deep(.mc-users-page__breadcrumbs a:hover) {
    color: var(--mc-accent-dark);
    text-decoration: underline;
    text-underline-offset: 3px;
}

.mc-user-management :deep(.mc-users-page__breadcrumbs [aria-current="page"]) {
    color: var(--mc-ink);
    font-weight: 650;
}

.mc-user-management :deep(.mc-users-page__summary-grid) {
    display: grid;
    gap: var(--mc-space-4);
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.mc-user-management :deep(.mc-users-page__summary) {
    align-items: center;
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    box-shadow: var(--mc-shadow-card);
    display: flex;
    gap: var(--mc-space-4);
    min-height: 104px;
    padding: var(--mc-space-4) var(--mc-space-5);
}

.mc-user-management :deep(.mc-users-page__summary-icon) {
    align-items: center;
    background: var(--mc-accent-soft);
    border-radius: 12px;
    color: var(--mc-accent);
    display: inline-flex;
    flex: 0 0 48px;
    height: 48px;
    justify-content: center;
}

.mc-user-management :deep(.mc-users-page__summary-icon svg) { height: 24px; width: 24px; }
.mc-user-management :deep(.mc-users-page__summary-icon--active) { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-user-management :deep(.mc-users-page__summary-icon--inactive) { background: var(--mc-canvas); color: var(--mc-muted); }
.mc-user-management :deep(.mc-users-page__summary--loading) { align-items: center; color: var(--mc-muted); font-size: var(--mc-type-ui); }
.mc-user-management :deep(.mc-users-page__summary p) { color: var(--mc-muted); font-size: var(--mc-type-ui); margin: 0; }
.mc-user-management :deep(.mc-users-page__summary strong) { color: var(--mc-ink); display: block; font-size: var(--mc-type-kpi); font-variant-numeric: tabular-nums; line-height: 1.15; margin-top: 2px; }
.mc-user-management :deep(.mc-users-page__summary small) { color: var(--mc-subtle); display: block; font-size: var(--mc-type-caption); margin-top: 3px; }
.mc-user-management :deep(.mc-users-page__actions svg) { flex: 0 0 17px; height: 17px; width: 17px; }
.mc-user-management :deep(.mc-users-page__user-cell) { align-items: center; display: inline-flex; gap: var(--mc-space-3); min-width: 180px; }
.mc-user-management :deep(.mc-users-page__user-avatar) { align-items: center; background: var(--mc-accent-soft); border: 1px solid #dbeafe; border-radius: 50%; color: var(--mc-accent-dark); display: inline-flex; flex: 0 0 34px; font-size: var(--mc-type-ui); font-weight: 700; height: 34px; justify-content: center; }

.mc-user-management :deep(.mc-users-page__back) {
    align-items: center;
    display: inline-flex;
    gap: var(--mc-space-2);
    min-height: var(--mc-control-height);
    text-decoration: none;
}

.mc-user-management :deep(.mc-users-page__back svg) { height: 17px; width: 17px; }
.mc-user-management :deep(.mc-users-page__role-options) { border: 0; display: grid; gap: var(--mc-space-2); margin: 0; min-width: 0; padding: 0; }
.mc-user-management :deep(.mc-users-page__role-options) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.mc-user-management :deep(.mc-users-page__role-options label) { border-radius: var(--mc-radius-control); }
.mc-user-management :deep(.mc-users-page__role-options label span) { min-width: 0; overflow-wrap: anywhere; }
.mc-user-management :deep(.mc-users-page__role-options label:hover) { border-color: var(--mc-line); background: var(--mc-canvas); }
.mc-user-management :deep(.mc-users-page__role-options input) { accent-color: var(--mc-accent); flex: 0 0 auto; height: 18px; width: 18px; }

/* Mirror the Roles form's left-right card layout while keeping narrow screens stacked. */
.mc-user-management :deep(.mc-users-page--form .mc-users-page__header) { align-items: center; border-bottom: 0; justify-content: flex-start; padding-bottom: 0; }
.mc-user-management :deep(.mc-users-page--form .mc-users-page__back) { margin-left: auto; }
.mc-user-management :deep(.mc-users-page--form .mc-users-page__heading) { font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; }
.mc-user-management :deep(.mc-users-page--form .mc-users-page__description) { font-size: 14px; margin-top: 6px; }
.mc-user-management :deep(.mc-users-page--form .mc-users-page__surface) { border-radius: 14px; padding: 20px; }
.mc-user-management :deep(.mc-users-page__form-panel-heading) { align-items: center; display: flex; gap: 11px; margin-bottom: 18px; min-width: 0; }
.mc-user-management :deep(.mc-users-page__form-panel-icon) { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 30px; height: 30px; justify-content: center; width: 30px; }
.mc-user-management :deep(.mc-users-page__form-panel-icon svg) { height: 18px; width: 18px; }
.mc-user-management :deep(.mc-users-page__form-panel-heading h2) { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-user-management :deep(.mc-users-page__form-panel-heading p) { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
/* Give account identity fields the wider column and keep role assignment compact on desktop. */
.mc-user-management :deep(.mc-users-page__form) { align-items: start; display: grid; gap: 15px; grid-template-columns: minmax(0, 1.7fr) minmax(220px, .8fr); min-width: 0; }
.mc-user-management :deep(.mc-users-page__form--single) { grid-template-columns: minmax(0, 1fr); }
.mc-user-management :deep(.mc-users-page__form .mc-form-section) { border-radius: 12px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 16px; }
.mc-user-management :deep(.mc-users-page__form .mc-form-section__heading) { display: block; margin-bottom: 13px; }
.mc-user-management :deep(.mc-users-page__form .mc-form-section__heading h2) { font-size: 16px; font-weight: 700; }
.mc-user-management :deep(.mc-users-page__form .mc-form-section__heading p) { font-size: 13px; line-height: 1.45; margin-top: 3px; }
.mc-user-management :deep(.mc-users-page__form .mc-form-section__fields) { grid-template-columns: minmax(0, 1fr); }
/* Keep the two account fields side by side on wider screens. */
.mc-user-management :deep(.mc-users-page__form-section--account .mc-form-section__fields) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.mc-user-management :deep(.mc-users-page__form .mc-users-page__role-options) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.mc-user-management :deep(.mc-users-page__form-error), .mc-user-management :deep(.mc-users-page__form-actions) { grid-column: 1 / -1; }
.mc-user-management :deep(.mc-users-page__form-actions) { border-top: 1px solid var(--mc-line); margin-top: 1px; padding-top: 15px; }
.mc-user-management :deep(.mc-users-page__form-actions > *) { min-width: 140px; }
/* Keep role choices readable when the side-by-side form leaves a narrow role card. */
@media (max-width: 1150px) {
    .mc-user-management :deep(.mc-users-page__form .mc-users-page__role-options) { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 900px) {
    .mc-user-management :deep(.mc-users-page__form) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__form-error), .mc-user-management :deep(.mc-users-page__form-actions) { grid-column: auto; }
}
@media (max-width: 520px) {
    .mc-user-management :deep(.mc-users-page--form .mc-users-page__heading-icon) { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-user-management :deep(.mc-users-page--form .mc-users-page__heading-icon svg) { height: 24px; width: 24px; }
    .mc-user-management :deep(.mc-users-page--form .mc-users-page__heading) { font-size: 25px; }
    .mc-user-management :deep(.mc-users-page--form .mc-users-page__description) { font-size: 13px; }
    .mc-user-management :deep(.mc-users-page--form .mc-users-page__surface) { padding: 15px; }
    .mc-user-management :deep(.mc-users-page__form-section--account .mc-form-section__fields) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__form .mc-users-page__role-options) { grid-template-columns: minmax(0, 1fr); }
}

.mc-user-management :deep(.mc-users-page__identity) {
    align-items: center;
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    box-shadow: var(--mc-shadow-card);
    display: flex;
    gap: var(--mc-space-4);
    min-width: 0;
    padding: var(--mc-space-5);
}

.mc-user-management :deep(.mc-users-page__identity-avatar) {
    align-items: center;
    background: var(--mc-accent-soft);
    border: 1px solid #dbeafe;
    border-radius: 50%;
    color: var(--mc-accent-dark);
    display: inline-flex;
    flex: 0 0 52px;
    font-size: 18px;
    font-weight: 700;
    height: 52px;
    justify-content: center;
}

.mc-user-management :deep(.mc-users-page__identity-copy) { min-width: 0; }
.mc-user-management :deep(.mc-users-page__identity-copy h2) { color: var(--mc-ink); font-size: var(--mc-type-card-title); font-weight: 700; line-height: var(--mc-line-height-heading); margin: 0; overflow-wrap: anywhere; }
.mc-user-management :deep(.mc-users-page__identity-copy p) { color: var(--mc-muted); font-size: var(--mc-type-body); margin: var(--mc-space-1) 0 0; overflow-wrap: anywhere; }
.mc-user-management :deep(.mc-users-page__identity > .mc-users-page__status) { margin-left: auto; }

.mc-user-management :deep(.mc-users-page__detail-grid) { align-items: start; display: grid; gap: var(--mc-space-4); grid-template-columns: minmax(0, 1.45fr) minmax(250px, .8fr); }
.mc-user-management :deep(.mc-users-page__section-heading) { border-bottom: 1px solid var(--mc-line); margin: calc(-1 * var(--mc-space-1)) 0 var(--mc-space-3); padding-bottom: var(--mc-space-3); }
.mc-user-management :deep(.mc-users-page__section-heading h2) { color: var(--mc-ink); font-size: var(--mc-type-card-title); font-weight: 700; margin: 0; }
.mc-user-management :deep(.mc-users-page__section-heading p) { color: var(--mc-muted); font-size: var(--mc-type-ui); margin: var(--mc-space-1) 0 0; }
.mc-user-management :deep(.mc-users-page__role-list) { display: flex; flex-wrap: wrap; gap: var(--mc-space-2); list-style: none; margin: 0; padding: 0; }
.mc-user-management :deep(.mc-users-page__role-list li) { background: var(--mc-accent-soft); border: 1px solid #cfe0ff; border-radius: 999px; color: var(--mc-accent-dark); font-size: var(--mc-type-ui); font-weight: 600; padding: 6px 10px; }
.mc-user-management :deep(.mc-users-page__empty) { color: var(--mc-muted); font-size: var(--mc-type-body); margin: 0; }
.mc-user-management :deep(.mc-users-page__loading) { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: var(--mc-radius-card); color: var(--mc-muted); padding: var(--mc-space-5); }

@media (max-width: 767px) {
    .mc-user-management :deep(.mc-users-page__filters) {
        grid-template-columns: minmax(0, 1fr);
    }

    .mc-user-management :deep(.mc-users-page__facts) {
        grid-template-columns: minmax(0, 1fr);
    }

    .mc-user-management :deep(.mc-users-page__table-scroll-cue) {
        display: block;
    }

    .mc-user-management :deep(.mc-users-page__summary-grid) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__detail-grid) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__identity) { flex-wrap: wrap; padding: var(--mc-space-4); }
    .mc-user-management :deep(.mc-users-page__identity > .mc-users-page__status) { margin-left: 0; }
    .mc-user-management :deep(.mc-users-page__form-actions > *) { flex: 1 1 100%; }
    .mc-user-management :deep(.mc-users-page__actions > *) { flex: 1 1 calc(50% - var(--mc-space-2)); justify-content: center; }
}

@media (min-width: 768px) and (max-width: 1023px) {
    .mc-user-management :deep(.mc-users-page__filters:not(.mc-users-page__filters--trash)) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* The Users index follows the Roles page composition while keeping its own data workflow. */
.mc-user-management :deep(.mc-users-page--list) { gap: 18px; }
.mc-user-management :deep(.mc-users-page__breadcrumbs) { font-size: var(--mc-type-caption); gap: 9px; }
.mc-user-management :deep(.mc-users-page__breadcrumbs a) { align-items: center; display: inline-flex; gap: 7px; }
.mc-user-management :deep(.mc-users-page__breadcrumbs svg) { height: 15px; width: 15px; }
.mc-user-management :deep(.mc-users-page__page-heading) { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-user-management :deep(.mc-users-page__heading-icon) { align-items: center; background: #e6efff; border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; }
.mc-user-management :deep(.mc-users-page__heading-icon svg) { height: 29px; width: 29px; }
.mc-user-management :deep(.mc-users-page__page-heading h1) { color: var(--mc-ink); font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; margin: 0; text-wrap: balance; }
.mc-user-management :deep(.mc-users-page__page-heading p) { color: var(--mc-muted); font-size: 14px; margin: 6px 0 0; }
.mc-user-management :deep(.mc-users-page__metrics) { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-user-management :deep(.mc-users-page__metric) { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-user-management :deep(.mc-users-page__metric-icon) { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-user-management :deep(.mc-users-page__metric-icon svg) { height: 26px; width: 26px; }
.mc-user-management :deep(.mc-users-page__metric-icon--blue) { background: #eaf2ff; color: var(--mc-accent); }
.mc-user-management :deep(.mc-users-page__metric-icon--green) { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-user-management :deep(.mc-users-page__metric-icon--neutral) { background: var(--mc-canvas); color: var(--mc-muted); }
.mc-user-management :deep(.mc-users-page__metric-icon--amber) { background: var(--mc-warn-soft); color: var(--mc-warn); }
.mc-user-management :deep(.mc-users-page__metric-copy) { align-self: end; min-width: 0; }
.mc-user-management :deep(.mc-users-page__metric-copy h2) { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-user-management :deep(.mc-users-page__metric-copy strong) { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-user-management :deep(.mc-users-page__metric-detail) { align-self: start; color: var(--mc-subtle); font-size: 11px; grid-column: 2; line-height: 1.3; min-width: 0; }
.mc-user-management :deep(.mc-users-page__panel) { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); display: flex; flex-direction: column; gap: 0; min-width: 0; padding: 20px; }
.mc-user-management :deep(.mc-users-page__panel-heading) { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; min-width: 0; }
.mc-user-management :deep(.mc-users-page__panel-title) { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-user-management :deep(.mc-users-page__panel-icon) { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 30px; height: 30px; justify-content: center; }
.mc-user-management :deep(.mc-users-page__panel-icon svg) { height: 18px; width: 18px; }
.mc-user-management :deep(.mc-users-page__panel-heading h2) { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-user-management :deep(.mc-users-page__panel-heading p) { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-user-management :deep(.mc-users-page__actions) { gap: 9px; }
.mc-user-management :deep(.mc-users-page__actions svg) { flex: 0 0 17px; height: 17px; width: 17px; }
.mc-user-management :deep(.mc-users-page__trash-action) { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 8px; color: var(--mc-ink); display: inline-flex; font-size: 13px; font-weight: 620; gap: 7px; min-height: 44px; padding: 0 12px; text-decoration: none; }
.mc-user-management :deep(.mc-users-page__trash-action:hover) { background: #f6f8fc; border-color: #bccce4; }
.mc-user-management :deep(.mc-users-page__permission-note) { color: var(--mc-muted); font-size: var(--mc-type-caption); line-height: 1.45; margin: 10px 0 0; }
.mc-user-management :deep(.mc-users-page__filters) { background: transparent; border: 0; border-radius: 0; box-shadow: none; display: grid; gap: 14px; grid-template-columns: minmax(0, 1.3fr) repeat(2, minmax(0, 1fr)) auto; margin: 20px 0 16px; padding: 0; }
.mc-user-management :deep(.mc-users-page__filters .mc-field) { min-width: 0; }
.mc-user-management :deep(.mc-users-page__filters .mc-field__label) { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }
.mc-user-management :deep(.mc-users-page__filters .mc-control) { min-width: 0; }
.mc-user-management :deep(.mc-users-page__filters .mc-button[aria-label="Refresh users"]) { align-items: center; display: inline-flex; gap: 7px; min-height: 42px; padding-inline: 12px; white-space: nowrap; }
.mc-user-management :deep(.mc-users-page__filters .mc-button[aria-label="Refresh users"] svg) { flex: 0 0 17px; height: 17px; width: 17px; }
.mc-user-management :deep(.mc-users-page__table-region) { min-width: 0; }
.mc-user-management :deep(.mc-users-page__bulk-actions) { margin: 0 0 14px; }

/* Keep every Users column visible on wide screens; the shared table keeps horizontal scrolling below desktop. */
@media (min-width: 1200px) {
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table table) { min-width: 0; table-layout: fixed; width: 100%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td) { padding-inline: 6px; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th) { white-space: normal; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(1)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(1)) { width: 3.5%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(2)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(2)) { width: 4.5%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(3)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(3)) { width: 15%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(4)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(4)) { overflow-wrap: anywhere; white-space: normal; width: 17%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(5)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(5)) { width: 14%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(6)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(6)) { width: 11%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(7)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(7)) { width: 9%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table th:nth-child(8)), .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-table td:nth-child(8)) { width: 20%; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-users-page__user-cell) { min-width: 0; width: 100%; white-space: normal; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-users-page__user-cell > span:last-child) { min-width: 0; overflow-wrap: anywhere; white-space: normal; }
    .mc-admin .mc-user-management :deep(.mc-users-page--list .mc-user-actions) { gap: 5px; }
}

@media (max-width: 1199px) {
    .mc-user-management :deep(.mc-users-page__metrics) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 900px) {
    .mc-user-management :deep(.mc-users-page__filters) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-user-management :deep(.mc-users-page__filters .mc-field:first-child) { grid-column: 1 / -1; }
    .mc-user-management :deep(.mc-users-page__filters .mc-button[aria-label="Refresh users"]) { grid-column: 1 / -1; justify-self: start; }
}
@media (max-width: 520px) {
    .mc-user-management :deep(.mc-users-page--list) { gap: 15px; }
    .mc-user-management :deep(.mc-users-page__page-heading) { align-items: flex-start; gap: 11px; }
    .mc-user-management :deep(.mc-users-page__heading-icon) { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-user-management :deep(.mc-users-page__heading-icon svg) { height: 24px; width: 24px; }
    .mc-user-management :deep(.mc-users-page__page-heading h1) { font-size: 25px; }
    .mc-user-management :deep(.mc-users-page__page-heading p) { font-size: 13px; }
    .mc-user-management :deep(.mc-users-page__metrics) { gap: 9px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-user-management :deep(.mc-users-page__metric) { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-user-management :deep(.mc-users-page__metric-icon) { border-radius: 12px; height: 38px; width: 38px; }
    .mc-user-management :deep(.mc-users-page__metric-icon svg) { height: 21px; width: 21px; }
    .mc-user-management :deep(.mc-users-page__metric-copy h2) { font-size: 11px; }
    .mc-user-management :deep(.mc-users-page__metric-copy strong) { font-size: 22px; }
    .mc-user-management :deep(.mc-users-page__metric-detail) { font-size: 10px; }
    .mc-user-management :deep(.mc-users-page__panel) { border-radius: 12px; padding: 15px; }
    .mc-user-management :deep(.mc-users-page__panel-heading) { align-items: flex-start; }
    .mc-user-management :deep(.mc-users-page__actions) { width: 100%; }
    .mc-user-management :deep(.mc-users-page__actions > *) { flex: 1 1 calc(50% - var(--mc-space-2)); justify-content: center; }
    .mc-user-management :deep(.mc-users-page__filters) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__filters .mc-field:first-child) { grid-column: auto; }
    .mc-user-management :deep(.mc-users-page__table-scroll-cue) { display: block; }
}
@media (max-width: 360px) {
    .mc-user-management :deep(.mc-users-page__metrics) { grid-template-columns: minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__metric) { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-user-management :deep(.mc-users-page__metric-icon) { height: 44px; width: 44px; }
}
</style>
