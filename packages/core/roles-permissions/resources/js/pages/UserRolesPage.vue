<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, RouterLink } from 'vue-router';
import { CoreButton, CoreToast } from '@itassistance-bd/ui';
import { getUserRoles, listRoles, rolesPermissionsErrorMessage, syncUserRoles } from '../api';
import type { AssignedUserRoles, RoleRecord } from '../types';

const route = useRoute();
const user = ref<AssignedUserRoles['user'] | null>(null);
const assignedIds = ref<number[]>([]);
const roles = ref<RoleRecord[]>([]);
const loading = ref(false);
const error = ref('');
const toast = ref('');

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [assignment, page] = await Promise.all([getUserRoles(route.params.user as string), listRoles({ per_page: 100 })]);
        user.value = assignment.user;
        assignedIds.value = assignment.role_ids;
        roles.value = page.roles;
    } catch (exception) { error.value = rolesPermissionsErrorMessage(exception); }
    finally { loading.value = false; }
}

onMounted(load);

async function save(): Promise<void> {
    // The server validates grant scope and treats the protected Super Admin role separately.
    loading.value = true;
    error.value = '';
    try {
        assignedIds.value = await syncUserRoles(route.params.user as string, assignedIds.value);
        toast.value = 'Role assignments saved.';
    } catch (exception) { error.value = rolesPermissionsErrorMessage(exception); }
    finally { loading.value = false; }
}
</script>

<template>
    <main class="grid max-w-4xl gap-5">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold leading-tight tracking-tight text-slate-900">User roles</h1>
                <p v-if="user" class="mt-2 text-sm leading-relaxed text-slate-600">{{ user.name }} <span class="text-slate-400" aria-hidden="true">·</span> {{ user.email }}</p>
                <p v-else class="mt-2 text-sm leading-relaxed text-slate-600">Review and update this user’s assigned access roles.</p>
            </div>
            <RouterLink class="inline-flex min-h-10 items-center rounded-md px-3 text-sm font-medium text-blue-700 underline-offset-4 hover:bg-blue-50 hover:underline" :to="`/app/users/${route.params.user}`">Back to user</RouterLink>
        </header>
        <section v-if="error || (loading && !user)" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <p v-if="error" class="rounded-md bg-red-50 p-3 text-sm text-red-800" role="alert">{{ error }}</p>
            <p v-else class="text-sm text-slate-600" role="status" aria-live="polite">Loading role assignments…</p>
        </section>
        <section v-else-if="user" class="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Role assignments</h2>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">Choose the roles assigned to this user. Protected Super Admin rules are enforced by the server.</p>
            </div>
            <div class="grid gap-2">
                <label v-for="role in roles" :key="role.id" class="flex min-h-14 items-start gap-3 rounded-lg border border-slate-200 p-3 transition-colors hover:bg-slate-50">
                    <input v-model="assignedIds" type="checkbox" :value="role.id" class="mt-1 rounded border-slate-300">
                    <span><span class="font-medium text-slate-900">{{ role.name }}</span><span class="block text-xs text-slate-500">{{ role.role_key === 'core-super-admin' ? 'Provisioning is console-only. Removal requires Super Admin authority and last-admin checks.' : `${role.permissions_count} registered permissions` }}</span></span>
                </label>
                <p v-if="roles.length === 0" class="text-sm text-slate-600">No roles are available.</p>
            </div>
            <div><CoreButton :loading="loading" @click="save">Save assignments</CoreButton></div>
        </section>
        <CoreToast v-if="toast" :message="toast" @dismiss="toast = ''" />
    </main>
</template>
