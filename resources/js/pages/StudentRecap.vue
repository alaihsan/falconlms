<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    BookCheck,
    CheckCircle2,
    ClipboardList,
    Clock,
    FileDown,
    Megaphone,
    Puzzle,
    Search,
    Sparkles,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import StudentRecapController from '@/actions/App/Http/Controllers/StudentRecapController';
import { formatDateTime } from '@/lib/format';

type RecapRow = {
    key: string;
    id: number;
    kind: 'assignment' | 'exam' | 'announcement';
    kindLabel: string;
    title: string;
    courseId: number;
    courseName: string;
    dateAt: string | null;
    isDueDate: boolean;
    done: boolean;
    overdue: boolean;
    statusLabel: string;
    score: number | null;
    maxPoints: number | null;
    url: string;
};

const props = defineProps<{
    summary: {
        total: number;
        done: number;
        pending: number;
        overdue: number;
    };
    courses: Array<{ id: number; name: string }>;
    rows: RecapRow[];
}>();

const statusFilter = ref<'all' | 'pending' | 'overdue' | 'done'>('all');
const kindFilter = ref<'all' | 'assignment' | 'exam' | 'announcement'>('all');
const courseFilter = ref<number | 'all'>('all');
const search = ref('');
const busyPostId = ref<number | null>(null);

const completionPercent = computed(() => {
    if (props.summary.total === 0) {
        return 100;
    }

    return Math.round((props.summary.done / props.summary.total) * 100);
});

const filteredRows = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.rows.filter((row) => {
        if (statusFilter.value === 'pending' && row.done) {
            return false;
        }

        if (statusFilter.value === 'overdue' && !row.overdue) {
            return false;
        }

        if (statusFilter.value === 'done' && !row.done) {
            return false;
        }

        if (kindFilter.value !== 'all' && row.kind !== kindFilter.value) {
            return false;
        }

        if (
            courseFilter.value !== 'all' &&
            row.courseId !== courseFilter.value
        ) {
            return false;
        }

        if (
            q !== '' &&
            !row.title.toLowerCase().includes(q) &&
            !row.courseName.toLowerCase().includes(q)
        ) {
            return false;
        }

        return true;
    });
});

