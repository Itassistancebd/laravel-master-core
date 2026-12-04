<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { CoreButton } from '@itassistance-bd/ui';
import { getSystemHealth, systemHealthApiError } from '../api';
import type { HealthCheckOutcome, HealthCheckStatus, SystemHealthSnapshot } from '../types';

const snapshot = ref<SystemHealthSnapshot | null>(null);
const loading = ref(false);
const error = ref('');
const forbidden = ref(false);
const sessionExpired = ref(false);

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    forbidden.value = false;
    sessionExpired.value = false;

    try {
        snapshot.value = await getSystemHealth();
    } catch (cause) {
        const failure = systemHealthApiError(cause);
        forbidden.value = failure.status === 403;
        sessionExpired.value = failure.status === 401;
        if (forbidden.value || sessionExpired.value) snapshot.value = null;
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}

function statusLabel(status: HealthCheckStatus | null): string {
    if (status === 'healthy') return 'Healthy';
    if (status === 'unavailable') return 'Failed';
    if (status === 'not_configured') return 'Warning';
    return 'Unknown';
}

function statusTone(status: HealthCheckStatus | null): string {
    if (status === 'healthy') return 'healthy';
    if (status === 'unavailable') return 'failed';
    if (status === 'not_configured') return 'warning';
    return 'unknown';
}

const metrics = computed(() => {
    const checks = snapshot.value?.checks ?? [];
    return [
        {
            label: 'Overall System Status',
            value: statusLabel(snapshot.value?.overall_status ?? null),
            detail: snapshot.value ? `Reported: ${snapshot.value.overall_status}` : 'No current health result',
            tone: statusTone(snapshot.value?.overall_status ?? null),
            icon: 'shield',
        },
        {
            label: 'Healthy Checks',
            value: snapshot.value ? String(checks.filter((check) => check.status === 'healthy').length) : loading.value ? '…' : '—',
            detail: 'Successful probes in this report',
            tone: 'healthy',
            icon: 'check',
        },
        {
            label: 'Warning Checks',
            value: snapshot.value ? String(checks.filter((check) => check.status === 'not_configured').length) : loading.value ? '…' : '—',
            detail: 'Checks that are not configured',
            tone: 'warning',
            icon: 'warning',
        },
        {
            label: 'Failed Checks',
            value: snapshot.value ? String(checks.filter((check) => check.status === 'unavailable').length) : loading.value ? '…' : '—',
            detail: 'Unavailable probes in this report',
            tone: 'failed',
            icon: 'failed',
        },
    ];
});

function outcomeLabel(outcome: HealthCheckOutcome): string {
    if (outcome === 'successful') return 'successful';
    if (outcome === 'failed') return 'failed';
    return 'not configured';
}

onMounted(() => { void load(); });
</script>

