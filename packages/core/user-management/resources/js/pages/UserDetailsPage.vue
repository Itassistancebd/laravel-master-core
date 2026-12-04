<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { CoreButton, CoreConfirmDialog, CoreToast } from '@itassistance-bd/ui';
import { getUserRoles } from '@itassistance-bd/roles-permissions';
import { getCapabilities, getUser, resendVerification, sendPasswordReset, trashUser, updateUserStatus, userApiErrorMessage } from '../api';
import type { ManagedUser, UserCapabilities } from '../types';

const route = useRoute();
const user = ref<ManagedUser | null>(null);
const capabilities = ref<UserCapabilities | null>(null);
const loading = ref(false);
const error = ref('');
const toast = ref('');
const confirmAction = ref<'activate' | 'deactivate' | 'trash' | null>(null);
const roleNames = ref<string[]>([]);
const roleError = ref('');
const roleLoading = ref(false);
const initials = computed(() => user.value?.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]?.toLocaleUpperCase() ?? '').join('') ?? '');

async function load(): Promise<void> {
    try {
        user.value = await getUser(route.params.user as string);
    } catch (exception) {
        error.value = userApiErrorMessage(exception);
    }
}

onMounted(async () => {
    try { capabilities.value = await getCapabilities(); } catch { capabilities.value = null; }
    await load();
    if (user.value && capabilities.value?.manage_roles) {
        roleLoading.value = true;
        try {
            const assignment = await getUserRoles(user.value.id);
            roleNames.value = assignment.roles.map((role) => role.name);
        } catch {
            roleError.value = 'Role information could not be loaded.';
        } finally {
            roleLoading.value = false;
        }
    }
});

