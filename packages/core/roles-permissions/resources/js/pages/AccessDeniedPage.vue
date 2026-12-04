<template>
    <main class="mx-auto grid max-w-2xl justify-items-start gap-3 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold leading-tight tracking-tight text-slate-900">Access unavailable</h1>
        <p class="max-w-prose text-sm leading-relaxed text-slate-600">Your account does not have permission to open this page. Contact an administrator if you believe you should have access.</p>
        <RouterLink class="mt-2 inline-flex min-h-10 items-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700" to="/app">Return to dashboard</RouterLink>
    </main>
</template>

<script setup lang="ts">
import { RouterLink } from 'vue-router';
</script>
