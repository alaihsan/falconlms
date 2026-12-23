<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Archive, Folder, GraduationCap, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ItemIcon from '@/components/content/ItemIcon.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { search as searchRoute } from '@/routes';
import { show as courseShow } from '@/routes/courses';
import { show as itemShow } from '@/routes/items';
import { show as libraryShow } from '@/routes/library';
import type { CourseSummary, ItemSummary } from '@/types';

type SearchFolder = {
    id: number;
    name: string;
    spaceName: string;
};

type SearchItem = ItemSummary & {
    place: string;
    spaceKind: string;
};

const props = defineProps<{
    filters: { q: string; type: 'all' | 'course' | 'folder' | 'item' };
    results: {
        courses: CourseSummary[];
        folders: SearchFolder[];
        items: SearchItem[];
    };
}>();

const query = ref(props.filters.q);
const activeType = ref(props.filters.type);

watch(
    () => props.filters,
    (next) => {
        query.value = next.q;
        activeType.value = next.type;
    },
);

const totalCount = computed(
    () =>
        props.results.courses.length +
        props.results.folders.length +
        props.results.items.length,
);

const typeTabs: {
    value: 'all' | 'course' | 'folder' | 'item';
    label: string;
}[] = [
    { value: 'all', label: 'Semua' },
    { value: 'course', label: 'Kelas' },
    { value: 'folder', label: 'Folder' },
    { value: 'item', label: 'Materi & Tugas' },
];

function runSearch(type = activeType.value): void {
    activeType.value = type;
    const q = query.value.trim();
    router.get(
        searchRoute.url({
            query: {
                ...(q ? { q } : {}),
                ...(type !== 'all' ? { type } : {}),
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head :title="filters.q ? `Cari: ${filters.q}` : 'Pencarian'" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-6">
        <div class="grid gap-3">
            <h1 class="text-2xl font-semibold">Pencarian</h1>

            <form class="flex gap-2" @submit.prevent="runSearch()">
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="query"
                        type="search"
                        placeholder="Cari kelas, folder, materi, atau tugas..."
                        class="pl-9"
                        data-test="search-page-input"
                    />
                </div>
                <Button type="submit">Cari</Button>
            </form>

            <div class="flex flex-wrap gap-1.5">
                <Button
                    v-for="tab in typeTabs"
                    :key="tab.value"
                    type="button"
                    size="sm"
                    :variant="activeType === tab.value ? 'default' : 'outline'"
                    @click="runSearch(tab.value)"
                >
                    {{ tab.label }}
                </Button>
            </div>
        </div>

        <p
            v-if="!filters.q"
            class="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Ketik kata kunci untuk mencari di semua kelas, folder Pustaka, dan
            materi yang dapat Anda akses.
        </p>

        <p
            v-else-if="totalCount === 0"
            class="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Tidak ada hasil untuk "<span class="font-medium text-foreground">{{
                filters.q
            }}</span
            >".
        </p>

        <div v-else class="grid gap-6">
            <!-- Courses -->
            <section
                v-if="results.courses.length > 0"
                class="grid gap-2.5"
                data-test="search-courses"
            >
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Kelas ({{ results.courses.length }})
                </h2>
                <div class="grid gap-2 sm:grid-cols-2">
                    <Link
                        v-for="course in results.courses"
                        :key="course.id"
                        :href="courseShow(course.id)"
                        class="flex items-center gap-3 rounded-xl border p-3.5 hover:bg-accent"
                    >
                        <GraduationCap class="size-5 shrink-0 text-primary" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <p class="truncate font-medium">
                                    {{ course.name }}
                                </p>
                                <Badge
                                    v-if="course.isArchived"
                                    variant="secondary"
                                    class="shrink-0 text-[10px]"
                                >
                                    <Archive class="mr-1 size-3" />
                                    Arsip
                                </Badge>
                            </div>
                            <p
                                v-if="course.section || course.subject"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{
                                    [course.section, course.subject]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>
                        </div>
                    </Link>
                </div>
            </section>

            <!-- Folders -->
            <section
                v-if="results.folders.length > 0"
                class="grid gap-2.5"
                data-test="search-folders"
            >
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Folder ({{ results.folders.length }})
                </h2>
                <div class="grid gap-2 sm:grid-cols-2">
                    <Link
                        v-for="folder in results.folders"
                        :key="folder.id"
                        :href="libraryShow(folder.id)"
                        class="flex items-center gap-3 rounded-xl border p-3.5 hover:bg-accent"
                    >
                        <Folder class="size-5 shrink-0 text-amber-500" />
                        <div class="min-w-0">
                            <p class="truncate font-medium">
                                {{ folder.name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ folder.spaceName }}
                            </p>
                        </div>
                    </Link>
                </div>
            </section>

            <!-- Items -->
            <section
                v-if="results.items.length > 0"
                class="grid gap-2.5"
                data-test="search-items"
            >
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Materi &amp; Tugas ({{ results.items.length }})
                </h2>
                <div class="grid gap-2">
                    <Link
                        v-for="item in results.items"
                        :key="item.id"
                        :href="itemShow(item.id)"
                        class="flex items-center gap-3 rounded-xl border p-3.5 hover:bg-accent"
                    >
                        <ItemIcon
                            :type="item.type"
                            :preview="item.file?.preview"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="truncate font-medium">
                                    {{ item.title }}
                                </p>
                                <Badge
                                    v-if="item.isScheduled"
                                    variant="secondary"
                                    class="text-[10px]"
                                >
                                    Dijadwalkan
                                </Badge>
                                <Badge
                                    v-else-if="
                                        !item.isPublished &&
                                        item.spaceKind === 'course'
                                    "
                                    variant="outline"
                                    class="text-[10px]"
                                >
                                    Draf
                                </Badge>
                            </div>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ item.place }}
                                <template v-if="item.createdAt">
                                    · {{ formatDate(item.createdAt) }}
                                </template>
                            </p>
                        </div>
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>