async function performAction(): Promise<void> {
    if (!user.value || !confirmAction.value) return;
    loading.value = true;
    try {
        if (confirmAction.value === 'trash') {
            await trashUser(user.value.id);
            toast.value = 'User moved to trash.';
        } else {
            await updateUserStatus(user.value.id, confirmAction.value === 'activate');
            toast.value = `User ${confirmAction.value}d.`;
        }
        confirmAction.value = null;
        await load();
    } catch (exception) {
        error.value = userApiErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function requestPasswordReset(): Promise<void> {
    if (!user.value) return;
    loading.value = true;
    try { await sendPasswordReset(user.value.id); toast.value = 'Password setup/reset notification requested.'; }
    catch (exception) { error.value = userApiErrorMessage(exception); }
    finally { loading.value = false; }
}

async function requestVerification(): Promise<void> {
    if (!user.value) return;
    loading.value = true;
    try { await resendVerification(user.value.id); toast.value = 'Verification notification requested.'; }
    catch (exception) { error.value = userApiErrorMessage(exception); }
    finally { loading.value = false; }
}
</script>

<template>
    <section class="mc-users-page mc-users-page--details">
        <nav class="mc-users-page__breadcrumbs" aria-label="Breadcrumb">
            <RouterLink to="/app">Workspace</RouterLink><span aria-hidden="true">›</span>
            <span>User Management</span><span aria-hidden="true">›</span>
            <RouterLink to="/app/users">Users</RouterLink><span aria-hidden="true">›</span>
            <span aria-current="page">User details</span>
        </nav>
        <header class="mc-users-page__header">
            <div><h1 class="mc-users-page__heading">User details</h1><p class="mc-users-page__description">Account information and permitted administrative actions.</p></div>
            <RouterLink class="mc-button mc-button--secondary mc-users-page__back" to="/app/users">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m7 7-7-7 7-7" /></svg>
                <span>Back to users</span>
            </RouterLink>
        </header>
        <p v-if="error" class="mc-users-page__error" role="alert">{{ error }}</p>
        <p v-else-if="!user" class="mc-users-page__loading" role="status" aria-live="polite">Loading user details…</p>
        <template v-else>
            <section class="mc-users-page__identity" aria-label="User identity">
                <span class="mc-users-page__identity-avatar" aria-hidden="true">{{ initials }}</span>
                <div class="mc-users-page__identity-copy"><h2>{{ user.name }}</h2><p>{{ user.email }}</p></div>
                <span :class="user.is_active ? 'mc-users-page__status--good' : 'mc-users-page__status--neutral'" class="mc-users-page__status">{{ user.is_active ? 'Active' : 'Inactive' }}</span>
            </section>
            <div class="mc-users-page__detail-grid">
                <section class="mc-users-page__surface">
                    <header class="mc-users-page__section-heading"><h2>Account information</h2><p>Identity and account status</p></header>
                    <dl class="mc-users-page__facts">
                        <div class="mc-users-page__fact"><dt>Name</dt><dd>{{ user.name }}</dd></div>
                        <div class="mc-users-page__fact"><dt>Email</dt><dd>{{ user.email }}</dd></div>
                        <div class="mc-users-page__fact"><dt>Email verification</dt><dd><span :class="user.email_verified_at ? 'mc-users-page__status--good' : 'mc-users-page__status--warning'" class="mc-users-page__status">{{ user.email_verified_at ? 'Verified' : 'Unverified' }}</span></dd></div>
                        <div class="mc-users-page__fact"><dt>Account status</dt><dd>{{ user.is_active ? 'Active' : 'Inactive' }}</dd></div>
                        <div class="mc-users-page__fact"><dt>Created</dt><dd>{{ user.created_at ? new Date(user.created_at).toLocaleString() : 'Not available' }}</dd></div>
                    </dl>
                </section>
                <section v-if="capabilities?.manage_roles" class="mc-users-page__surface">
                    <header class="mc-users-page__section-heading"><h2>Assigned roles</h2><p>Access roles for this account</p></header>
                    <p v-if="roleError" class="mc-users-page__error" role="status">{{ roleError }}</p>
                    <p v-else-if="roleLoading" class="mc-users-page__empty" role="status" aria-live="polite">Loading roles…</p>
                    <ul v-else-if="roleNames.length" class="mc-users-page__role-list"><li v-for="name in roleNames" :key="name">{{ name }}</li></ul>
                    <p v-else class="mc-users-page__empty">No roles assigned.</p>
                </section>
            </div>
            <div class="mc-users-page__detail-actions">
                <RouterLink v-if="capabilities?.update" class="mc-button mc-button--secondary" :to="`/app/users/${user.id}/edit`">Edit user</RouterLink>
                <RouterLink v-if="capabilities?.manage_roles" class="mc-button mc-button--secondary" :to="`/app/users/${user.id}/roles`">Manage roles</RouterLink>
                <CoreButton v-if="capabilities?.status" variant="secondary" :loading="loading" @click="confirmAction = user?.is_active ? 'deactivate' : 'activate'">{{ user.is_active ? 'Deactivate' : 'Activate' }}</CoreButton>
                <CoreButton v-if="capabilities?.delete" variant="danger" :loading="loading" @click="confirmAction = 'trash'">Move to trash</CoreButton>
                <CoreButton v-if="capabilities?.password_reset" variant="secondary" :loading="loading" @click="requestPasswordReset">Send password setup/reset link</CoreButton>
                <CoreButton v-if="capabilities?.verification && !user.email_verified_at" variant="secondary" :loading="loading" @click="requestVerification">Resend verification email</CoreButton>
            </div>
        </template>
        <CoreToast v-if="toast" :message="toast" @dismiss="toast = ''" />
        <CoreConfirmDialog
            :open="confirmAction !== null"
            title="Confirm account action"
            :message="confirmAction === 'trash' ? 'Move this account to trash? It can be restored later.' : `Are you sure you want to ${confirmAction} this account?`"
            :confirm-label="confirmAction === 'trash' ? 'Move to trash' : 'Confirm'"
            :destructive="confirmAction === 'trash' || confirmAction === 'deactivate'"
            @cancel="confirmAction = null"
            @confirm="performAction"
        />
    </section>
</template>
