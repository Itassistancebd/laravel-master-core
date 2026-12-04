<script setup lang="ts">
import axios, { type AxiosError } from 'axios';
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { CoreButton, CoreField, CoreTextInput } from '@itassistance-bd/ui';
import { authApi, authenticatedUser, loadAuthenticatedUser } from '../state';

const props = defineProps<{ resetToken?: string; resetEmail?: string }>();
const route = useRoute();
const router = useRouter();
const email = ref(props.resetEmail ?? '');
const password = ref('');
const passwordVisible = ref(false);
const passwordConfirmation = ref('');
const remember = ref(false);
const loading = ref(false);
const message = ref('');
const error = ref('');
const errors = ref<Record<string, string[]>>({});
const sessions = ref<Array<{ id: string; ip_address: string | null; user_agent: string | null; current: boolean }>>([]);
const sessionsLoading = ref(false);
const sessionsLoaded = ref(false);
const sessionInventoryUnavailable = ref(false);
const sessionLoadError = ref('');
const notificationUnreadCount = ref<number | null>(null);
const notificationsApiBase = document.querySelector<HTMLElement>('#master-core-auth')?.dataset.notificationsApiBase;
const currentPage = computed(() => route.path);
const currentSession = computed(() => sessions.value.find((session) => session.current) ?? null);
const securityMetrics = computed(() => [
    {
        label: 'Sessions listed',
        value: !sessionsLoaded.value && sessionsLoading.value ? 'Checking' : sessionInventoryUnavailable.value ? 'Unavailable' : sessionLoadError.value && !sessionsLoaded.value ? 'Could not load' : String(sessions.value.length),
        detail: 'Returned by the host session inventory',
        icon: 'sessions',
        tone: 'blue',
    },
    {
        label: 'Current device',
        value: !sessionsLoaded.value && sessionsLoading.value ? 'Checking' : sessionInventoryUnavailable.value || (sessionLoadError.value && !sessionsLoaded.value) ? 'Unknown' : currentSession.value ? 'This device' : 'Not listed',
        detail: currentSession.value ? 'Matched to this signed-in session' : 'No current session match was returned',
        icon: 'device',
        tone: 'violet',
    },
    {
        label: 'Session inventory',
        value: !sessionsLoaded.value && sessionsLoading.value ? 'Checking' : sessionInventoryUnavailable.value ? 'Unavailable' : sessionLoadError.value && !sessionsLoaded.value ? 'Error' : 'Available',
        detail: sessionInventoryUnavailable.value ? 'Requires the database session driver' : 'Refresh to load the latest records',
        icon: 'shield',
        tone: 'green',
    },
    {
        label: 'Email verification',
        value: authenticatedUser.value?.email_verified_at ? 'Verified' : authenticatedUser.value ? 'Not verified' : 'Unknown',
        detail: 'Status from your signed-in account',
        icon: 'email',
        tone: 'amber',
    },
]);

function responseMessage(exception: unknown): string {
    return (exception as AxiosError<{ message?: string }>).response?.data?.message ?? 'We could not complete that request. Please try again.';
}

