<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { getCurrentPermissions } from '@itassistance-bd/roles-permissions';
import { configurePluginManagementApi, listPluginPublications, listPlugins, pluginApiError, submitPluginPublication, transitionPluginPublication } from './api';
import type { PluginPublicationStatus, PluginPublicationSubmission, PluginRecord } from './types';

const props = withDefaults(defineProps<{ apiBase?: string }>(), { apiBase: '/api/v1/plugins' });
const rows = ref<PluginPublicationSubmission[]>([]);
const catalog = ref<PluginRecord[]>([]);
const selected = ref<PluginPublicationSubmission | null>(null);
const status = ref<PluginPublicationStatus | ''>('');
const pluginId = ref('');
const page = ref(1);
const pages = ref(1);
const busy = ref(false);
const submitting = ref(false);
const loading = ref(true);
const error = ref('');
const denied = ref(false);
const canSubmit = ref(false);
const canReview = ref(false);
const canApprove = ref(false);
const canReject = ref(false);
const canRevoke = ref(false);

async function load(): Promise<void> {
    loading.value = true; error.value = ''; denied.value = false;
    try {
        const result = await listPluginPublications({ ...(status.value ? { status: status.value } : {}), ...(pluginId.value ? { plugin_id: pluginId.value } : {}), page: page.value, per_page: 20 });
        rows.value = result.submissions; pages.value = result.meta.last_page;
        if (selected.value) selected.value = rows.value.find((row) => row.id === selected.value?.id) ?? selected.value;
    } catch (reason) {
        const failure = pluginApiError(reason); denied.value = failure.status === 403;
        error.value = denied.value ? 'Your account does not have permission to view publication history.' : failure.message;
    } finally { loading.value = false; }
}

async function submit(): Promise<void> {
    if (!pluginId.value || submitting.value) return;
    submitting.value = true; error.value = '';
    try {
        selected.value = await submitPluginPublication(pluginId.value, crypto.randomUUID());
        page.value = 1; await load();
    } catch (reason) { error.value = pluginApiError(reason).message; }
    finally { submitting.value = false; }
}

async function act(action: 'review_started' | 'approved' | 'rejected' | 'revoked'): Promise<void> {
    if (!selected.value || busy.value) return;
    let reasonCode: string | undefined;
    if (action === 'rejected' || action === 'revoked') {
        reasonCode = window.prompt(action === 'rejected'
            ? 'Reason code: signature_invalid, publisher_untrusted, compatibility_failed, dependency_blocked, package_changed, policy_violation, security_concern, other'
            : 'Reason code: security_concern, policy_violation, other') ?? undefined;
        if (!reasonCode) return;
    }
    busy.value = true; error.value = '';
    try {
        selected.value = await transitionPluginPublication(selected.value.id, action, crypto.randomUUID(), selected.value.row_version, reasonCode);
        await load();
    } catch (failure) { error.value = pluginApiError(failure).message; }
    finally { busy.value = false; }
}