<template>
    <div class="mc-system-health">
        <nav class="mc-system-health__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app" aria-label="Workspace">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Workspace</span>
            </RouterLink>
            <span aria-hidden="true">›</span>
            <span>System</span>
            <span aria-hidden="true">›</span>
            <span aria-current="page">System Health &amp; Readiness</span>
        </nav>

        <header class="mc-system-health__heading">
            <span class="mc-system-health__heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <div>
                <h1>System Health &amp; Readiness</h1>
                <p>Review the approved application request and primary database checks.</p>
            </div>
        </header>

        <section class="mc-system-health__metrics" aria-label="System health metrics" :aria-busy="loading">
            <article v-for="metric in metrics" :key="metric.label" class="mc-system-health__metric">
                <span class="mc-system-health__metric-icon" :class="`tone-${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'shield'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                    <svg v-else-if="metric.icon === 'check'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg>
                    <svg v-else-if="metric.icon === 'warning'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 22 21H2L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 8l8 8m0-8-8 8"/></svg>
                </span>
                <div class="mc-system-health__metric-copy">
                    <h2>{{ metric.label }}</h2>
                    <strong class="mc-system-health__metric-value" aria-live="polite">{{ metric.value }}</strong>
                </div>
                <span class="mc-system-health__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-system-health__panel" aria-labelledby="system-health-panel-title">
            <header class="mc-system-health__panel-heading">
                <span class="mc-system-health__panel-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <div class="mc-system-health__panel-title">
                    <h2 id="system-health-panel-title">Health Check Results</h2>
                    <p>Read-only results returned by the approved diagnostic checks.</p>
                </div>
                <CoreButton class="mc-system-health__refresh" variant="secondary" :loading="loading" @click="load">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9A7 7 0 0 1 18 6l2 2M4 16l2 2a7 7 0 0 0 12.4-3"/></svg>
                    <span>Refresh checks</span>
                </CoreButton>
            </header>

            <p v-if="loading && !snapshot" class="mc-system-health__state" role="status">Running approved checks…</p>
            <p v-else-if="sessionExpired" class="mc-system-health__state mc-system-health__state--error" role="alert">
                {{ error }} <a href="/login">Sign in</a>
            </p>
            <p v-else-if="forbidden" class="mc-system-health__state mc-system-health__state--error" role="alert">{{ error }}</p>
            <p v-else-if="error && !snapshot" class="mc-system-health__state mc-system-health__state--error" role="alert">{{ error }}</p>
            <p v-if="error && snapshot" class="mc-system-health__state mc-system-health__state--error" role="alert">{{ error }}</p>

            <template v-if="snapshot">
                <div class="mc-system-health__report-meta">
                    <span class="mc-system-health__status" :class="`status-${statusTone(snapshot.overall_status)}`">
                        <span class="mc-system-health__status-dot" aria-hidden="true"></span>
                        <span>Overall: {{ statusLabel(snapshot.overall_status) }} ({{ snapshot.overall_status }})</span>
                    </span>
                    <p class="mc-system-health__checked-at">Checked at <time :datetime="snapshot.checked_at">{{ snapshot.checked_at }}</time></p>
                </div>
                <p class="mc-system-health__scope">{{ snapshot.scope }}</p>

                <section class="mc-system-health__checks" aria-labelledby="system-health-checks-title">
                    <h3 id="system-health-checks-title">Approved checks</h3>
                    <p v-if="snapshot.checks.length === 0" class="mc-system-health__empty">No checks are configured.</p>
                    <ul v-else>
                        <li v-for="check in snapshot.checks" :key="check.key" class="mc-system-health__check">
                            <div class="mc-system-health__check-heading">
                                <div class="mc-system-health__check-title">
                                    <h4>{{ check.name }}</h4>
                                    <code>{{ check.key }}</code>
                                </div>
                                <span class="mc-system-health__status" :class="`status-${statusTone(check.status)}`">
                                    <span class="mc-system-health__status-dot" aria-hidden="true"></span>
                                    {{ statusLabel(check.status) }} · {{ outcomeLabel(check.outcome) }}
                                </span>
                            </div>
                            <p>{{ check.message }}</p>
                        </li>
                    </ul>
                </section>
            </template>

            <p v-else-if="!loading && !error" class="mc-system-health__empty">No readiness results are available.</p>
        </section>
    </div>
</template>