async function csrf(): Promise<void> {
    // Establish the host session and XSRF cookie before posting any state-changing auth request.
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

async function login(): Promise<void> {
    if (loading.value) return;
    loading.value = true;
    error.value = '';
    errors.value = {};
    try {
        await csrf();
        await axios.post('/login', { email: email.value, password: password.value, remember: remember.value });
        await loadAuthenticatedUser();
        const target = typeof route.query.redirect === 'string' ? route.query.redirect : '/app';
        await router.replace(target.startsWith('/') && !target.startsWith('//') ? target : '/app');
    } catch (exception) {
        errors.value = (exception as AxiosError<{ errors?: Record<string, string[]> }>).response?.data?.errors ?? {};
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function requestReset(): Promise<void> {
    loading.value = true;
    message.value = '';
    error.value = '';
    try {
        await csrf();
        const response = await axios.post('/forgot-password', { email: email.value });
        message.value = response.data.message ?? 'If that email is registered, a reset link has been sent.';
    } catch (exception) {
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function resetPassword(): Promise<void> {
    loading.value = true;
    error.value = '';
    errors.value = {};
    try {
        await csrf();
        const response = await axios.post('/reset-password', {
            email: email.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
            token: props.resetToken,
        });
        message.value = response.data.message ?? 'Password updated. You can now sign in.';
        await router.replace('/login');
    } catch (exception) {
        errors.value = (exception as AxiosError<{ errors?: Record<string, string[]> }>).response?.data?.errors ?? {};
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function resendVerification(): Promise<void> {
    loading.value = true;
    try {
        const response = await axios.post('/email/verification-notification');
        message.value = response.data.message ?? 'A verification link has been sent.';
        error.value = '';
    } catch (exception) {
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function confirmPassword(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        await csrf();
        const response = await axios.post('/user/confirm-password', { password: password.value });
        message.value = response.data.message ?? 'Password confirmed.';
        password.value = '';
        const destination = typeof route.query.redirect === 'string' ? route.query.redirect : '';
        if (destination.startsWith('/') && !destination.startsWith('//')) await router.replace(destination);
    } catch (exception) {
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function logout(): Promise<void> {
    loading.value = true;
    try {
        await axios.post('/logout');
        authenticatedUser.value = null;
        await router.replace('/login');
    } catch (exception) {
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function loadSessions(): Promise<void> {
    sessionsLoading.value = true;
    sessionLoadError.value = '';
    try {
        const response = await authApi.get('/sessions');
        sessions.value = response.data.data;
        sessionInventoryUnavailable.value = false;
        sessionsLoaded.value = true;
    } catch (exception) {
        sessionInventoryUnavailable.value = (exception as AxiosError).response?.status === 501;
        if (sessionInventoryUnavailable.value) {
            sessions.value = [];
            sessionsLoaded.value = true;
        } else {
            sessionLoadError.value = 'Sessions could not be loaded. Try again.';
        }
    } finally {
        sessionsLoading.value = false;
    }
}

async function revokeSession(id: string): Promise<void> {
    loading.value = true;
    try {
        await authApi.delete(`/sessions/${id}`);
        await loadSessions();
    } catch (exception) {
        error.value = responseMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function loadNotificationCount(): Promise<void> {
    if (!notificationsApiBase) return;
    try {
        const response = await axios.get(`${notificationsApiBase}/unread-count`, { withCredentials: true });
        const count = response.data?.data?.unread_count;
        notificationUnreadCount.value = Number.isInteger(count) && count >= 0 ? count : null;
    } catch {
        notificationUnreadCount.value = null;
    }
}

onMounted(() => {
    if (currentPage.value === '/app/account-security') {
        void loadSessions();
        void loadNotificationCount();
    }
});
</script>

<template>
    <main v-if="currentPage === '/login'" class="auth-login">
        <section class="auth-login__brand" aria-label="Master Core platform information">
            <div class="auth-login__brand-inner">
                <RouterLink to="/login" class="auth-login__identity" aria-label="Master Core Administration">
                    <span class="auth-login__logo" aria-hidden="true">
                        <svg viewBox="0 0 48 48" fill="none"><path d="M24 4 43 14.5 24 25 5 14.5 24 4Z" stroke="currentColor" stroke-width="2.8" stroke-linejoin="round"/><path d="m5 23 19 10.5L43 23M5 31.5 24 42l19-10.5" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <span class="auth-login__identity-copy"><strong>Master Core</strong><small>Administration</small></span>
                </RouterLink>

                <div class="auth-login__intro">
                    <h1>A Powerful Core for Your <span>Applications</span></h1>
                    <p>Manage modules, users, roles, permissions and system settings from a unified administration panel.</p>
                </div>

                <ul class="auth-login__features" aria-label="Platform features">
                    <li><span class="auth-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 20 6v5c0 5-3.4 8.2-8 10-4.6-1.8-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg></span><span><strong>Secure &amp; Reliable</strong><small>Enterprise-grade security.</small></span></li>
                    <li><span class="auth-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg></span><span><strong>Modular &amp; Extensible</strong><small>Enable only what you need.</small></span></li>
                    <li><span class="auth-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6"/><path d="M16 7h3v3"/></svg></span><span><strong>Monitor &amp; Maintain</strong><small>Health, logs and readiness.</small></span></li>
                    <li><span class="auth-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.2 2.1-2.1 2.1-2.3-1a7 7 0 0 1-1.5.6l-.8 2.1h-3l-.8-2.1a7 7 0 0 1-1.5-.6l-2.3 1-2.1-2.1 1.2-2.1a7 7 0 0 1-.3-1.7L3 12.5v-3l2.2-.8a7 7 0 0 1 .6-1.5l-1-2.3 2.1-2.1 2.1 1.2a7 7 0 0 1 1.7-.3l.8-2.2h3l.8 2.2a7 7 0 0 1 1.5.6l2.3-1 2.1 2.1-1.2 2.1a7 7 0 0 1 .3 1.7l2.2.8v3l-2.2.8a7 7 0 0 1-.6 1.5Z"/></svg></span><span><strong>Fully Configurable</strong><small>Adapt to your organization.</small></span></li>
                </ul>
            </div>
            <span class="auth-login__dots" aria-hidden="true"></span>
            <span class="auth-login__curve auth-login__curve--one" aria-hidden="true"></span>
            <span class="auth-login__curve auth-login__curve--two" aria-hidden="true"></span>
        </section>

        <section class="auth-login__form-panel" aria-labelledby="auth-login-title">
            <div class="auth-login__form-wrap">
                <div class="auth-login__form-logo" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none"><path d="M24 4 43 14.5 24 25 5 14.5 24 4Z" stroke="currentColor" stroke-width="2.8" stroke-linejoin="round"/><path d="m5 23 19 10.5L43 23M5 31.5 24 42l19-10.5" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </div>
                <h2 id="auth-login-title">Welcome Back</h2>
                <p class="auth-login__lead">Sign in to your Master Core administration account.</p>

                <form class="auth-login__form" @submit.prevent="login">
                    <CoreField v-slot="{ id, describedBy, errorId }" label="Email Address" required :error="errors.email?.[0]">
                        <span class="auth-login__input-wrap">
                            <svg class="auth-login__input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                            <CoreTextInput :id="id" v-model="email" class="auth-login__email" type="email" autocomplete="username" required :invalid="Boolean(errorId)" :aria-describedby="describedBy" />
                        </span>
                    </CoreField>
                    <CoreField v-slot="{ id, describedBy, errorId }" label="Password" required :error="errors.password?.[0]">
                        <span class="auth-login__input-wrap">
                            <svg class="auth-login__input-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v3"/></svg>
                            <input :id="id" v-model="password" class="mc-control auth-login__password" :type="passwordVisible ? 'text' : 'password'" autocomplete="current-password" required :aria-invalid="Boolean(errorId) || undefined" :aria-describedby="describedBy">
                            <button class="auth-login__password-toggle" type="button" :aria-label="passwordVisible ? 'Hide password' : 'Show password'" :aria-pressed="passwordVisible" @click="passwordVisible = !passwordVisible">
                                <svg v-if="!passwordVisible" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                                <svg v-else viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 3 18 18M10.6 6.2A10.8 10.8 0 0 1 12 6c6.1 0 9.5 6 9.5 6a16 16 0 0 1-3 3.5M6.2 6.3C3.8 7.8 2.5 12 2.5 12s3.4 6 9.5 6c1 0 1.9-.2 2.7-.5"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                            </button>
                        </span>
                    </CoreField>

                    <div class="auth-login__options">
                        <label class="auth-login__remember"><input v-model="remember" type="checkbox"> <span>Remember me</span></label>
                        <RouterLink class="auth-login__forgot" to="/forgot-password">Forgot your password?</RouterLink>
                    </div>
                    <p v-if="error && !errors.email?.[0] && !errors.password?.[0]" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                    <CoreButton class="auth-login__submit" type="submit" variant="primary" :loading="loading">Sign In</CoreButton>
                </form>

                <div class="auth-login__admin-label"><span></span><small>Master Core Administration</small><span></span></div>
                <aside class="auth-login__security" aria-label="Security information">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3 20 6v5c0 5-3.4 8.2-8 10-4.6-1.8-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                    <p>Your connection is protected with secure, encrypted authentication.</p>
                </aside>
            </div>
        </section>
    </main>

    <div v-else-if="currentPage === '/app/account-security'" class="mc-account-security">
        <nav class="mc-account-security__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app">Workspace</RouterLink>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Account Security</span>
        </nav>

        <header class="mc-account-security__heading">
            <span class="mc-account-security__heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"><path d="M12 3 19 6v5c0 4.7-2.9 8.3-7 10-4.1-1.7-7-5.3-7-10V6l7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <div>
                <h1>Account Security</h1>
                <p>Review your signed-in sessions and account verification status.</p>
            </div>
        </header>

        <section class="mc-account-security__metrics" aria-label="Account security summary" :aria-busy="sessionsLoading">
            <article v-for="metric in securityMetrics" :key="metric.label" class="mc-account-security__metric">
                <span class="mc-account-security__metric-icon" :class="`tone-${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'sessions'" viewBox="0 0 24 24" fill="none"><rect x="3.5" y="4" width="17" height="12" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M8 20h8m-4-4v4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <svg v-else-if="metric.icon === 'device'" viewBox="0 0 24 24" fill="none"><rect x="6" y="2.8" width="12" height="18.4" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M10 18h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <svg v-else-if="metric.icon === 'email'" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none"><path d="M12 3 19 6v5c0 4.7-2.9 8.3-7 10-4.1-1.7-7-5.3-7-10V6l7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <div class="mc-account-security__metric-copy">
                    <span>{{ metric.label }}</span>
                    <strong>{{ metric.value }}</strong>
                    <small>{{ metric.detail }}</small>
                </div>
            </article>
            <p v-if="!sessionsLoaded && sessionsLoading" class="mc-account-security__sr-only" role="status" aria-live="polite">Loading signed-in sessions.</p>
        </section>

        <section class="mc-account-security__panel" aria-labelledby="security-sessions-title">
            <header class="mc-account-security__panel-heading">
                <div>
                    <h2 id="security-sessions-title">Signed-in sessions</h2>
                    <p>Review active browser sessions. The current session cannot be revoked here.</p>
                </div>
                <div class="mc-account-security__actions">
                    <RouterLink class="mc-account-security__button mc-account-security__button--quiet" to="/app/notifications">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Zm-8 12h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Notification Center <span v-if="notificationUnreadCount !== null" class="mc-account-security__badge">{{ notificationUnreadCount }}</span>
                    </RouterLink>
                    <CoreButton variant="secondary" :loading="sessionsLoading" @click="loadSessions">Refresh sessions</CoreButton>
                </div>
            </header>

            <p v-if="sessionInventoryUnavailable" class="mc-account-security__state" role="status">Session inventory is available when the host uses Laravel's database session driver.</p>
            <p v-else-if="sessionLoadError && sessions.length === 0" class="mc-account-security__state mc-account-security__state--error" role="alert">{{ sessionLoadError }}</p>
            <p v-else-if="!sessionsLoaded && sessionsLoading" class="mc-account-security__state" role="status" aria-live="polite">Loading signed-in sessions…</p>
            <p v-else-if="sessions.length === 0" class="mc-account-security__state" role="status">No other session records are available.</p>

            <p v-if="sessionLoadError && sessions.length > 0" class="mc-account-security__state mc-account-security__state--error" role="alert">{{ sessionLoadError }} Previously loaded sessions remain listed.</p>
            <ul v-if="sessions.length > 0 && !sessionInventoryUnavailable" class="mc-account-security__session-list" aria-label="Signed-in sessions">
                <li v-for="session in sessions" :key="session.id" class="mc-account-security__session">
                    <div class="mc-account-security__session-device">
                        <strong>{{ session.current ? 'This device' : (session.user_agent ?? 'Other session') }}</strong>
                        <span>{{ session.ip_address ?? 'IP unavailable' }}</span>
                    </div>
                    <span v-if="session.current" class="mc-account-security__badge mc-account-security__badge--current">Current session</span>
                    <CoreButton v-else variant="danger" :loading="loading" @click="revokeSession(session.id)">Revoke session</CoreButton>
                </li>
            </ul>

            <section class="mc-account-security__verification" aria-labelledby="security-verification-title">
                <div>
                    <h3 id="security-verification-title">Email verification</h3>
                    <p>{{ authenticatedUser?.email_verified_at ? 'Your account email address is verified.' : 'Verify your account email address to confirm account ownership.' }}</p>
                </div>
                <RouterLink class="mc-account-security__button" to="/email/verify">Review verification</RouterLink>
            </section>

            <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
        </section>
    </div>

    <main v-else class="auth-layout">
        <section class="auth-card" aria-labelledby="auth-title">
            <p class="auth-eyebrow">Master Core</p>
            <h1 id="auth-title">{{ currentPage === '/login' ? 'Sign in' : currentPage === '/forgot-password' ? 'Reset your password' : currentPage.startsWith('/reset-password') ? 'Choose a new password' : currentPage === '/user/confirm-password' ? 'Confirm your password' : 'Verify your email' }}</h1>
            <p class="auth-description">{{ currentPage === '/login' ? 'Use your account email and password to continue.' : currentPage === '/forgot-password' ? 'We will email a password reset link if the address is registered.' : currentPage.startsWith('/reset-password') ? 'Use a strong password that you do not reuse elsewhere.' : currentPage === '/user/confirm-password' ? 'Confirm your password to continue with this protected action.' : 'Check your inbox and follow the verification link to confirm your address.' }}</p>

            <form v-if="currentPage === '/login'" class="auth-form" @submit.prevent="login">
                <CoreField v-slot="{ id, describedBy, errorId }" label="Email address" required :error="errors.email?.[0]">
                    <CoreTextInput :id="id" v-model="email" type="email" autocomplete="username" required :invalid="Boolean(errorId)" :aria-describedby="describedBy" />
                </CoreField>
                <CoreField v-slot="{ id, describedBy, errorId }" label="Password" required :error="errors.password?.[0]">
                    <CoreTextInput :id="id" v-model="password" type="password" autocomplete="current-password" required :invalid="Boolean(errorId)" :aria-describedby="describedBy" />
                </CoreField>
                <label class="auth-remember"><input v-model="remember" type="checkbox"> Remember me</label>
                <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                <CoreButton type="submit" variant="primary" :loading="loading">Sign in</CoreButton>
                <RouterLink class="auth-link" to="/forgot-password">Forgot your password?</RouterLink>
            </form>

            <form v-else-if="currentPage === '/forgot-password'" class="auth-form" @submit.prevent="requestReset">
                <CoreField v-slot="{ id }" label="Email address" required><CoreTextInput :id="id" v-model="email" type="email" autocomplete="email" required /></CoreField>
                <p v-if="message" class="auth-notice auth-notice--success" role="status">{{ message }}</p>
                <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                <CoreButton type="submit" variant="primary" :loading="loading">Send reset link</CoreButton>
                <RouterLink class="auth-link" to="/login">Back to sign in</RouterLink>
            </form>

            <form v-else-if="currentPage.startsWith('/reset-password')" class="auth-form" @submit.prevent="resetPassword">
                <CoreField v-slot="{ id, errorId }" label="Email address" required :error="errors.email?.[0]"><CoreTextInput :id="id" v-model="email" type="email" autocomplete="email" required :invalid="Boolean(errorId)" /></CoreField>
                <CoreField v-slot="{ id, errorId }" label="New password" required :error="errors.password?.[0]"><CoreTextInput :id="id" v-model="password" type="password" autocomplete="new-password" minlength="12" required :invalid="Boolean(errorId)" /></CoreField>
                <CoreField v-slot="{ id }" label="Confirm password" required><CoreTextInput :id="id" v-model="passwordConfirmation" type="password" autocomplete="new-password" required /></CoreField>
                <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                <CoreButton type="submit" variant="primary" :loading="loading">Update password</CoreButton>
            </form>

            <form v-else-if="currentPage === '/user/confirm-password'" class="auth-form" @submit.prevent="confirmPassword">
                <CoreField v-slot="{ id }" label="Current password" required>
                    <CoreTextInput :id="id" v-model="password" type="password" autocomplete="current-password" required />
                </CoreField>
                <p v-if="message" class="auth-notice auth-notice--success" role="status">{{ message }}</p>
                <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                <CoreButton type="submit" variant="primary" :loading="loading">Confirm password</CoreButton>
            </form>

            <div v-else class="auth-form">
                <p v-if="authenticatedUser?.email_verified_at" class="auth-notice auth-notice--success" role="status">Your email address is verified.</p>
                <p v-else class="auth-notice" role="status">Your email address is not verified yet.</p>
                <p v-if="message" class="auth-notice auth-notice--success" role="status">{{ message }}</p>
                <p v-if="error" class="auth-notice auth-notice--error" role="alert">{{ error }}</p>
                <CoreButton v-if="!authenticatedUser?.email_verified_at" variant="primary" :loading="loading" @click="resendVerification">Resend verification link</CoreButton>
                <CoreButton variant="secondary" :loading="loading" @click="logout">Sign out</CoreButton>
            </div>
            <footer class="auth-card__footer">Secure sign-in provided by Laravel.</footer>
        </section>
    </main>
</template>

<style scoped>
.mc-account-security {
    color: var(--mc-ink, #17233b);
    display: grid;
    gap: var(--mc-page-gap, 20px);
    min-width: 0;
}

.mc-account-security__breadcrumb {
    align-items: center;
    color: var(--mc-muted, #526175);
    display: flex;
    flex-wrap: wrap;
    font-size: var(--mc-type-caption, 13px);
    gap: 9px;
}

.mc-account-security__breadcrumb a {
    color: inherit;
    text-decoration: none;
}

.mc-account-security__breadcrumb a:hover {
    color: var(--mc-accent-dark, #1d4ed8);
    text-decoration: underline;
    text-underline-offset: 3px;
}

.mc-account-security__breadcrumb [aria-current="page"] {
    color: var(--mc-ink, #17233b);
    font-weight: 650;
}

.mc-account-security__heading {
    align-items: center;
    display: flex;
    gap: 15px;
    min-width: 0;
}

.mc-account-security__heading-icon {
    align-items: center;
    background: var(--mc-accent-soft, #eff6ff);
    border-radius: 16px;
    color: var(--mc-accent, #2563eb);
    display: inline-flex;
    flex: 0 0 54px;
    height: 54px;
    justify-content: center;
}

.mc-account-security__heading-icon svg {
    height: 29px;
    width: 29px;
}

.mc-account-security__heading h1 {
    color: var(--mc-ink, #17233b);
    font-size: var(--mc-type-page-title, clamp(28px, 1.6vw, 32px));
    font-weight: 740;
    letter-spacing: -.03em;
    line-height: 1.15;
    margin: 0;
    text-wrap: balance;
}

.mc-account-security__heading p {
    color: var(--mc-muted, #526175);
    font-size: var(--mc-type-body, 16px);
    line-height: 1.5;
    margin: 6px 0 0;
}

.mc-account-security__metrics {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    min-width: 0;
}

.mc-account-security__metric {
    align-items: center;
    background: var(--mc-surface, #fff);
    border: 1px solid var(--mc-line, #dce3ec);
    border-radius: var(--mc-radius-card, 12px);
    box-shadow: var(--mc-shadow-card, 0 1px 3px rgb(15 23 42 / 5%), 0 6px 18px rgb(15 23 42 / 4%));
    display: flex;
    gap: 13px;
    min-height: 112px;
    min-width: 0;
    padding: 17px;
}

.mc-account-security__metric-icon {
    align-items: center;
    border-radius: 13px;
    display: inline-flex;
    flex: 0 0 48px;
    height: 48px;
    justify-content: center;
}

.mc-account-security__metric-icon svg {
    height: 23px;
    width: 23px;
}

.mc-account-security__metric-icon.tone-blue { background: var(--mc-accent-soft, #eff6ff); color: var(--mc-accent, #2563eb); }
.mc-account-security__metric-icon.tone-violet { background: #f1efff; color: #5b45c6; }
.mc-account-security__metric-icon.tone-green { background: var(--mc-good-soft, #f0fdf4); color: var(--mc-good, #15803d); }
.mc-account-security__metric-icon.tone-amber { background: var(--mc-warn-soft, #fffbeb); color: var(--mc-warn, #92400e); }

.mc-account-security__metric-copy {
    display: grid;
    gap: 3px;
    min-width: 0;
}

.mc-account-security__metric-copy > span {
    color: var(--mc-muted, #526175);
    font-size: var(--mc-type-ui, 14px);
    line-height: 1.3;
}

.mc-account-security__metric-copy strong {
    color: var(--mc-ink, #17233b);
    font-size: clamp(20px, 1.7vw, 27px);
    font-variant-numeric: tabular-nums;
    font-weight: 720;
    line-height: 1.18;
    overflow-wrap: anywhere;
}

.mc-account-security__metric-copy small {
    color: var(--mc-muted, #526175);
    font-size: var(--mc-type-caption, 13px);
    line-height: 1.35;
    margin-top: 2px;
}

.mc-account-security__panel {
    background: var(--mc-surface, #fff);
    border: 1px solid var(--mc-line, #dce3ec);
    border-radius: var(--mc-radius-card, 12px);
    box-shadow: var(--mc-shadow-card, 0 1px 3px rgb(15 23 42 / 5%), 0 6px 18px rgb(15 23 42 / 4%));
    min-width: 0;
    padding: 22px;
}

.mc-account-security__panel-heading {
    align-items: flex-start;
    border-bottom: 1px solid var(--mc-line, #dce3ec);
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    justify-content: space-between;
    padding-bottom: 18px;
}

.mc-account-security__panel-heading h2,
.mc-account-security__verification h3 {
    color: var(--mc-ink, #17233b);
    font-size: var(--mc-type-card-title, 18px);
    font-weight: 680;
    line-height: 1.3;
    margin: 0;
}

.mc-account-security__panel-heading p,
.mc-account-security__verification p {
    color: var(--mc-muted, #526175);
    font-size: var(--mc-type-ui, 14px);
    line-height: 1.5;
    margin: 5px 0 0;
}

.mc-account-security__actions {
    align-items: center;
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

.mc-account-security__button {
    align-items: center;
    background: var(--mc-surface, #fff);
    border: 1px solid var(--mc-control-border, #dce3ec);
    border-radius: var(--mc-radius-control, 9px);
    color: var(--mc-ink, #17233b);
    display: inline-flex;
    font-size: var(--mc-type-ui, 14px);
    font-weight: 620;
    gap: 8px;
    justify-content: center;
    min-height: var(--mc-control-height, 44px);
    padding: 8px 13px;
    text-decoration: none;
}

.mc-account-security__button:hover { background: var(--mc-canvas, #f4f6fa); border-color: var(--mc-line, #dce3ec); }
.mc-account-security__button svg { height: 17px; width: 17px; }
.mc-account-security__button--quiet { color: var(--mc-accent-dark, #1d4ed8); }

.mc-account-security__badge {
    background: var(--mc-accent-soft, #eff6ff);
    border-radius: 999px;
    color: var(--mc-accent-dark, #1d4ed8);
    display: inline-flex;
    font-size: var(--mc-type-caption, 13px);
    font-weight: 650;
    line-height: 1.3;
    padding: 5px 9px;
}

.mc-account-security__badge--current { background: var(--mc-good-soft, #f0fdf4); color: var(--mc-good, #15803d); }

.mc-account-security__state {
    background: var(--mc-canvas, #f4f6fa);
    border: 1px solid var(--mc-line, #dce3ec);
    border-radius: var(--mc-radius-control, 9px);
    color: var(--mc-muted, #526175);
    font-size: var(--mc-type-body, 16px);
    line-height: 1.5;
    margin: 17px 0 0;
    padding: 14px 16px;
}

.mc-account-security__state--error { background: var(--mc-bad-soft, #fef2f2); border-color: #f2c7c4; color: var(--mc-bad, #b42318); }

.mc-account-security__session-list {
    display: grid;
    gap: 10px;
    list-style: none;
    margin: 17px 0 0;
    padding: 0;
}

.mc-account-security__session {
    align-items: center;
    border: 1px solid var(--mc-line, #dce3ec);
    border-radius: 10px;
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    justify-content: space-between;
    min-width: 0;
    padding: 14px 15px;
}

.mc-account-security__session-device { display: grid; gap: 4px; min-width: 0; }
.mc-account-security__session-device strong { color: var(--mc-ink, #17233b); font-size: var(--mc-type-ui, 14px); overflow-wrap: anywhere; }
.mc-account-security__session-device span { color: var(--mc-muted, #526175); font-size: var(--mc-type-caption, 13px); overflow-wrap: anywhere; }

.mc-account-security__verification {
    align-items: center;
    border-top: 1px solid var(--mc-line, #dce3ec);
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    justify-content: space-between;
    margin-top: 20px;
    padding-top: 19px;
}

.mc-account-security__sr-only {
    clip: rect(0, 0, 0, 0);
    clip-path: inset(50%);
    height: 1px;
    overflow: hidden;
    position: absolute;
    white-space: nowrap;
    width: 1px;
}

@media (max-width: 1120px) {
    .mc-account-security__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 560px) {
    .mc-account-security { gap: 16px; }
    .mc-account-security__heading { align-items: flex-start; gap: 12px; }
    .mc-account-security__heading-icon { flex-basis: 46px; height: 46px; }
    .mc-account-security__heading-icon svg { height: 25px; width: 25px; }
    .mc-account-security__heading p { font-size: 15px; }
    .mc-account-security__metrics { gap: 9px; }
    .mc-account-security__metric { align-items: flex-start; flex-direction: column; gap: 9px; min-height: 0; padding: 13px; }
    .mc-account-security__metric-icon { flex-basis: 38px; height: 38px; }
    .mc-account-security__metric-icon svg { height: 20px; width: 20px; }
    .mc-account-security__metric-copy strong { font-size: 21px; }
    .mc-account-security__metric-copy small { overflow-wrap: anywhere; }
    .mc-account-security__panel { padding: 16px; }
    .mc-account-security__actions { align-items: stretch; width: 100%; }
    .mc-account-security__actions > * { flex: 1 1 auto; }
    .mc-account-security__verification { align-items: flex-start; flex-direction: column; }
}

@media (max-width: 360px) {
    .mc-account-security__metrics { grid-template-columns: 1fr; }
    .mc-account-security__metric { align-items: center; flex-direction: row; }
    .mc-account-security__actions { flex-direction: column; }
}
</style>
