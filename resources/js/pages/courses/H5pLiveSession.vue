<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Crown,
    Download,
    Flame,
    Play,
    Radio,
    RotateCcw,
    Send,
    Square,
    Trophy,
    Users,
    XCircle,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import H5pLiveController from '@/actions/App/Http/Controllers/Addons/H5pLiveController';
import type { CourseHeader as CourseHeaderType } from '@/types';

type PollResult = { index: number; label: string; count: number };
type WordResult = { word: string; count: number };
type EmojiResult = { emoji: string; count: number };

type LeaderboardEntry = {
    userId: number;
    name: string;
    points: number;
    correct: number;
    answered: number;
};

type LiveSnapshot = {
    id: number;
    title: string;
    mode: 'poll' | 'word_cloud' | 'emoji' | 'chase';
    status: 'lobby' | 'active' | 'ended';
    prompt: string;
    currentStep: number;
    totalSteps: number;
    timeLimit: number;
    responsesCount: number;
    results: Array<PollResult | WordResult | EmojiResult>;
    currentQuestion: {
        index: number;
        question: string;
        options: string[];
        correctIndex: number | null;
    } | null;
    leaderboard: LeaderboardEntry[];
    confusionCount: number;
    myConfused: boolean;
    myResponse: {
        answer: string;
        isCorrect: boolean | null;
        points: number;
    } | null;
};

const props = defineProps<{
    course: CourseHeaderType;
    canManage: boolean;
    initial: LiveSnapshot;
}>();

const live = ref<LiveSnapshot>(props.initial);
const wordInput = ref('');
const submitting = ref(false);
const stepStartedAt = ref(Date.now());
let pollTimer: ReturnType<typeof setInterval> | null = null;

function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

const pollResults = computed(() => live.value.results as PollResult[]);
const wordResults = computed(() => live.value.results as WordResult[]);
const emojiResults = computed(() => live.value.results as EmojiResult[]);

const totalPollVotes = computed(() =>
    pollResults.value.reduce((sum, r) => sum + r.count, 0),
);

const maxWordCount = computed(() =>
    Math.max(1, ...wordResults.value.map((w) => w.count)),
);

const barColors = [
    'bg-emerald-500',
    'bg-sky-500',
    'bg-amber-500',
    'bg-violet-500',
    'bg-rose-500',
    'bg-teal-500',
    'bg-indigo-500',
    'bg-orange-500',
];

const wordColors = [
    'bg-emerald-100 text-emerald-900 border-emerald-300 dark:bg-emerald-950 dark:text-emerald-200',
    'bg-sky-100 text-sky-900 border-sky-300 dark:bg-sky-950 dark:text-sky-200',
    'bg-amber-100 text-amber-900 border-amber-300 dark:bg-amber-950 dark:text-amber-200',
    'bg-violet-100 text-violet-900 border-violet-300 dark:bg-violet-950 dark:text-violet-200',
    'bg-rose-100 text-rose-900 border-rose-300 dark:bg-rose-950 dark:text-rose-200',
];

async function refresh(): Promise<void> {
    try {
        const res = await fetch(H5pLiveController.poll.url(live.value.id), {
            headers: { Accept: 'application/json' },
        });

        if (res.ok) {
            const next = (await res.json()) as LiveSnapshot;

            if (next.currentStep !== live.value.currentStep) {
                stepStartedAt.value = Date.now();
            }

            live.value = next;

            if (next.status === 'ended' && pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
        }
    } catch {
        // Ignore transient LAN hiccups.
    }
}

async function sendAnswer(answer: string): Promise<void> {
    if (submitting.value || answer.trim() === '') {
        return;
    }

    submitting.value = true;
    const responseMs = Math.max(0, Date.now() - stepStartedAt.value);

    try {
        const res = await fetch(H5pLiveController.respond.url(live.value.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                answer: answer.trim(),
                response_ms: responseMs,
            }),
        });

        const payload = (await res.json()) as {
            saved?: boolean;
            message?: string;
            isCorrect?: boolean | null;
            points?: number;
        };

        if (!res.ok) {
            toast.error(payload.message ?? 'Jawaban tidak dapat dikirim.');

            return;
        }

        if (live.value.mode === 'word_cloud') {
            wordInput.value = '';
        }

        if (live.value.mode === 'chase' && payload.saved) {
            toast.success(
                payload.isCorrect
                    ? `Benar! +${payload.points ?? 0} poin!`
                    : 'Jawaban terkirim! Semangat untuk soal berikutnya.',
            );
        }

        await refresh();
    } finally {
        submitting.value = false;
    }
}

async function toggleConfusion(reset = false): Promise<void> {
    try {
        const res = await fetch(H5pLiveController.confuse.url(live.value.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ reset }),
        });

        if (res.ok) {
            await refresh();
        }
    } catch {
        // Ignore transient LAN hiccups.
    }
}

