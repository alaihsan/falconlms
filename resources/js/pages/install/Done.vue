<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleCheckBig } from '@lucide/vue';
import { Button } from '@/components/ui/button';

defineProps<{
    username: string;
    localUrl: string | null;
    domainUrls: string[];
}>();
</script>

<template>
    <Head title="Selesai" />

    <div class="grid justify-items-center gap-4 text-center" data-test="done">
        <CircleCheckBig class="size-12 text-green-600" />
        <h1 class="text-xl font-medium">Falcon sudah terpasang</h1>
        <p class="text-sm text-muted-foreground">
            Masuk dengan username <strong>{{ username }}</strong> dan password
            yang baru Anda buat.
        </p>
        <ul class="grid gap-1 text-sm">
            <li v-if="localUrl">
                Lokal: <code>{{ localUrl }}</code>
            </li>
            <li v-for="url in domainUrls" :key="url">
                Domain: <a :href="url" class="underline">{{ url }}</a>
            </li>
        </ul>
        <!-- A full page load: the session store changes once Falcon is installed. -->
        <Button as-child size="lg"><a href="/login">Masuk</a></Button>
    </div>
</template>
