<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { CoreButton, CoreField, CoreFormSection, CoreTextInput, CoreToast } from '@itassistance-bd/ui';
import { listRoles, syncUserRoles } from '@itassistance-bd/roles-permissions';
import type { RoleRecord } from '@itassistance-bd/roles-permissions';
import { createUser, getCapabilities, getUser, updateUser, userApiErrorMessage, userApiValidationErrors } from '../api';
import type { ManagedUser } from '../types';

const route = useRoute();
const router = useRouter();
const id = route.params.user as string | undefined;
const isEdit = Boolean(id);
const form = reactive({ name: '', email: '' });
const assignableRoles = ref<RoleRecord[]>([]);
const selectedRoleIds = ref<number[]>([]);
const createdUser = ref<ManagedUser | null>(null);
const errors = ref<Record<string, string[]>>({});
const pageError = ref('');
const roleLoadError = ref('');
const toast = ref('');
// Keep edit controls unavailable until the async user record has hydrated the form.
const loading = ref(Boolean(id));
const canAssignRoles = ref(false);
const rolesLoading = ref(false);

onMounted(async () => {
    if (!id) {
        try {
            const capabilities = await getCapabilities();
            canAssignRoles.value = capabilities.manage_roles;
            if (capabilities.manage_roles) {
                rolesLoading.value = true;
                try {
                    const page = await listRoles({ per_page: 100 });
                    // The protected Super Admin role can only be provisioned through its console workflow.
                    assignableRoles.value = page.roles.filter((role) => role.role_key !== 'core-super-admin');
                } finally {
                    rolesLoading.value = false;
                }
            }
        } catch {
            roleLoadError.value = 'Roles could not be loaded. You can create the user now and assign roles later from user details.';
        }
        return;
    }

    loading.value = true;
    try {
        const user = await getUser(id);
        form.name = user.name;
        form.email = user.email;
    } catch (error) {
        pageError.value = userApiErrorMessage(error);
    } finally {
        loading.value = false;
    }
});

async function submit(): Promise<void> {
    loading.value = true;
    errors.value = {};
    pageError.value = '';
    try {
        const user = isEdit ? await updateUser(id as string, form) : (createdUser.value ??= await createUser(form));
        if (!isEdit && selectedRoleIds.value.length > 0) {
            try {
                await syncUserRoles(user.id, selectedRoleIds.value);
            } catch {
                pageError.value = 'The user was created, but the selected roles could not be assigned. Retry to save the roles, or open the user details to manage them.';
                return;
            }
        }
        toast.value = isEdit ? 'User details updated.' : 'User created. A password setup link was requested.';
        await router.replace(`/app/users/${user.id}`);
    } catch (error) {
        errors.value = userApiValidationErrors(error);
        pageError.value = userApiErrorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <section class="mc-users-page mc-users-page--form">
        <nav class="mc-users-page__breadcrumbs" aria-label="Breadcrumb">
            <RouterLink to="/app">Workspace</RouterLink><span aria-hidden="true">›</span>
            <span>User Management</span><span aria-hidden="true">›</span>
            <RouterLink to="/app/users">Users</RouterLink><span aria-hidden="true">›</span>
            <span aria-current="page">{{ isEdit ? 'Edit user' : 'Create user' }}</span>
        </nav>
        <header class="mc-users-page__header mc-users-page__page-heading">
            <span class="mc-users-page__heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 1 0 8m2 2a5 5 0 0 1 3 4.6V20"/></svg></span>
            <div><h1 class="mc-users-page__heading">{{ isEdit ? 'Edit user' : 'Create user' }}</h1><p class="mc-users-page__description">{{ isEdit ? 'Update the user name and email address.' : 'Create an account and send a secure password setup link.' }}</p></div>
            <RouterLink class="mc-button mc-button--secondary mc-users-page__back" to="/app/users">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m7 7-7-7 7-7" /></svg>
                <span>Back to users</span>
            </RouterLink>
        </header>
        <div class="mc-users-page__surface">
        <header class="mc-users-page__form-panel-heading">
            <span class="mc-users-page__form-panel-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>
            <div><h2>{{ isEdit ? 'Edit User' : 'Create User' }}</h2><p>{{ isEdit ? 'Update this account’s details.' : 'Create a new account and assign access roles.' }}</p></div>
        </header>
        <form class="mc-users-page__form" :class="{ 'mc-users-page__form--single': isEdit || !canAssignRoles }" :aria-busy="loading" @submit.prevent="submit">
            <CoreFormSection class="mc-users-page__form-section--account" title="Account details" description="Enter the user's name and email address." :columns="1">
                <CoreField v-slot="{ id: controlId, describedBy, errorId }" label="Name" required :error="errors.name?.[0]">
                    <CoreTextInput :id="controlId" v-model="form.name" name="name" autocomplete="name" required :disabled="loading" :invalid="Boolean(errorId)" :aria-describedby="describedBy" />
                </CoreField>
                <CoreField v-slot="{ id: controlId, describedBy, errorId }" label="Email address" required :error="errors.email?.[0]">
                    <CoreTextInput :id="controlId" v-model="form.email" name="email" type="email" autocomplete="email" spellcheck="false" required :disabled="loading" :invalid="Boolean(errorId)" :aria-describedby="describedBy" />
                </CoreField>
            </CoreFormSection>
            <CoreFormSection v-if="!isEdit && canAssignRoles" class="mc-users-page__form-section--roles" title="Roles" description="Assign access roles while creating this account. You can also manage roles later from the user's details.">
                <fieldset v-if="assignableRoles.length" class="mc-users-page__role-options">
                    <legend class="sr-only">Available roles</legend>
                    <label v-for="role in assignableRoles" :key="role.id" class="flex min-h-12 items-center gap-3 rounded-lg border border-slate-200 px-3 py-2 hover:bg-slate-50">
                        <input v-model="selectedRoleIds" type="checkbox" :value="role.id" class="size-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                        <span class="font-medium text-slate-900">{{ role.name }}</span>
                    </label>
                </fieldset>
                <p v-if="rolesLoading" class="text-sm text-slate-600" role="status" aria-live="polite">Loading available roles…</p>
                <p v-else-if="!assignableRoles.length && !roleLoadError" class="text-sm text-slate-600">No assignable roles are available.</p>
                <p v-if="roleLoadError" class="text-sm text-amber-800" role="status">{{ roleLoadError }}</p>
            </CoreFormSection>
            <p v-if="pageError" class="mc-users-page__error mc-users-page__form-error" role="alert">{{ pageError }}</p>
            <div class="mc-users-page__form-actions"><CoreButton type="submit" variant="primary" :loading="loading">{{ isEdit ? 'Save changes' : createdUser ? 'Retry role assignment' : 'Create user' }}</CoreButton><RouterLink v-if="createdUser" class="mc-button mc-button--secondary" :to="`/app/users/${createdUser.id}`">Open user details</RouterLink><RouterLink class="mc-button mc-button--secondary" to="/app/users">Cancel</RouterLink></div>
        </form>
        </div>
        <CoreToast v-if="toast" :message="toast" @dismiss="toast = ''" />
    </section>
</template>