function togglePostRead(postId: number): void {
    busyPostId.value = postId;
    router.post(
        StudentRecapController.togglePostRead.url(postId),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busyPostId.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Rekap Aktivitas Saya" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-6 p-6"
        data-test="student-recap-page"
    >
        <!-- Duolingo-style Hero Header -->
        <header
            class="grid gap-4 rounded-3xl border-2 border-b-4 border-sky-300 bg-gradient-to-r from-sky-50 via-white to-emerald-50 p-5 dark:border-sky-900 dark:from-sky-950/40 dark:via-background dark:to-emerald-950/40"
        >
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 text-white"
                    >
                        <ClipboardList class="size-6" />
                    </span>
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight">
                            Rekap Tugas, Ulangan &amp; Pengumuman
                        </h1>
                        <p class="text-xs text-muted-foreground">
                            Pantau semua tugas, ulangan/H5P, dan pengumuman dari
                            seluruh kelasmu dalam satu tabel — tahu persis mana
                            yang sudah dan belum dikerjakan!
                        </p>
                    </div>
                </div>

                <a
                    v-if="courses.length > 0"
                    :href="
                        StudentRecapController.pdf.url({
                            query: { status: statusFilter },
                        })
                    "
                    class="ml-auto inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-4 py-1.5 text-sm font-extrabold text-white hover:bg-sky-400"
                    data-test="recap-pdf"
                >
                    <FileDown class="size-4" />
                    Unduh PDF
                </a>
                <span
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-500 bg-emerald-500 px-4 py-1.5 text-sm font-extrabold text-white"
                >
                    <Sparkles class="size-4" />
                    {{ completionPercent }}% Selesai
                </span>
            </div>

            <!-- Overall Mastery Progress Bar -->
            <div
                class="h-3.5 w-full overflow-hidden rounded-full bg-muted p-0.5"
            >
                <div
                    class="relative h-full rounded-full bg-emerald-500 transition-all duration-500"
                    :style="{ width: `${Math.max(4, completionPercent)}%` }"
                >
                    <div class="mx-2 mt-0.5 h-1 rounded-full bg-white/40" />
                </div>
            </div>
        </header>

        <!-- 4 Chunky KPI Filter Cards -->
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <button
                type="button"
                class="flex cursor-pointer items-center justify-between rounded-2xl border-2 border-b-4 p-4 text-left transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    statusFilter === 'all'
                        ? 'border-sky-500 bg-sky-50 dark:border-sky-600 dark:bg-sky-950/40'
                        : 'border-border bg-background hover:bg-muted/30'
                "
                @click="statusFilter = 'all'"
            >
                <div>
                    <p
                        class="text-xs font-extrabold text-muted-foreground uppercase"
                    >
                        Total Aktivitas
                    </p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ summary.total }}
                    </p>
                </div>
                <span
                    class="flex size-10 items-center justify-center rounded-xl bg-sky-500 text-white"
                >
                    <ClipboardList class="size-5" />
                </span>
            </button>

            <button
                type="button"
                class="flex cursor-pointer items-center justify-between rounded-2xl border-2 border-b-4 p-4 text-left transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    statusFilter === 'pending'
                        ? 'border-amber-500 bg-amber-50 dark:border-amber-600 dark:bg-amber-950/40'
                        : 'border-border bg-background hover:bg-muted/30'
                "
                data-test="filter-pending"
                @click="statusFilter = 'pending'"
            >
                <div>
                    <p class="text-xs font-extrabold text-amber-700 uppercase">
                        Belum Selesai
                    </p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ summary.pending }}
                    </p>
                </div>
                <span
                    class="flex size-10 items-center justify-center rounded-xl bg-amber-400 text-amber-950"
                >
                    <Clock class="size-5" />
                </span>
            </button>

            <button
                type="button"
                class="flex cursor-pointer items-center justify-between rounded-2xl border-2 border-b-4 p-4 text-left transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    statusFilter === 'overdue'
                        ? 'border-rose-500 bg-rose-50 dark:border-rose-600 dark:bg-rose-950/40'
                        : 'border-border bg-background hover:bg-muted/30'
                "
                data-test="filter-overdue"
                @click="statusFilter = 'overdue'"
            >
                <div>
                    <p class="text-xs font-extrabold text-rose-700 uppercase">
                        Terlambat
                    </p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ summary.overdue }}
                    </p>
                </div>
                <span
                    class="flex size-10 items-center justify-center rounded-xl bg-rose-500 text-white"
                >
                    <AlertTriangle class="size-5" />
                </span>
            </button>

            <button
                type="button"
                class="flex cursor-pointer items-center justify-between rounded-2xl border-2 border-b-4 p-4 text-left transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    statusFilter === 'done'
                        ? 'border-emerald-500 bg-emerald-50 dark:border-emerald-600 dark:bg-emerald-950/40'
                        : 'border-border bg-background hover:bg-muted/30'
                "
                data-test="filter-done"
                @click="statusFilter = 'done'"
            >
                <div>
                    <p
                        class="text-xs font-extrabold text-emerald-700 uppercase"
                    >
                        Sudah Selesai
                    </p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ summary.done }}
                    </p>
                </div>
                <span
                    class="flex size-10 items-center justify-center rounded-xl bg-emerald-500 text-white"
                >
                    <CheckCircle2 class="size-5" />
                </span>
            </button>
        </section>

        <!-- Filter Bar (Type pills + Course select + Search) -->
        <section class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    v-for="tab in [
                        { key: 'all', label: 'Semua Jenis' },
                        { key: 'assignment', label: 'Tugas' },
                        { key: 'exam', label: 'Ulangan / H5P' },
                        { key: 'announcement', label: 'Pengumuman' },
                    ] as const"
                    :key="tab.key"
                    type="button"
                    class="cursor-pointer rounded-xl border-2 border-b-4 px-3 py-1.5 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                    :class="
                        kindFilter === tab.key
                            ? 'border-sky-600 bg-sky-500 text-white'
                            : 'border-border bg-background text-muted-foreground hover:bg-muted/40'
                    "
                    @click="kindFilter = tab.key"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-model="courseFilter"
                    class="h-9 rounded-xl border-2 border-border bg-background px-3 text-xs font-bold"
                >
                    <option value="all">Semua Kelas</option>
                    <option v-for="c in courses" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>

                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari judul..."
                        class="h-9 w-52 rounded-xl border-2 border-border bg-background pr-3 pl-8 text-xs font-medium focus:border-sky-500 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- Unified Table -->
        <section
            class="overflow-hidden rounded-3xl border-2 border-b-4 border-border bg-background"
        >
            <div
                v-if="filteredRows.length === 0"
                class="p-10 text-center text-sm text-muted-foreground"
            >
                Tidak ada aktivitas yang cocok dengan filter saat ini.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr
                            class="border-b-2 border-border bg-muted/30 text-[11px] font-extrabold tracking-wide text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-3">Jenis</th>
                            <th class="px-4 py-3">Judul &amp; Kelas</th>
                            <th class="px-4 py-3">Tenggat / Tanggal</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Nilai / Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in filteredRows"
                            :key="row.key"
                            class="border-b transition-colors last:border-0 hover:bg-muted/20"
                            :data-test="`recap-row-${row.key}`"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="row.kind === 'assignment'"
                                    class="inline-flex items-center gap-1 rounded-xl bg-sky-100 px-2.5 py-1 font-extrabold text-sky-800 dark:bg-sky-950 dark:text-sky-200"
                                >
                                    <BookCheck class="size-3.5" />
                                    Tugas
                                </span>
                                <span
                                    v-else-if="row.kind === 'exam'"
                                    class="inline-flex items-center gap-1 rounded-xl bg-violet-100 px-2.5 py-1 font-extrabold text-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                >
                                    <Puzzle class="size-3.5" />
                                    Ulangan / H5P
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-xl bg-amber-100 px-2.5 py-1 font-extrabold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                >
                                    <Megaphone class="size-3.5" />
                                    Pengumuman
                                </span>
                            </td>

                            <td class="max-w-md px-4 py-3">
                                <Link
                                    :href="row.url"
                                    class="block truncate text-sm font-extrabold text-foreground hover:text-sky-600 hover:underline"
                                >
                                    {{ row.title }}
                                </Link>
                                <span class="text-[11px] text-muted-foreground">
                                    {{ row.courseName }}
                                </span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="row.dateAt"
                                    :class="
                                        row.overdue
                                            ? 'font-extrabold text-rose-600'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ row.isDueDate ? 'Tenggat: ' : ''
                                    }}{{ formatDateTime(row.dateAt) }}
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >Tanpa tenggat</span
                                >
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="row.done"
                                    class="inline-flex items-center gap-1 rounded-xl bg-emerald-100 px-2.5 py-1 font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                >
                                    <CheckCircle2 class="size-3.5" />
                                    {{ row.statusLabel }}
                                </span>
                                <span
                                    v-else-if="row.overdue"
                                    class="inline-flex items-center gap-1 rounded-xl bg-rose-100 px-2.5 py-1 font-extrabold text-rose-800 dark:bg-rose-950 dark:text-rose-300"
                                >
                                    <AlertTriangle class="size-3.5" />
                                    {{ row.statusLabel }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-xl bg-amber-100 px-2.5 py-1 font-extrabold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                >
                                    <Clock class="size-3.5" />
                                    {{ row.statusLabel }}
                                </span>
                            </td>

                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div
                                    class="inline-flex items-center justify-end gap-2"
                                >
                                    <span
                                        v-if="row.score !== null"
                                        class="rounded-xl bg-emerald-500 px-2.5 py-1 font-extrabold text-white"
                                    >
                                        {{ row.score
                                        }}<template v-if="row.maxPoints"
                                            >/{{ row.maxPoints }}</template
                                        >
                                    </span>

                                    <button
                                        v-if="row.kind === 'announcement'"
                                        type="button"
                                        :disabled="busyPostId === row.id"
                                        class="cursor-pointer rounded-xl border-2 border-b-4 px-3 py-1 font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                                        :class="
                                            row.done
                                                ? 'border-border bg-background text-muted-foreground hover:bg-muted/40'
                                                : 'border-emerald-600 bg-emerald-500 text-white hover:bg-emerald-400'
                                        "
                                        :data-test="`toggle-post-read-${row.id}`"
                                        @click="togglePostRead(row.id)"
                                    >
                                        {{
                                            row.done
                                                ? 'Tandai Belum'
                                                : 'Tandai Dibaca'
                                        }}
                                    </button>

                                    <Link
                                        v-else
                                        :href="row.url"
                                        class="inline-flex items-center gap-1 rounded-xl border-2 border-b-4 px-3 py-1 font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                                        :class="
                                            row.done
                                                ? 'border-border bg-background text-foreground hover:bg-muted/40'
                                                : 'border-sky-600 bg-sky-500 text-white hover:bg-sky-400'
                                        "
                                    >
                                        {{ row.done ? 'Lihat' : 'Kerjakan' }}
                                        <ArrowRight class="size-3" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