<style scoped>
.mc-system-health { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-system-health__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-system-health__breadcrumb a { align-items: center; color: var(--mc-muted); display: inline-flex; gap: 7px; text-decoration: none; }
.mc-system-health__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-system-health__breadcrumb svg { height: 15px; width: 15px; }
.mc-system-health__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-system-health__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-system-health__heading-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; width: 54px; }
.mc-system-health__heading-icon svg { height: 30px; width: 30px; }
.mc-system-health__heading h1 { color: var(--mc-ink); font-size: clamp(27px, 2vw, 32px); font-weight: 720; letter-spacing: -.03em; line-height: 1.15; margin: 0; text-wrap: balance; }
.mc-system-health__heading p { color: var(--mc-muted); font-size: 14px; line-height: 1.5; margin: 5px 0 0; }
.mc-system-health__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-system-health__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-system-health__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-system-health__metric-icon svg { height: 26px; width: 26px; }
.mc-system-health__metric-icon.tone-healthy { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-system-health__metric-icon.tone-warning { background: var(--mc-warn-soft); color: var(--mc-warn); }
.mc-system-health__metric-icon.tone-failed { background: var(--mc-bad-soft); color: var(--mc-bad); }
.mc-system-health__metric-icon.tone-unknown { background: var(--mc-canvas); color: var(--mc-subtle); }
.mc-system-health__metric-copy { align-self: end; min-width: 0; }
.mc-system-health__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-system-health__metric-value { color: var(--mc-ink); display: block; font-size: clamp(22px, 1.8vw, 27px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; overflow-wrap: anywhere; }
.mc-system-health__metric-detail { align-self: start; color: var(--mc-subtle); font-size: 11px; grid-column: 2; line-height: 1.3; min-width: 0; }
.mc-system-health__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); display: grid; gap: 16px; min-width: 0; padding: 20px; }
.mc-system-health__panel-heading { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-system-health__panel-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 32px; height: 32px; justify-content: center; width: 32px; }
.mc-system-health__panel-icon svg { height: 19px; width: 19px; }
.mc-system-health__panel-title { min-width: 0; }
.mc-system-health__panel-title h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-system-health__panel-title p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-system-health__refresh { align-items: center; display: inline-flex; flex: 0 0 auto; gap: 7px; margin-left: auto; white-space: nowrap; }
.mc-system-health__refresh svg { height: 17px; width: 17px; }
.mc-system-health__report-meta { align-items: center; border-bottom: 1px solid var(--mc-line); display: flex; flex-wrap: wrap; gap: 12px 20px; justify-content: space-between; min-width: 0; padding-bottom: 13px; }
.mc-system-health__status { align-items: center; border-radius: 999px; display: inline-flex; flex: 0 0 auto; font-size: 13px; font-weight: 650; gap: 7px; line-height: 1.3; max-width: 100%; padding: 6px 10px; }
.mc-system-health__status-dot { background: currentColor; border-radius: 50%; flex: 0 0 8px; height: 8px; width: 8px; }
.mc-system-health__status.status-healthy { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-system-health__status.status-warning { background: var(--mc-warn-soft); color: var(--mc-warn); }
.mc-system-health__status.status-failed { background: var(--mc-bad-soft); color: var(--mc-bad); }
.mc-system-health__status.status-unknown { background: var(--mc-canvas); color: var(--mc-subtle); }
.mc-system-health__reported-value { color: currentColor; font-size: 11px; font-weight: 550; overflow-wrap: anywhere; }
.mc-system-health__checked-at { color: var(--mc-muted); font-size: 13px; margin: 0; overflow-wrap: anywhere; }
.mc-system-health__checked-at time { color: var(--mc-ink); font-variant-numeric: tabular-nums; margin-left: 4px; }
.mc-system-health__scope { color: var(--mc-muted); font-size: 14px; line-height: 1.5; margin: -5px 0 0; max-width: 90ch; }
.mc-system-health__checks { min-width: 0; }
.mc-system-health__checks h3 { color: var(--mc-ink); font-size: 16px; font-weight: 690; line-height: 1.3; margin: 0 0 5px; }
.mc-system-health__checks ul { list-style: none; margin: 0; padding: 0; }
.mc-system-health__check { border-top: 1px solid var(--mc-line); display: grid; gap: 7px; min-width: 0; padding: 14px 2px; }
.mc-system-health__check:last-child { border-bottom: 1px solid var(--mc-line); }
.mc-system-health__check-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; min-width: 0; }
.mc-system-health__check-title { align-items: baseline; display: flex; flex-wrap: wrap; gap: 8px 12px; min-width: 0; }
.mc-system-health__check-title h4 { color: var(--mc-ink); font-size: 15px; font-weight: 680; margin: 0; }
.mc-system-health__check-title code { color: var(--mc-subtle); font-family: inherit; font-size: 12px; overflow-wrap: anywhere; }
.mc-system-health__check > p { color: var(--mc-muted); font-size: 14px; line-height: 1.5; margin: 0; overflow-wrap: anywhere; }
.mc-system-health__state, .mc-system-health__empty { background: var(--mc-canvas); border: 1px solid var(--mc-line); border-radius: 9px; color: var(--mc-muted); font-size: 14px; margin: 0; padding: 14px 16px; }
.mc-system-health__state--error { background: var(--mc-bad-soft); border-color: #f2c8c4; color: var(--mc-bad); }
.mc-system-health__state a { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
@media (max-width: 1199px) { .mc-system-health__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 767px) {
    .mc-system-health { gap: 14px; }
    .mc-system-health__heading { align-items: flex-start; gap: 11px; }
    .mc-system-health__heading-icon { border-radius: 14px; flex-basis: 44px; height: 44px; width: 44px; }
    .mc-system-health__heading-icon svg { height: 24px; width: 24px; }
    .mc-system-health__heading h1 { font-size: 25px; }
    .mc-system-health__heading p { font-size: 13px; }
    .mc-system-health__metrics { gap: 9px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-system-health__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-system-health__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-system-health__metric-icon svg { height: 21px; width: 21px; }
    .mc-system-health__metric-copy h2 { font-size: 11px; }
    .mc-system-health__metric-value { font-size: 21px; }
    .mc-system-health__metric-detail { font-size: 10px; }
    .mc-system-health__panel { border-radius: 12px; padding: 15px; }
    .mc-system-health__panel-heading { align-items: flex-start; flex-wrap: wrap; }
    .mc-system-health__refresh { margin-left: 43px; }
    .mc-system-health__report-meta { align-items: flex-start; flex-direction: column; gap: 9px; }
}
@media (max-width: 359px) {
    .mc-system-health__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-system-health__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-system-health__metric-icon { height: 44px; width: 44px; }
}
</style>
