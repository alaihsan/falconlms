<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Award,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Clock,
    Download,
    Flame,
    Search,
    Sparkles,
    Trophy,
    Users,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import H5pReportController from '@/actions/App/Http/Controllers/Addons/H5pReportController';
import ItemController from '@/actions/App/Http/Controllers/Content/ItemController';
import { formatDateTime } from '@/lib/format';

type AnswerRow = {
    id: number;
    question: string | null;
    response: string | null;
    correctPattern: string | null;
    rawScore: number | null;
    maxScore: number | null;
    isCorrect: boolean | null;
};

type AttemptRow = {
    id: number;
    number: number;
    rawScore: number;
    maxScore: number;
    scaledScore: number;
    durationSeconds: number | null;
    completedAt: string | null;
    answers: AnswerRow[];
};

type StudentReportRow = {
    id: number;
    name: string;
    username: string;
    attemptCount: number;
    firstScore: number | null;
    lastScore: number | null;
    bestScore: number | null;
    avgDuration: number | null;
    attempts: AttemptRow[];
};

const props = defineProps<{
    item: {
        id: number;
        title: string;
        maxPoints: number | null;
        mainLibrary: string | null;
        scoringMode: string;
    };
    summary: {
        totalStudents: number;
        participated: number;
        totalAttempts: number;
        averageBest: number | null;
        highestScore: number | null;
    };
    students: StudentReportRow[];
}>();

const search = ref('');
const expandedStudentIds = ref<Set<number>>(new Set());

const maxPoints = computed(() => props.item.maxPoints ?? 100);

const scoringModeLabel = computed(() => {
    switch (props.item.scoringMode) {
        case 'first':
            return 'Nilai Pertama';
        case 'last':
            return 'Nilai Terakhir';
        case 'none':
            return 'Mode Latihan';
        default:
            return 'Skor Terbaik';
    }
});

const participationPercent = computed(() => {
    if (props.summary.totalStudents === 0) {
        return 0;
    }

    return Math.round(
        (props.summary.participated / props.summary.totalStudents) * 100,
    );
});

const filteredStudents = computed(() => {
    const q = search.value.trim().toLowerCase();

    if (q === '') {
        return props.students;
    }

    return props.students.filter(
        (s) =>
            s.name.toLowerCase().includes(q) ||
            s.username.toLowerCase().includes(q),
    );
});

function toggleExpand(studentId: number): void {
    const next = new Set(expandedStudentIds.value);

    if (next.has(studentId)) {
        next.delete(studentId);
    } else {
        next.add(studentId);
    }

    expandedStudentIds.value = next;
}

function scoreColorClass(score: number | null): string {
    if (score === null) {
        return 'bg-muted text-muted-foreground';
    }

    const pct = (score / Math.max(1, maxPoints.value)) * 100;

    if (pct >= 80) {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';
    }

    if (pct >= 60) {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300';
    }

    return 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300';
}

function scoreBarPercent(score: number | null): number {
    if (score === null) {
        return 0;
    }

    return Math.min(
        100,
        Math.max(0, Math.round((score / Math.max(1, maxPoints.value)) * 100)),
    );
}

function formatDuration(seconds: number | null): string {
    if (seconds === null || seconds < 0) {
        return '—';
    }

    if (seconds < 60) {
        return `${seconds} dtk`;
    }

    const m = Math.floor(seconds / 60);
    const s = seconds % 60;

    return s > 0 ? `${m}m ${s}d` : `${m}m`;
}
</script>

