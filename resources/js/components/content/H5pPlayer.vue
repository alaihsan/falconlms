<script setup lang="ts">
import {
    Award,
    BookmarkCheck,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Clock,
    Copyright,
    Download,
    Flame,
    History,
    Lock,
    Puzzle,
    Save,
    Sparkles,
    Trophy,
    X,
    Zap,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { formatDateTime } from '@/lib/format';
import type { StudioType } from './H5pStudioEditor.vue';
import H5pStudioPlayer from './H5pStudioPlayer.vue';
import type { StudioCompleteEvent } from './H5pStudioPlayer.vue';

export type H5pEffectiveSettings = {
    scoring_mode: 'best' | 'first' | 'last' | 'none';
    resume_mode: 'always' | 'never' | 'author_on' | 'author_off';
    resume_enabled: boolean;
    max_attempts: number | null;
    allow_download: boolean;
    show_copyright: boolean;
    show_attempts: boolean;
    show_learner_report: boolean;
    custom_css: string;
};

export type H5pLearnerAttempt = {
    id: number;
    number: number;
    rawScore: number;
    maxScore: number;
    scaledScore: number;
    durationSeconds: number | null;
    completedAt: string | null;
};

export type H5pConfig = {
    installed: boolean;
    hasPackage: boolean;
    mainLibrary: string | null;
    originalName: string | null;
    baseUrl: string | null;
    xapiUrl: string | null;
    stateUrl: string | null;
    downloadUrl: string | null;
    reportUrl: string | null;
    score: number | null;
    attemptCount: number;
    learnerAttempts: H5pLearnerAttempt[];
    settings: H5pEffectiveSettings;
    studentAuthored?: boolean;
    copyright: {
        license: string | null;
        authors: Array<{ name?: string; role?: string }>;
    };
    studio?: {
        type: StudioType;
        data: Record<string, unknown>;
    } | null;
};

const props = defineProps<{
    h5p: H5pConfig;
    maxPoints: number | null;
}>();

const container = ref<HTMLElement | null>(null);
const loading = ref(true);
const loadError = ref<string | null>(null);
const recordedScore = ref<number | null>(props.h5p.score);
const attemptCount = ref<number>(props.h5p.attemptCount);
const learnerAttempts = ref<H5pLearnerAttempt[]>([
    ...props.h5p.learnerAttempts,
]);
const limitReached = ref<boolean>(
    props.h5p.settings.max_attempts !== null &&
        props.h5p.attemptCount >= props.h5p.settings.max_attempts,
);
const celebration = ref<{
    attemptNumber: number;
    attemptScore: number;
    officialScore: number;
    maxPoints: number;
    synced: boolean;
} | null>(null);

const resumeStatus = ref<'idle' | 'restored' | 'saving' | 'saved'>('idle');
const showCopyrightModal = ref(false);
const showLearnerReport = ref(false);

type CapturedAnswer = {
    sub_content_id: string | null;
    question: string | null;
    response: string | null;
    correct_pattern: string | null;
    raw_score: number | null;
    max_score: number | null;
    is_correct: boolean | null;
};

type XApiStatement = {
    verb?: { id?: string };
    object?: {
        id?: string;
        definition?: {
            description?: Record<string, string>;
            name?: Record<string, string>;
            correctResponsesPattern?: string[];
        };
    };
    result?: {
        response?: string;
        success?: boolean;
        completion?: boolean;
        score?: {
            raw?: number;
            max?: number;
        };
    };
};

type XApiEvent = {
    data?: {
        statement?: XApiStatement;
    };
};

type H5pInstance = {
    getCurrentState?: () => unknown;
    contentId?: string | number;
};

type H5pGlobal = {
    externalDispatcher?: {
        on: (event: string, cb: (event: XApiEvent) => void) => void;
        off: (event: string, cb: (event: XApiEvent) => void) => void;
    };
    instances?: H5pInstance[];
};

const scoringModeLabel = computed(() => {
    switch (props.h5p.settings.scoring_mode) {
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

const scorePercent = computed(() => {
    if (recordedScore.value === null) {
        return 0;
    }

    const max = props.maxPoints && props.maxPoints > 0 ? props.maxPoints : 100;

    return Math.min(
        100,
        Math.max(0, Math.round((recordedScore.value / max) * 100)),
    );
});

const answerBuffer: CapturedAnswer[] = [];
let startedAt = Date.now();
let xapiHandler: ((event: XApiEvent) => void) | null = null;
let autoSaveTimer: ReturnType<typeof setInterval> | null = null;
let lastSavedStateJson = '';
let customStyleEl: HTMLStyleElement | null = null;

function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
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

    return s > 0 ? `${m} mnt ${s} dtk` : `${m} mnt`;
}

function extractLangText(map?: Record<string, string>): string | null {
    if (!map) {
        return null;
    }

    const raw =
        map['id-ID'] ?? map['en-US'] ?? map.en ?? Object.values(map)[0] ?? '';
    const cleaned = raw
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return cleaned !== '' ? cleaned.slice(0, 480) : null;
}

async function fetchSavedState(): Promise<string | undefined> {
    if (!props.h5p.stateUrl || !props.h5p.settings.resume_enabled) {
        return undefined;
    }

    try {
        const res = await fetch(props.h5p.stateUrl, {
            headers: { Accept: 'application/json' },
        });

        if (!res.ok) {
            return undefined;
        }

        const payload = (await res.json()) as {
            enabled?: boolean;
            states?: Record<string, string>;
        };

        const state = payload.states?.['0:state'];

        if (state) {
            lastSavedStateJson = state;
            resumeStatus.value = 'restored';

            return state;
        }
    } catch {
        // Ignore resume load error in intranet.
    }

    return undefined;
}

const studioSavedState = ref<string | null>(null);
let latestStudioState = '';

async function postSerializedState(
    serialized: string,
    manual = false,
): Promise<void> {
    if (!props.h5p.stateUrl || !props.h5p.settings.resume_enabled) {
        return;
    }

    if (!manual && serialized === lastSavedStateJson) {
        return;
    }

    resumeStatus.value = 'saving';

    try {
        const res = await fetch(props.h5p.stateUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                sub_content_id: '0',
                data_type: 'state',
                data: serialized,
            }),
        });

        if (res.ok) {
            lastSavedStateJson = serialized;
            resumeStatus.value = 'saved';

            if (manual) {
                toast.success(
                    'Progres pengerjaan tersimpan! Bisa dilanjutkan nanti.',
                );
            }
        }
    } catch {
        resumeStatus.value = 'idle';
    }
}