async function advanceSession(action: 'start' | 'next' | 'end'): Promise<void> {
    try {
        const res = await fetch(H5pLiveController.advance.url(live.value.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ action }),
        });

        if (res.ok) {
            live.value = (await res.json()) as LiveSnapshot;
            stepStartedAt.value = Date.now();
        }
    } catch {
        // Ignore transient LAN hiccups.
    }
}

onMounted(() => {
    if (live.value.status !== 'ended') {
        pollTimer = setInterval(() => {
            void refresh();
        }, 2000);
    }
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
});
</script>

<template>
    <Head :title="`Live: ${live.title}`" />

    <div
        class="mx-auto grid w-full max-w-5xl gap-6 p-6"
        data-test="h5p-live-arena"
    >
        <!-- Duolingo-style Arena Top Bar -->
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-emerald-300 bg-gradient-to-r from-emerald-50 via-white to-sky-50 p-5 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-background dark:to-sky-950/40"
        >
            <div class="flex items-start gap-3.5">
                <Link
                    :href="H5pLiveController.index.url(course.id)"
                    class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-border bg-background text-foreground transition-all hover:bg-accent active:translate-y-0.5 active:border-b-2"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-if="live.status === 'active'"
                            class="inline-flex items-center gap-1 rounded-full bg-emerald-500 px-2.5 py-0.5 text-[11px] font-extrabold text-white"
                        >
                            <Radio class="size-3 animate-pulse" />
                            LIVE
                        </span>
                        <span
                            v-else-if="live.status === 'lobby'"
                            class="rounded-full bg-amber-400 px-2.5 py-0.5 text-[11px] font-extrabold text-amber-950"
                        >
                            LOBI
                        </span>
                        <span
                            v-else
                            class="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-extrabold text-muted-foreground"
                        >
                            SELESAI
                        </span>
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-0.5 text-[11px] font-extrabold text-sky-800 dark:bg-sky-950 dark:text-sky-200"
                        >
                            <Users class="size-3" />
                            {{ live.responsesCount }} respons
                        </span>
                    </div>
                    <h1 class="mt-1 text-2xl font-extrabold tracking-tight">
                        {{ live.title }}
                    </h1>
                    <p
                        v-if="live.prompt && live.prompt !== live.title"
                        class="text-sm text-muted-foreground"
                    >
                        {{ live.prompt }}
                    </p>
                </div>
            </div>

            <!-- Right Controls: Confusion Indicator + Teacher Controls -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Confusion Indicator -->
                <button
                    v-if="!canManage && live.status === 'active'"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 px-3.5 py-2 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                    :class="
                        live.myConfused
                            ? 'border-amber-600 bg-amber-400 text-amber-950'
                            : 'border-border bg-background text-foreground hover:bg-amber-50'
                    "
                    data-test="confusion-toggle"
                    @click="toggleConfusion(false)"
                >
                    <AlertCircle class="size-4" />
                    {{
                        live.myConfused ? 'Masih Bingung 🙋' : 'Saya Bingung 🙋'
                    }}
                </button>

                <div
                    v-if="canManage"
                    class="inline-flex items-center gap-2 rounded-2xl border-2 border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-extrabold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                    data-test="confusion-counter"
                >
                    <AlertCircle class="size-4 text-amber-600" />
                    Bingung: {{ live.confusionCount }}
                    <button
                        v-if="live.confusionCount > 0"
                        type="button"
                        class="cursor-pointer rounded-lg bg-amber-400 px-1.5 py-0.5 text-[10px] text-amber-950 hover:bg-amber-300"
                        @click="toggleConfusion(true)"
                    >
                        <RotateCcw class="size-3" />
                    </button>
                </div>

                <!-- Teacher Presenter Controls -->
                <template v-if="canManage">
                    <button
                        v-if="live.status === 'lobby'"
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                        @click="advanceSession('start')"
                    >
                        <Play class="size-4" /> Mulai
                    </button>
                    <button
                        v-if="
                            live.status === 'active' &&
                            live.mode === 'chase' &&
                            live.currentStep + 1 < live.totalSteps
                        "
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                        data-test="chase-next"
                        @click="advanceSession('next')"
                    >
                        Soal Berikutnya <ArrowRight class="size-4" />
                    </button>
                    <button
                        v-if="live.status === 'active'"
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-rose-600 bg-rose-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-rose-400 active:translate-y-0.5 active:border-b-2"
                        data-test="live-end"
                        @click="advanceSession('end')"
                    >
                        <Square class="size-3.5" /> Akhiri
                    </button>
                    <a
                        :href="H5pLiveController.export.url(live.id)"
                        class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-border bg-background px-3.5 py-2 text-xs font-extrabold text-foreground transition-all hover:bg-accent active:translate-y-0.5 active:border-b-2"
                        data-test="live-export-csv"
                    >
                        <Download class="size-3.5" /> CSV
                    </a>
                </template>
            </div>
        </header>

        <!-- 1. POLL MODE -->
        <section
            v-if="live.mode === 'poll'"
            class="grid gap-4 rounded-3xl border-2 border-b-4 border-border bg-background p-6"
        >
            <div class="grid gap-3">
                <button
                    v-for="(opt, idx) in pollResults"
                    :key="opt.index"
                    type="button"
                    :disabled="live.status !== 'active' || submitting"
                    class="grid gap-2 rounded-2xl border-2 border-b-4 p-4 text-left transition-all active:translate-y-0.5 active:border-b-2 disabled:cursor-default"
                    :class="
                        live.myResponse?.answer === String(opt.index)
                            ? 'border-sky-500 bg-sky-50 dark:border-sky-600 dark:bg-sky-950/40'
                            : 'cursor-pointer border-border bg-background hover:bg-muted/30'
                    "
                    :data-test="`poll-opt-${opt.index}`"
                    @click="sendAnswer(String(opt.index))"
                >
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-extrabold">{{ opt.label }}</span>
                        <span class="font-extrabold text-muted-foreground">
                            {{ opt.count }} suara ({{
                                totalPollVotes > 0
                                    ? Math.round(
                                          (opt.count / totalPollVotes) * 100,
                                      )
                                    : 0
                            }}%)
                        </span>
                    </div>
                    <div
                        class="h-3.5 w-full overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="barColors[idx % barColors.length]"
                            :style="{
                                width: `${totalPollVotes > 0 ? Math.max(4, Math.round((opt.count / totalPollVotes) * 100)) : 0}%`,
                            }"
                        />
                    </div>
                </button>
            </div>
        </section>

        <!-- 2. WORD CLOUD MODE -->
        <section
            v-else-if="live.mode === 'word_cloud'"
            class="grid gap-5 rounded-3xl border-2 border-b-4 border-border bg-background p-6"
        >
            <form
                v-if="live.status === 'active'"
                class="flex flex-wrap gap-2"
                @submit.prevent="sendAnswer(wordInput)"
            >
                <input
                    v-model="wordInput"
                    type="text"
                    maxlength="60"
                    placeholder="Ketik 1–3 kata jawabanmu di sini..."
                    class="h-11 flex-1 rounded-2xl border-2 border-violet-300 bg-background px-4 text-sm font-bold focus:border-violet-500 focus:outline-none"
                    data-test="word-cloud-input"
                />
                <button
                    type="submit"
                    :disabled="submitting || wordInput.trim() === ''"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-5 py-2 text-sm font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-40"
                    data-test="word-cloud-submit"
                >
                    <Send class="size-4" /> Kirim Kata
                </button>
            </form>

            <div
                class="flex min-h-48 flex-wrap items-center justify-center gap-3 rounded-2xl border-2 border-dashed border-violet-200 bg-violet-50/30 p-6 dark:border-violet-900 dark:bg-violet-950/10"
            >
                <p
                    v-if="wordResults.length === 0"
                    class="text-sm font-semibold text-muted-foreground"
                >
                    Menunggu kata dari siswa...
                </p>
                <span
                    v-for="(item, idx) in wordResults"
                    :key="item.word"
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 px-3.5 py-1.5 font-extrabold transition-all"
                    :class="wordColors[idx % wordColors.length]"
                    :style="{
                        fontSize: `${0.85 + (item.count / maxWordCount) * 1.15}rem`,
                    }"
                >
                    {{ item.word }}
                    <span class="text-xs opacity-70">×{{ item.count }}</span>
                </span>
            </div>
        </section>

        <!-- 3. EMOJI CLOUD MODE -->
        <section
            v-else-if="live.mode === 'emoji'"
            class="grid gap-4 rounded-3xl border-2 border-b-4 border-border bg-background p-6"
        >
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <button
                    v-for="item in emojiResults"
                    :key="item.emoji"
                    type="button"
                    :disabled="live.status !== 'active' || submitting"
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-b-4 p-4 transition-all active:translate-y-0.5 active:border-b-2 disabled:cursor-default"
                    :class="
                        live.myResponse?.answer === item.emoji
                            ? 'border-amber-500 bg-amber-50 dark:border-amber-600 dark:bg-amber-950/40'
                            : 'border-border bg-background hover:bg-muted/30'
                    "
                    @click="sendAnswer(item.emoji)"
                >
                    <span class="text-4xl">{{ item.emoji }}</span>
                    <span
                        class="rounded-full bg-amber-400 px-3 py-0.5 text-xs font-extrabold text-amber-950"
                    >
                        {{ item.count }}
                    </span>
                </button>
            </div>
        </section>

        <!-- 4. THE CHASE (LIVE QUIZ + LEADERBOARD) -->
        <section v-else class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div
                class="grid content-start gap-4 rounded-3xl border-2 border-b-4 border-border bg-background p-6"
            >
                <div class="flex items-center justify-between text-xs">
                    <span
                        class="inline-flex items-center gap-1 rounded-xl bg-emerald-100 px-2.5 py-1 font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                    >
                        <Flame class="size-3.5" />
                        Soal {{ live.currentStep + 1 }} / {{ live.totalSteps }}
                    </span>
                    <span class="font-bold text-muted-foreground">
                        Batas waktu: {{ live.timeLimit }} detik
                    </span>
                </div>

                <template v-if="live.currentQuestion">
                    <h2 class="text-xl font-extrabold tracking-tight">
                        {{ live.currentQuestion.question }}
                    </h2>

                    <div class="grid gap-2.5">
                        <button
                            v-for="(opt, idx) in live.currentQuestion.options"
                            :key="idx"
                            type="button"
                            :disabled="
                                live.status !== 'active' ||
                                live.myResponse !== null ||
                                submitting
                            "
                            class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-b-4 px-4 py-3.5 text-left text-sm font-extrabold transition-all active:translate-y-0.5 active:border-b-2 disabled:cursor-default"
                            :class="
                                live.currentQuestion.correctIndex === idx
                                    ? 'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200'
                                    : live.myResponse?.answer === String(idx)
                                      ? 'border-sky-500 bg-sky-50 text-sky-900 dark:bg-sky-950/50 dark:text-sky-200'
                                      : 'border-border bg-background hover:bg-muted/30'
                            "
                            :data-test="`chase-opt-${idx}`"
                            @click="sendAnswer(String(idx))"
                        >
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-xl text-xs font-extrabold text-white"
                                :class="barColors[idx % barColors.length]"
                            >
                                {{ String.fromCharCode(65 + idx) }}
                            </span>
                            <span class="flex-1">{{ opt }}</span>
                        </button>
                    </div>

                    <div
                        v-if="live.myResponse"
                        class="flex items-center gap-2 rounded-2xl border-2 p-3.5 text-sm font-extrabold"
                        :class="
                            live.myResponse.isCorrect
                                ? 'border-emerald-400 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
                                : 'border-rose-400 bg-rose-50 text-rose-800 dark:bg-rose-950/40 dark:text-rose-200'
                        "
                    >
                        <CheckCircle2
                            v-if="live.myResponse.isCorrect"
                            class="size-5 text-emerald-500"
                        />
                        <XCircle v-else class="size-5 text-rose-500" />
                        <span>
                            {{
                                live.myResponse.isCorrect
                                    ? `Benar! Kamu mendapat +${live.myResponse.points} poin!`
                                    : 'Jawaban terkunci! Menunggu soal berikutnya...'
                            }}
                        </span>
                    </div>
                </template>
            </div>

            <!-- Live Podium Leaderboard -->
            <aside
                class="grid content-start gap-3 rounded-3xl border-2 border-b-4 border-amber-300 bg-amber-50/40 p-5 dark:border-amber-900 dark:bg-amber-950/20"
                data-test="chase-leaderboard"
            >
                <h3 class="flex items-center gap-2 text-base font-extrabold">
                    <Trophy class="size-5 text-amber-500" />
                    Papan Peringkat
                </h3>

                <p
                    v-if="live.leaderboard.length === 0"
                    class="text-xs text-muted-foreground"
                >
                    Belum ada poin tercatat. Jawab cepat &amp; tepat untuk
                    memuncaki papan peringkat!
                </p>

                <ol v-else class="grid gap-2">
                    <li
                        v-for="(entry, rank) in live.leaderboard"
                        :key="entry.userId"
                        class="flex items-center justify-between gap-2 rounded-2xl border-2 bg-background px-3 py-2 text-xs"
                        :class="
                            rank === 0 ? 'border-amber-400' : 'border-border'
                        "
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <span
                                class="flex size-7 shrink-0 items-center justify-center rounded-xl font-extrabold"
                                :class="
                                    rank === 0
                                        ? 'bg-amber-400 text-amber-950'
                                        : rank === 1
                                          ? 'bg-slate-300 text-slate-900'
                                          : rank === 2
                                            ? 'bg-orange-300 text-orange-950'
                                            : 'bg-muted text-muted-foreground'
                                "
                            >
                                <Crown v-if="rank === 0" class="size-3.5" />
                                <template v-else>{{ rank + 1 }}</template>
                            </span>
                            <span class="truncate font-extrabold">{{
                                entry.name
                            }}</span>
                        </div>
                        <span
                            class="shrink-0 rounded-lg bg-emerald-100 px-2 py-0.5 font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                        >
                            {{ entry.points }} XP
                        </span>
                    </li>
                </ol>
            </aside>
        </section>
    </div>
</template>