<template>
    <Head :title="`Laporan H5P — ${item.title}`" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-6 p-6"
        data-test="h5p-report-page"
    >
        <!-- Duolingo-style Hero Header -->
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-emerald-300 bg-gradient-to-r from-emerald-50 via-white to-sky-50 p-5 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-background dark:to-sky-950/40"
        >
            <div class="flex items-start gap-3.5">
                <Link
                    :href="ItemController.show.url(item.id)"
                    class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-border bg-background text-foreground transition-all hover:bg-accent active:translate-y-0.5 active:border-b-2"
                    aria-label="Kembali ke konten"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-violet-500 px-2.5 py-0.5 text-[11px] font-extrabold text-white"
                        >
                            <Sparkles class="size-3" />
                            Drill-Down Report H5P
                        </span>
                        <span
                            class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-extrabold text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                        >
                            {{ scoringModeLabel }}
                        </span>
                    </div>
                    <h1
                        class="mt-1 text-2xl font-extrabold tracking-tight text-foreground"
                    >
                        {{ item.title }}
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ item.mainLibrary ?? 'Konten Interaktif H5P' }} · Poin
                        maksimal: <strong>{{ maxPoints }}</strong>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    :href="`${H5pReportController.export.url(item.id)}?format=csv`"
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                    data-test="export-h5p-csv"
                >
                    <Download class="size-4" />
                    Ekspor CSV
                </a>
                <a
                    :href="`${H5pReportController.export.url(item.id)}?format=xlsx`"
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="export-h5p-xlsx"
                >
                    <Download class="size-4" />
                    Ekspor Excel (.xlsx)
                </a>
            </div>
        </header>

        <!-- 4 Chunky Duolingo-style KPI Cards -->
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                class="grid gap-2 rounded-2xl border-2 border-b-4 border-emerald-300 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="text-xs font-extrabold tracking-wide text-emerald-800 uppercase dark:text-emerald-300"
                    >
                        Partisipasi
                    </span>
                    <span
                        class="flex size-9 items-center justify-center rounded-xl bg-emerald-500 text-white"
                    >
                        <Users class="size-4" />
                    </span>
                </div>
                <p class="text-2xl font-extrabold text-foreground">
                    {{ summary.participated }}/{{ summary.totalStudents }}
                    <span class="text-sm font-bold text-emerald-600"
                        >({{ participationPercent }}%)</span
                    >
                </p>
                <div
                    class="h-2.5 w-full overflow-hidden rounded-full bg-emerald-200 dark:bg-emerald-950"
                >
                    <div
                        class="h-full rounded-full bg-emerald-500"
                        :style="{ width: `${participationPercent}%` }"
                    />
                </div>
            </div>

            <div
                class="grid gap-2 rounded-2xl border-2 border-b-4 border-sky-300 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="text-xs font-extrabold tracking-wide text-sky-800 uppercase dark:text-sky-300"
                    >
                        Total Percobaan
                    </span>
                    <span
                        class="flex size-9 items-center justify-center rounded-xl bg-sky-500 text-white"
                    >
                        <Flame class="size-4" />
                    </span>
                </div>
                <p class="text-2xl font-extrabold text-foreground">
                    {{ summary.totalAttempts }}
                </p>
                <p class="text-xs font-semibold text-muted-foreground">
                    Semua percobaan tercatat
                </p>
            </div>

            <div
                class="grid gap-2 rounded-2xl border-2 border-b-4 border-amber-300 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/30"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="text-xs font-extrabold tracking-wide text-amber-800 uppercase dark:text-amber-300"
                    >
                        Rata-rata Terbaik
                    </span>
                    <span
                        class="flex size-9 items-center justify-center rounded-xl bg-amber-500 text-white"
                    >
                        <Award class="size-4" />
                    </span>
                </div>
                <p class="text-2xl font-extrabold text-foreground">
                    {{
                        summary.averageBest !== null
                            ? `${summary.averageBest}/${maxPoints}`
                            : '—'
                    }}
                </p>
                <p class="text-xs font-semibold text-muted-foreground">
                    Dari siswa yang mengerjakan
                </p>
            </div>

            <div
                class="grid gap-2 rounded-2xl border-2 border-b-4 border-violet-300 bg-violet-50/70 p-4 dark:border-violet-900 dark:bg-violet-950/30"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="text-xs font-extrabold tracking-wide text-violet-800 uppercase dark:text-violet-300"
                    >
                        Skor Tertinggi
                    </span>
                    <span
                        class="flex size-9 items-center justify-center rounded-xl bg-violet-500 text-white"
                    >
                        <Trophy class="size-4" />
                    </span>
                </div>
                <p class="text-2xl font-extrabold text-foreground">
                    {{
                        summary.highestScore !== null
                            ? `${summary.highestScore}/${maxPoints}`
                            : '—'
                    }}
                </p>
                <p class="text-xs font-semibold text-muted-foreground">
                    Rekor kelas saat ini
                </p>
            </div>
        </section>

        <!-- Search & Student Drill-Down List -->
        <section class="grid gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-extrabold tracking-tight">
                    Rincian Per Siswa
                </h2>
                <div class="relative w-full max-w-xs">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Cari nama atau NIS siswa..."
                        class="h-10 w-full rounded-2xl border-2 border-border bg-background pr-4 pl-10 text-sm font-medium focus:border-sky-500 focus:outline-none"
                    />
                </div>
            </div>

            <div
                v-if="filteredStudents.length === 0"
                class="rounded-2xl border-2 border-dashed p-10 text-center text-sm text-muted-foreground"
            >
                Tidak ada data siswa yang cocok.
            </div>

            <div v-else class="grid gap-3">
                <article
                    v-for="student in filteredStudents"
                    :key="student.id"
                    class="overflow-hidden rounded-2xl border-2 border-b-4 border-border bg-background transition-colors"
                    :data-test="`student-report-${student.id}`"
                >
                    <button
                        type="button"
                        class="flex w-full cursor-pointer flex-wrap items-center justify-between gap-4 px-5 py-4 text-left transition hover:bg-muted/30"
                        @click="toggleExpand(student.id)"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground"
                            >
                                <ChevronDown
                                    v-if="expandedStudentIds.has(student.id)"
                                    class="size-4"
                                />
                                <ChevronRight v-else class="size-4" />
                            </span>
                            <div class="min-w-0">
                                <p
                                    class="truncate font-extrabold text-foreground"
                                >
                                    {{ student.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    @{{ student.username }} ·
                                    {{ student.attemptCount }} percobaan
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span
                                class="rounded-xl bg-muted px-2.5 py-1 font-bold text-muted-foreground"
                            >
                                Pertama:
                                {{ student.firstScore ?? '—' }}
                            </span>
                            <span
                                class="rounded-xl bg-muted px-2.5 py-1 font-bold text-muted-foreground"
                            >
                                Terakhir:
                                {{ student.lastScore ?? '—' }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-xl px-3 py-1 font-extrabold"
                                :class="scoreColorClass(student.bestScore)"
                            >
                                <Trophy class="size-3.5" />
                                Terbaik:
                                {{
                                    student.bestScore !== null
                                        ? `${student.bestScore}/${maxPoints}`
                                        : 'Belum'
                                }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-xl bg-muted px-2.5 py-1 font-semibold text-muted-foreground"
                            >
                                <Clock class="size-3" />
                                {{ formatDuration(student.avgDuration) }}
                            </span>
                        </div>
                    </button>

                    <!-- Thin Duolingo mastery bar -->
                    <div class="h-1.5 w-full bg-muted/60">
                        <div
                            class="h-full bg-emerald-500 transition-all"
                            :style="{
                                width: `${scoreBarPercent(student.bestScore)}%`,
                            }"
                        />
                    </div>

                    <!-- Expanded Drill-Down: Attempts & Per-Question Answers -->
                    <div
                        v-if="expandedStudentIds.has(student.id)"
                        class="grid gap-3 border-t-2 border-border bg-muted/20 p-4"
                    >
                        <p
                            v-if="student.attempts.length === 0"
                            class="text-center text-xs text-muted-foreground"
                        >
                            Siswa ini belum menyelesaikan percobaan apa pun.
                        </p>

                        <div
                            v-for="attempt in student.attempts"
                            :key="attempt.id"
                            class="grid gap-2.5 rounded-2xl border-2 border-border bg-background p-4"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded-xl bg-violet-500 px-2.5 py-0.5 text-xs font-extrabold text-white"
                                    >
                                        Percobaan #{{ attempt.number }}
                                    </span>
                                    <span class="text-xs font-extrabold">
                                        Skor: {{ attempt.scaledScore }}/{{
                                            maxPoints
                                        }}
                                    </span>
                                    <span class="text-xs text-muted-foreground">
                                        (mentah {{ attempt.rawScore }}/{{
                                            attempt.maxScore
                                        }})
                                    </span>
                                </div>
                                <div
                                    class="flex items-center gap-3 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Clock class="size-3" />
                                        {{
                                            formatDuration(
                                                attempt.durationSeconds,
                                            )
                                        }}
                                    </span>
                                    <span>{{
                                        formatDateTime(attempt.completedAt)
                                    }}</span>
                                </div>
                            </div>

                            <!-- Per-Question Breakdown -->
                            <div
                                v-if="attempt.answers.length > 0"
                                class="grid gap-2 border-t pt-2.5"
                            >
                                <p
                                    class="text-[11px] font-extrabold tracking-wide text-muted-foreground uppercase"
                                >
                                    Rincian Jawaban Per Soal ({{
                                        attempt.answers.length
                                    }})
                                </p>
                                <ul class="grid gap-2">
                                    <li
                                        v-for="(ans, idx) in attempt.answers"
                                        :key="ans.id"
                                        class="flex flex-wrap items-start justify-between gap-2 rounded-xl border p-2.5 text-xs"
                                        :class="
                                            ans.isCorrect === true
                                                ? 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-900 dark:bg-emerald-950/20'
                                                : ans.isCorrect === false
                                                  ? 'border-rose-200 bg-rose-50/50 dark:border-rose-900 dark:bg-rose-950/20'
                                                  : 'bg-muted/30'
                                        "
                                    >
                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="font-bold text-foreground"
                                            >
                                                {{ idx + 1 }}.
                                                {{
                                                    ans.question ??
                                                    'Pertanyaan interaksi'
                                                }}
                                            </p>
                                            <p
                                                v-if="ans.response"
                                                class="mt-0.5 text-muted-foreground"
                                            >
                                                Jawaban siswa:
                                                <strong
                                                    class="text-foreground"
                                                    >{{ ans.response }}</strong
                                                >
                                            </p>
                                            <p
                                                v-if="
                                                    ans.correctPattern &&
                                                    ans.isCorrect === false
                                                "
                                                class="text-emerald-700 dark:text-emerald-400"
                                            >
                                                Kunci: {{ ans.correctPattern }}
                                            </p>
                                        </div>

                                        <span
                                            v-if="ans.isCorrect === true"
                                            class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-emerald-500 px-2 py-0.5 font-extrabold text-white"
                                        >
                                            <CheckCircle2 class="size-3" />
                                            Benar
                                        </span>
                                        <span
                                            v-else-if="ans.isCorrect === false"
                                            class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-rose-500 px-2 py-0.5 font-extrabold text-white"
                                        >
                                            <XCircle class="size-3" />
                                            Salah
                                        </span>
                                        <span
                                            v-else-if="
                                                ans.rawScore !== null &&
                                                ans.maxScore !== null
                                            "
                                            class="shrink-0 rounded-lg bg-muted px-2 py-0.5 font-bold"
                                        >
                                            {{ ans.rawScore }}/{{
                                                ans.maxScore
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </section>
    </div>
</template>