function formatDate(value: string | null): string {
    if (!value) return 'Not recorded';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? 'Unavailable' : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

onMounted(async () => {
    configurePluginManagementApi(props.apiBase);
    try {
        const abilities = new Set(await getCurrentPermissions());
        canSubmit.value = abilities.has('submit-plugin-publications'); canReview.value = abilities.has('review-plugin-publications');
        canApprove.value = abilities.has('approve-plugin-publications'); canReject.value = abilities.has('reject-plugin-publications');
        canRevoke.value = abilities.has('revoke-plugin-publications');
        const result = await listPlugins({ page: 1, per_page: 100 }); catalog.value = result.plugins;
    } catch { /* Catalog access can be unavailable independently of stored submissions. */ }
    await load();
});
</script>

<template>
    <main class="mc-publications">
        <header class="mc-publications__header"><div><p class="mc-publications__eyebrow">Plugin governance</p><h1>Publication submissions</h1><p>Review recorded package submissions and immutable decisions.</p></div></header>
        <section v-if="canSubmit && catalog.length" class="mc-publications__panel" aria-label="Submit a plugin package">
            <label>Discovered package<select v-model="pluginId"><option value="">Select a package</option><option v-for="plugin in catalog" :key="plugin.id" :value="plugin.id">{{ plugin.name }} · {{ plugin.id }} · {{ plugin.version }}</option></select></label>
            <button type="button" :disabled="!pluginId || submitting" @click="submit">{{ submitting ? 'Submitting…' : 'Submit for review' }}</button>
        </section>
        <section class="mc-publications__panel">
            <div class="mc-publications__filters"><label>Status<select v-model="status" @change="page = 1; load()"><option value="">All statuses</option><option value="submitted">Submitted</option><option value="under_review">Under review</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="revoked">Revoked</option></select></label><label>Plugin ID<input v-model="pluginId" placeholder="com.example.plugin" @change="page = 1; load()"></label></div>
            <p v-if="loading" role="status">Loading publication records…</p>
            <p v-else-if="denied" role="alert">{{ error }}</p>
            <p v-else-if="error" role="alert">{{ error }}</p>
            <p v-else-if="rows.length === 0" class="mc-publications__empty">No publication submissions match these filters.</p>
            <div v-else class="mc-publications__layout">
                <ul class="mc-publications__list"><li v-for="row in rows" :key="row.id"><button type="button" :aria-current="selected?.id === row.id ? 'true' : undefined" @click="selected = row"><strong>{{ row.plugin_id }}</strong><span>{{ row.package_version }} · {{ row.status.replace('_', ' ') }}</span><small>{{ formatDate(row.updated_at) }}</small></button></li></ul>
                <article v-if="selected" class="mc-publications__detail">
                    <div class="mc-publications__title"><div><h2>{{ selected.plugin_id }}</h2><p>{{ selected.package_identity }} · {{ selected.package_version }}</p></div><span>{{ selected.status.replace('_', ' ') }}</span></div>
                    <dl><dt>Publisher / key</dt><dd>{{ selected.publisher_id ?? 'Unavailable' }} / {{ selected.key_id ?? 'Unavailable' }}</dd><dt>Content SHA-256</dt><dd class="mc-publications__hash">{{ selected.content_sha256 }}</dd><dt>Signature · trust</dt><dd>{{ selected.signature_status }} · {{ selected.publisher_trust_status }}</dd><dt>Dependencies · compatibility</dt><dd>{{ selected.dependency_status }} · {{ selected.compatibility_status }}</dd><dt>Submitted</dt><dd>{{ formatDate(selected.submitted_at) }}</dd></dl>
                    <div class="mc-publications__actions">
                        <button v-if="selected.status === 'submitted' && canReview" type="button" :disabled="busy" @click="act('review_started')">Start review</button>
                        <button v-if="selected.status === 'under_review' && canApprove" type="button" :disabled="busy" @click="act('approved')">Approve</button>
                        <button v-if="selected.status === 'under_review' && canReject" type="button" class="mc-publications__quiet" :disabled="busy" @click="act('rejected')">Reject</button>
                        <button v-if="selected.status === 'approved' && canRevoke" type="button" class="mc-publications__quiet" :disabled="busy" @click="act('revoked')">Revoke</button>
                    </div>
                    <h3>Decision history</h3><ol class="mc-publications__decisions"><li v-for="decision in selected.decisions" :key="decision.id"><strong>{{ decision.action.replace('_', ' ') }}</strong><span>{{ decision.from_state ?? 'new' }} → {{ decision.to_state }}</span><small>{{ formatDate(decision.created_at) }} · {{ decision.actor.type }} {{ decision.actor.id }}<template v-if="decision.reason_code"> · {{ decision.reason_code }}</template></small></li></ol>
                </article>
            </div>
            <footer v-if="!loading && pages > 1" class="mc-publications__pagination"><button type="button" :disabled="page <= 1" @click="page--; load()">Previous</button><span>Page {{ page }} of {{ pages }}</span><button type="button" :disabled="page >= pages" @click="page++; load()">Next</button></footer>
        </section>
    </main>
</template>

<style scoped>
.mc-publications{display:grid;gap:1.25rem;color:#172b4d}.mc-publications__header h1{margin:.15rem 0;font-size:1.65rem}.mc-publications__header p{margin:.35rem 0;color:#66758a}.mc-publications__eyebrow{font-size:.75rem;text-transform:uppercase;letter-spacing:.08em;color:#1769aa!important;font-weight:700}.mc-publications__panel{background:#fff;border:1px solid #dfe6ef;border-radius:14px;padding:1.25rem;box-shadow:0 5px 18px #18324d0a}.mc-publications__panel label{display:grid;gap:.4rem;color:#52627a;font-size:.85rem}.mc-publications__panel select,.mc-publications__panel input{min-height:40px;border:1px solid #d5deea;border-radius:8px;padding:.5rem .7rem;color:#172b4d;background:#fff}.mc-publications__panel>button,.mc-publications__actions button,.mc-publications__pagination button{border:0;border-radius:8px;background:#1769aa;color:#fff;padding:.65rem .9rem;font-weight:650;cursor:pointer}.mc-publications button:disabled{opacity:.55;cursor:not-allowed}.mc-publications__panel[aria-label]{display:flex;align-items:end;gap:.8rem}.mc-publications__panel[aria-label] label{flex:1}.mc-publications__filters{display:flex;gap:1rem;margin-bottom:1rem}.mc-publications__filters label{min-width:180px}.mc-publications__layout{display:grid;grid-template-columns:minmax(200px,.7fr) minmax(0,1.8fr);gap:1.25rem}.mc-publications__list,.mc-publications__decisions{list-style:none;margin:0;padding:0}.mc-publications__list li+li,.mc-publications__decisions li+li{border-top:1px solid #e9eef4}.mc-publications__list button{display:grid;text-align:left;gap:.25rem;width:100%;padding:.8rem;border:0;border-radius:8px;background:transparent;color:inherit;cursor:pointer}.mc-publications__list button[aria-current=true]{background:#edf5fc}.mc-publications__list span,.mc-publications__list small,.mc-publications__decisions span,.mc-publications__decisions small{color:#6b7a90;font-size:.82rem}.mc-publications__detail{border-left:1px solid #e5ebf2;padding-left:1.25rem}.mc-publications__title{display:flex;justify-content:space-between;gap:1rem;align-items:start}.mc-publications__title h2{margin:.1rem 0}.mc-publications__title p{margin:.3rem 0;color:#65748a}.mc-publications__title>span{padding:.35rem .65rem;border-radius:99px;background:#edf5fc;color:#145d97;font-size:.8rem}.mc-publications dl{display:grid;grid-template-columns:minmax(150px,.8fr) minmax(0,1.5fr);gap:.6rem;margin:1.2rem 0}.mc-publications dt{color:#6b7a90}.mc-publications dd{margin:0;overflow-wrap:anywhere}.mc-publications__hash{font-family:ui-monospace,monospace;font-size:.78rem}.mc-publications__actions{display:flex;flex-wrap:wrap;gap:.5rem}.mc-publications__actions .mc-publications__quiet{background:#edf2f7;color:#33445d}.mc-publications__detail h3{margin:1.4rem 0 .5rem}.mc-publications__decisions li{display:grid;gap:.22rem;padding:.65rem 0}.mc-publications__pagination{display:flex;justify-content:flex-end;align-items:center;gap:1rem;margin-top:1rem}.mc-publications__pagination button{background:#edf2f7;color:#33445d}.mc-publications__empty{padding:1rem;color:#68778d}@media(max-width:760px){.mc-publications__layout{grid-template-columns:1fr}.mc-publications__detail{border-left:0;border-top:1px solid #e5ebf2;padding:1rem 0 0}.mc-publications__filters{flex-direction:column}.mc-publications__panel[aria-label]{align-items:stretch;flex-direction:column}.mc-publications dl{grid-template-columns:1fr;gap:.25rem}.mc-publications dd{margin-bottom:.45rem}}
</style>
