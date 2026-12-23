<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, Search } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { search as searchRoute } from '@/routes';
import { index as notifications } from '@/routes/notifications';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const unread = computed(() => page.props.nav?.unreadNotifications ?? 0);
const query = ref('');
const searchInput = ref<HTMLInputElement | null>(null);

function submitSearch(): void {
    const q = query.value.trim();
    router.get(searchRoute.url({ query: q ? { q } : {} }));
}

function handleShortcut(event: KeyboardEvent): void {
    if (
        event.key === '/' &&
        !event.metaKey &&
        !event.ctrlKey &&
        !event.altKey
    ) {
        const tag = (event.target as HTMLElement | null)?.tagName;
        const editable = (event.target as HTMLElement | null)
            ?.isContentEditable;

        if (
            tag === 'INPUT' ||
            tag === 'TEXTAREA' ||
            tag === 'SELECT' ||
            editable
        ) {
            return;
        }

        event.preventDefault();
        searchInput.value?.focus();
    }
}

onMounted(() => window.addEventListener('keydown', handleShortcut));
onBeforeUnmount(() => window.removeEventListener('keydown', handleShortcut));
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-4 border-b border-sidebar-border/70 px-6 md:px-4"
    >
        <div class="flex min-w-0 flex-1 items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>

        <form
            class="relative hidden w-64 sm:block lg:w-72"
            @submit.prevent="submitSearch"
        >
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                ref="searchInput"
                v-model="query"
                type="search"
                placeholder="Cari kelas, materi, tugas... (/)"
                aria-label="Pencarian global"
                data-test="global-search-input"
                class="h-9 w-full rounded-full border border-input bg-muted/40 pr-3 pl-8 text-sm transition outline-none focus:bg-background focus:ring-2 focus:ring-primary/30"
            />
        </form>

        <Link
            :href="searchRoute()"
            class="flex size-9 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent hover:text-accent-foreground sm:hidden"
            aria-label="Cari"
        >
            <Search class="size-5" />
        </Link>

        <Link
            :href="notifications()"
            class="relative flex size-9 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent hover:text-accent-foreground"
            :aria-label="`Notifikasi (${unread} belum dibaca)`"
            data-test="notifications-bell"
        >
            <Bell class="size-5" />
            <span
                v-if="unread > 0"
                class="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] leading-4 font-medium text-white"
                >{{ unread > 99 ? '99+' : unread }}</span
            >
        </Link>
    </header>
</template>