function handleStudioStateChange(serialized: string): void {
    latestStudioState = serialized;
    void postSerializedState(serialized, false);
}

function handleStudioComplete(event: StudioCompleteEvent): void {
    answerBuffer.splice(0, answerBuffer.length, ...event.answers);
    void reportAttempt(event.raw, event.max);
}

async function saveCurrentState(manual = false): Promise<void> {
    if (!props.h5p.stateUrl || !props.h5p.settings.resume_enabled) {
        return;
    }

    if (props.h5p.studio) {
        if (latestStudioState === '') {
            if (manual) {
                toast.info('Belum ada progres baru untuk disimpan.');
            }

            return;
        }

        await postSerializedState(latestStudioState, manual);

        return;
    }

    const h5pGlobal = (window as unknown as { H5P?: H5pGlobal }).H5P;
    const instance = h5pGlobal?.instances?.[0];

    if (!instance?.getCurrentState) {
        if (manual) {
            toast.info(
                'Konten ini tidak memiliki status progres yang dapat disimpan.',
            );
        }

        return;
    }

    let serialized = '';

    try {
        const state = instance.getCurrentState();

        if (state === undefined || state === null) {
            return;
        }

        serialized = JSON.stringify(state);
    } catch {
        return;
    }

    await postSerializedState(serialized, manual);
}

async function reportAttempt(raw: number, max: number): Promise<void> {
    if (!props.h5p.xapiUrl || max <= 0) {
        return;
    }

    const durationSeconds = Math.max(
        1,
        Math.round((Date.now() - startedAt) / 1000),
    );
    const answers = answerBuffer.splice(0, answerBuffer.length);
    startedAt = Date.now();

    try {
        const res = await fetch(props.h5p.xapiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                raw,
                max,
                duration_seconds: durationSeconds,
                answers,
            }),
        });

        if (res.status === 422) {
            limitReached.value = true;
            toast.warning(
                'Batas percobaan maksimal untuk aktivitas ini sudah tercapai.',
            );

            return;
        }

        if (res.ok) {
            const data = (await res.json()) as {
                recorded?: boolean;
                attemptNumber?: number;
                attemptScore?: number;
                score?: number;
                maxPoints?: number | null;
                syncedToGradebook?: boolean;
            };

            if (data.recorded && typeof data.score === 'number') {
                const officialMax = data.maxPoints ?? props.maxPoints ?? 100;
                recordedScore.value = data.score;
                attemptCount.value =
                    data.attemptNumber ?? attemptCount.value + 1;

                if (
                    props.h5p.settings.max_attempts !== null &&
                    attemptCount.value >= props.h5p.settings.max_attempts
                ) {
                    limitReached.value = true;
                }

                learnerAttempts.value.unshift({
                    id: Date.now(),
                    number: attemptCount.value,
                    rawScore: raw,
                    maxScore: max,
                    scaledScore: data.attemptScore ?? data.score,
                    durationSeconds,
                    completedAt: new Date().toISOString(),
                });

                celebration.value = {
                    attemptNumber: attemptCount.value,
                    attemptScore: data.attemptScore ?? data.score,
                    officialScore: data.score,
                    maxPoints: officialMax,
                    synced: data.syncedToGradebook ?? false,
                };

                toast.success(
                    data.syncedToGradebook
                        ? `Keren! Skor ${data.attemptScore ?? data.score}/${officialMax} tercatat di Buku Nilai.`
                        : `Latihan selesai! Skor percobaan: ${data.attemptScore ?? data.score}/${officialMax}.`,
                );
            }
        }
    } catch {
        // Network error in intranet; do not interrupt the student's activity.
    }
}

onMounted(async () => {
    if (props.h5p.settings.custom_css.trim() !== '') {
        customStyleEl = document.createElement('style');
        customStyleEl.setAttribute('data-h5p-custom-css', 'true');
        customStyleEl.textContent = props.h5p.settings.custom_css;
        document.head.appendChild(customStyleEl);
    }

    if (!props.h5p.installed || !props.h5p.hasPackage || !props.h5p.baseUrl) {
        loading.value = false;

        return;
    }

    if (props.h5p.studio) {
        const saved = await fetchSavedState();
        studioSavedState.value = saved ?? null;
        loading.value = false;

        return;
    }

    if (!container.value) {
        return;
    }

    try {
        const savedState = await fetchSavedState();
        const { H5P } = await import('h5p-standalone');

        await new H5P(container.value, {
            h5pJsonPath: props.h5p.baseUrl,
            frameJs: '/vendor/h5p/frame.bundle.js',
            frameCss: '/vendor/h5p/styles/h5p.css',
            ...(savedState ? { contentUserData: [{ state: savedState }] } : {}),
        });

        const h5pGlobal = (window as unknown as { H5P?: H5pGlobal }).H5P;

        if (h5pGlobal?.externalDispatcher) {
            xapiHandler = (event: XApiEvent) => {
                const statement = event.data?.statement;

                if (!statement) {
                    return;
                }

                const verbId = statement.verb?.id ?? '';
                const score = statement.result?.score;

                // Capture individual question answers for Drill-Down Reports.
                if (verbId.endsWith('/answered')) {
                    const question =
                        extractLangText(
                            statement.object?.definition?.description,
                        ) ??
                        extractLangText(statement.object?.definition?.name);
                    const subContentMatch =
                        statement.object?.id?.match(/subContentId=([^&]+)/);

                    answerBuffer.push({
                        sub_content_id: subContentMatch?.[1] ?? null,
                        question,
                        response:
                            statement.result?.response?.slice(0, 1900) ?? null,
                        correct_pattern:
                            statement.object?.definition?.correctResponsesPattern
                                ?.join(' | ')
                                .slice(0, 1900) ?? null,
                        raw_score:
                            typeof score?.raw === 'number' ? score.raw : null,
                        max_score:
                            typeof score?.max === 'number' ? score.max : null,
                        is_correct:
                            typeof statement.result?.success === 'boolean'
                                ? statement.result.success
                                : typeof score?.raw === 'number' &&
                                    typeof score?.max === 'number' &&
                                    score.max > 0
                                  ? score.raw >= score.max
                                  : null,
                    });

                    void saveCurrentState(false);
                }

                // Submit attempt when completed/scored (or answered on single-question content with top-level score).
                const isRootCompletion =
                    verbId.endsWith('/completed') ||
                    verbId.endsWith('/passed') ||
                    verbId.endsWith('/failed') ||
                    (verbId.endsWith('/answered') &&
                        !statement.object?.id?.includes('subContentId='));

                if (
                    props.h5p.xapiUrl &&
                    isRootCompletion &&
                    score &&
                    typeof score.raw === 'number' &&
                    typeof score.max === 'number' &&
                    score.max > 0
                ) {
                    void reportAttempt(score.raw, score.max);
                }
            };

            h5pGlobal.externalDispatcher.on('xAPI', xapiHandler);
        }

        if (props.h5p.stateUrl && props.h5p.settings.resume_enabled) {
            autoSaveTimer = setInterval(() => {
                void saveCurrentState(false);
            }, 25000);
        }
    } catch {
        loadError.value =
            'Paket H5P tidak dapat diputar. Pastikan paket .h5p lengkap dengan library-nya.';
    } finally {
        loading.value = false;
    }
});

onBeforeUnmount(() => {
    if (autoSaveTimer) {
        clearInterval(autoSaveTimer);
    }

    void saveCurrentState(false);

    const h5pGlobal = (window as unknown as { H5P?: H5pGlobal }).H5P;

    if (xapiHandler && h5pGlobal?.externalDispatcher) {
        h5pGlobal.externalDispatcher.off('xAPI', xapiHandler);
    }

    if (customStyleEl) {
        customStyleEl.remove();
    }
});
</script>

<template>
    <div class="grid gap-4" data-test="h5p-player">
        <!-- Add-on not installed warning (Duolingo Amber chunky card) -->
        <div
            v-if="!h5p.installed"
            class="flex items-start gap-3.5 rounded-2xl border-2 border-b-4 border-amber-400 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100"
        >
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl border-2 border-b-4 border-amber-500 bg-amber-400 text-white"
            >
                <Puzzle class="size-5" />
            </span>
            <div>
                <p class="font-extrabold">Pengaya H5P belum dipasang</p>
                <p class="mt-0.5 text-xs opacity-90">
                    Minta administrator memasang pengaya
                    <strong>Konten Interaktif H5P</strong> di menu
                    <strong>Pengaya</strong> untuk memutar konten ini.
                </p>
            </div>
        </div>

        <div
            v-else-if="!h5p.hasPackage"
            class="rounded-2xl border-2 border-dashed border-muted-foreground/30 bg-muted/20 p-8 text-center text-sm font-medium text-muted-foreground"
        >
            Belum ada paket <code>.h5p</code> yang diunggah untuk konten ini.
        </div>

        <template v-else>
            <!-- Duolingo-style Gamified Top Status Banner -->
            <div
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-emerald-200 bg-gradient-to-r from-emerald-50 via-white to-sky-50 p-4 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-background dark:to-sky-950/40"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 text-white shadow-xs"
                        >
                            <Puzzle class="size-5" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-sm font-extrabold tracking-tight text-foreground"
                                >
                                    {{ h5p.mainLibrary ?? 'Aktivitas H5P' }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border border-violet-300 bg-violet-100 px-2.5 py-0.5 text-[11px] font-bold text-violet-800 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                >
                                    <Sparkles class="size-3" />
                                    {{
                                        h5p.studentAuthored
                                            ? 'Karya Siswa (Protected)'
                                            : scoringModeLabel
                                    }}
                                </span>
                            </div>
                            <p
                                v-if="h5p.originalName"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ h5p.originalName }}
                            </p>
                        </div>
                    </div>

                    <!-- Gamified Stat Pills -->
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-if="maxPoints !== null && maxPoints > 0"
                            class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-amber-400 bg-amber-100 px-3 py-1 text-xs font-extrabold text-amber-900 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200"
                        >
                            <Zap
                                class="size-3.5 fill-amber-500 text-amber-500"
                            />
                            {{ maxPoints }} XP
                        </span>

                        <span
                            v-if="h5p.settings.show_attempts && h5p.xapiUrl"
                            class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-sky-300 bg-sky-100 px-3 py-1 text-xs font-extrabold text-sky-900 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-200"
                            data-test="h5p-attempt-counter"
                        >
                            <Flame
                                class="size-3.5 text-sky-600 dark:text-sky-400"
                            />
                            Percobaan {{ attemptCount
                            }}<template
                                v-if="h5p.settings.max_attempts !== null"
                                >/{{ h5p.settings.max_attempts }}</template
                            >
                        </span>

                        <span
                            v-if="recordedScore !== null"
                            class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-emerald-500 bg-emerald-500 px-3 py-1 text-xs font-extrabold text-white"
                            data-test="h5p-recorded-score"
                        >
                            <Trophy class="size-3.5" />
                            {{ recordedScore
                            }}<template v-if="maxPoints"
                                >/{{ maxPoints }}</template
                            >
                        </span>
                    </div>
                </div>

                <!-- Duolingo-style Chunky Progress Bar (when student has a score) -->
                <div v-if="recordedScore !== null" class="grid gap-1">
                    <div
                        class="flex items-center justify-between text-[11px] font-bold text-emerald-800 dark:text-emerald-300"
                    >
                        <span>Progres Penguasaan</span>
                        <span>{{ scorePercent }}%</span>
                    </div>
                    <div
                        class="h-3.5 w-full overflow-hidden rounded-full bg-emerald-200/70 p-0.5 dark:bg-emerald-950"
                    >
                        <div
                            class="relative h-full rounded-full bg-emerald-500 transition-all duration-500"
                            :style="{ width: `${Math.max(8, scorePercent)}%` }"
                        >
                            <div
                                class="mx-1.5 mt-0.5 h-1 rounded-full bg-white/40"
                            />
                        </div>
                    </div>
                </div>

                <!-- Content Resume Pill -->
                <div
                    v-if="h5p.settings.resume_enabled && h5p.stateUrl"
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-emerald-200/70 pt-2.5 text-xs dark:border-emerald-900/60"
                >
                    <span
                        class="inline-flex items-center gap-1.5 font-semibold text-sky-700 dark:text-sky-300"
                        data-test="h5p-resume-status"
                    >
                        <BookmarkCheck class="size-4" />
                        <template v-if="resumeStatus === 'restored'">
                            Progres terakhir dipulihkan otomatis
                        </template>
                        <template v-else-if="resumeStatus === 'saving'">
                            Menyimpan progres...
                        </template>
                        <template v-else-if="resumeStatus === 'saved'">
                            Progres tersimpan — aman ditutup & dilanjutkan nanti
                        </template>
                        <template v-else>
                            Content Resume aktif (progres tersimpan otomatis)
                        </template>
                    </span>
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-xl border-2 border-b-4 border-sky-400 bg-white px-2.5 py-1 text-xs font-extrabold text-sky-700 transition-all hover:bg-sky-50 active:translate-y-0.5 active:border-b-2 dark:border-sky-700 dark:bg-sky-950/60 dark:text-sky-200"
                        data-test="h5p-save-state"
                        @click="saveCurrentState(true)"
                    >
                        <Save class="size-3.5" />
                        Simpan Progres
                    </button>
                </div>
            </div>

            <!-- Max Attempts Reached Warning -->
            <div
                v-if="limitReached"
                class="flex items-center gap-3 rounded-2xl border-2 border-b-4 border-rose-400 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200"
                data-test="h5p-limit-reached"
            >
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-rose-500 text-white"
                >
                    <Lock class="size-4" />
                </span>
                <div>
                    <p class="font-extrabold">Batas Percobaan Tercapai</p>
                    <p class="text-xs opacity-90">
                        Kamu sudah menyelesaikan
                        {{ h5p.settings.max_attempts }} percobaan maksimal. Kamu
                        masih bisa berlatih, tetapi skor baru tidak lagi dikirim
                        ke Buku Nilai.
                    </p>
                </div>
            </div>

            <!-- Celebratory Duolingo-style Completion Banner -->
            <div
                v-if="celebration"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-b-4 border-emerald-500 bg-emerald-500 px-5 py-4 text-white shadow-sm"
                data-test="h5p-celebration"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-amber-400 text-amber-950 shadow-xs"
                    >
                        <Award class="size-6" />
                    </span>
                    <div>
                        <p class="text-base font-extrabold tracking-tight">
                            Hebat! Percobaan #{{ celebration.attemptNumber }}
                            Selesai!
                        </p>
                        <p class="text-xs text-emerald-50">
                            Skor percobaan:
                            <strong
                                >{{ celebration.attemptScore }}/{{
                                    celebration.maxPoints
                                }}</strong
                            >
                            <template v-if="celebration.synced">
                                · Nilai resmi di Buku Nilai:
                                <strong
                                    >{{ celebration.officialScore }}/{{
                                        celebration.maxPoints
                                    }}</strong
                                >
                            </template>
                            <template v-else>
                                · Mode Latihan (tidak dikirim ke Buku Nilai)
                            </template>
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="cursor-pointer rounded-xl bg-white/20 p-1.5 text-white transition hover:bg-white/30"
                    aria-label="Tutup banner"
                    @click="celebration = null"
                >
                    <X class="size-4" />
                </button>
            </div>

            <p
                v-if="loadError"
                class="rounded-2xl border-2 border-b-4 border-rose-400 bg-rose-50 p-4 text-sm font-semibold text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200"
            >
                {{ loadError }}
            </p>

            <!-- Main H5P Player Stage -->
            <div
                class="overflow-hidden rounded-2xl border-2 border-b-4 border-border bg-background p-3 shadow-xs"
            >
                <p
                    v-if="loading"
                    class="flex items-center justify-center gap-2 p-10 text-sm font-bold text-muted-foreground"
                >
                    <Sparkles class="size-4 animate-pulse text-emerald-500" />
                    Memuat konten interaktif H5P...
                </p>
                <H5pStudioPlayer
                    v-else-if="h5p.studio"
                    :studio="h5p.studio"
                    :initial-state="studioSavedState"
                    @state-change="handleStudioStateChange"
                    @complete="handleStudioComplete"
                />
                <div v-else ref="container" class="min-h-40 w-full" />
            </div>

            <!-- Duolingo-style Tactile Action Bar (Download, Copyright, Learner Report) -->
            <div
                v-if="
                    h5p.downloadUrl ||
                    h5p.settings.show_copyright ||
                    (h5p.settings.show_learner_report && h5p.xapiUrl)
                "
                class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-2 border-border bg-muted/20 px-4 py-3"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        v-if="h5p.downloadUrl"
                        :href="h5p.downloadUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-sky-600 bg-sky-500 px-3.5 py-1.5 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                        data-test="h5p-download"
                    >
                        <Download class="size-3.5" />
                        Unduh .h5p
                    </a>

                    <button
                        v-if="h5p.settings.show_copyright"
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border-2 border-b-4 border-border bg-background px-3.5 py-1.5 text-xs font-extrabold text-foreground transition-all hover:bg-accent active:translate-y-0.5 active:border-b-2"
                        data-test="h5p-copyright-btn"
                        @click="showCopyrightModal = !showCopyrightModal"
                    >
                        <Copyright class="size-3.5 text-muted-foreground" />
                        Hak Cipta
                    </button>
                </div>

                <button
                    v-if="h5p.settings.show_learner_report && h5p.xapiUrl"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border-2 border-b-4 border-violet-400 bg-violet-50 px-3.5 py-1.5 text-xs font-extrabold text-violet-800 transition-all hover:bg-violet-100 active:translate-y-0.5 active:border-b-2 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-200"
                    data-test="h5p-learner-report-toggle"
                    @click="showLearnerReport = !showLearnerReport"
                >
                    <History class="size-3.5" />
                    Riwayat Saya ({{ learnerAttempts.length }})
                    <ChevronUp v-if="showLearnerReport" class="size-3.5" />
                    <ChevronDown v-else class="size-3.5" />
                </button>
            </div>

            <!-- Copyright Info Card -->
            <div
                v-if="showCopyrightModal && h5p.settings.show_copyright"
                class="grid gap-2 rounded-2xl border-2 border-b-4 border-slate-300 bg-slate-50 p-4 text-xs dark:border-slate-800 dark:bg-slate-900/60"
                data-test="h5p-copyright-panel"
            >
                <div class="flex items-center justify-between">
                    <p class="font-extrabold text-foreground">
                        Informasi Hak Cipta & Lisensi Paket H5P
                    </p>
                    <button
                        type="button"
                        class="cursor-pointer text-muted-foreground hover:text-foreground"
                        @click="showCopyrightModal = false"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <dl class="grid gap-1 sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">Library Utama</dt>
                        <dd class="font-bold text-foreground">
                            {{ h5p.mainLibrary ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Lisensi</dt>
                        <dd class="font-bold text-foreground">
                            {{
                                h5p.copyright.license ?? 'Tidak dicantumkan (U)'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="h5p.copyright.authors.length > 0"
                        class="sm:col-span-2"
                    >
                        <dt class="text-muted-foreground">Pembuat</dt>
                        <dd class="font-bold text-foreground">
                            {{
                                h5p.copyright.authors
                                    .map((a) =>
                                        a.role
                                            ? `${a.name ?? 'Anonim'} (${a.role})`
                                            : (a.name ?? 'Anonim'),
                                    )
                                    .join(', ')
                            }}
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Learner Report Collapsible Timeline -->
            <div
                v-if="showLearnerReport && h5p.settings.show_learner_report"
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-violet-200 bg-violet-50/50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                data-test="h5p-learner-report"
            >
                <div class="flex items-center justify-between">
                    <h3
                        class="flex items-center gap-2 text-sm font-extrabold text-violet-900 dark:text-violet-200"
                    >
                        <Trophy class="size-4 text-amber-500" />
                        Riwayat Percobaan Saya
                    </h3>
                    <span class="text-xs font-semibold text-muted-foreground">
                        Aturan nilai: {{ scoringModeLabel }}
                    </span>
                </div>

                <p
                    v-if="learnerAttempts.length === 0"
                    class="rounded-xl bg-background/80 p-4 text-center text-xs text-muted-foreground"
                >
                    Belum ada percobaan selesai. Selesaikan aktivitas di atas
                    untuk melihat skor dan riwayatmu di sini!
                </p>

                <ul v-else class="grid gap-2">
                    <li
                        v-for="attempt in learnerAttempts"
                        :key="attempt.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border-2 border-border bg-background px-3.5 py-2.5 text-xs"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-7 items-center justify-center rounded-lg bg-violet-100 font-extrabold text-violet-700 dark:bg-violet-950 dark:text-violet-300"
                            >
                                #{{ attempt.number }}
                            </span>
                            <div>
                                <p class="font-bold text-foreground">
                                    Skor: {{ attempt.scaledScore
                                    }}<template v-if="maxPoints"
                                        >/{{ maxPoints }}</template
                                    >
                                    <span
                                        class="ml-1 font-normal text-muted-foreground"
                                    >
                                        (mentah {{ attempt.rawScore }}/{{
                                            attempt.maxScore
                                        }})
                                    </span>
                                </p>
                                <p class="text-[11px] text-muted-foreground">
                                    {{ formatDateTime(attempt.completedAt) }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                class="inline-flex items-center gap-1 rounded-lg bg-muted px-2 py-1 font-semibold text-muted-foreground"
                            >
                                <Clock class="size-3" />
                                {{ formatDuration(attempt.durationSeconds) }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2 py-1 font-extrabold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                            >
                                <CheckCircle2 class="size-3" />
                                Selesai
                            </span>
                        </div>
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
