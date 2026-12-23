<script setup lang="ts">
import { CheckCircle2, Puzzle } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';

export type H5pConfig = {
    installed: boolean;
    hasPackage: boolean;
    mainLibrary: string | null;
    originalName: string | null;
    baseUrl: string | null;
    xapiUrl: string | null;
    score: number | null;
};

const props = defineProps<{
    h5p: H5pConfig;
    maxPoints: number | null;
}>();

const container = ref<HTMLElement | null>(null);
const loading = ref(true);
const loadError = ref<string | null>(null);
const recordedScore = ref<number | null>(props.h5p.score);

type XApiEvent = {
    data?: {
        statement?: {
            result?: {
                score?: {
                    raw?: number;
                    max?: number;
                };
            };
        };
    };
};

type H5pGlobal = {
    externalDispatcher?: {
        on: (event: string, cb: (event: XApiEvent) => void) => void;
        off: (event: string, cb: (event: XApiEvent) => void) => void;
    };
};

let xapiHandler: ((event: XApiEvent) => void) | null = null;

function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function reportScore(raw: number, max: number): Promise<void> {
    if (!props.h5p.xapiUrl || max <= 0) {
        return;
    }

    try {
        const res = await fetch(props.h5p.xapiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ raw, max }),
        });

        if (res.ok) {
            const data = (await res.json()) as {
                recorded?: boolean;
                score?: number;
                maxPoints?: number;
            };

            if (data.recorded && typeof data.score === 'number') {
                recordedScore.value = data.score;
                toast.success(
                    `Nilai H5P tersimpan: ${data.score}/${data.maxPoints ?? props.maxPoints ?? 100}`,
                );
            }
        }
    } catch {
        // Network error in intranet; do not interrupt the student's activity.
    }
}

onMounted(async () => {
    if (!props.h5p.installed || !props.h5p.hasPackage || !props.h5p.baseUrl) {
        loading.value = false;
        return;
    }

    if (!container.value) {
        return;
    }

    try {
        const { H5P } = await import('h5p-standalone');

        await new H5P(container.value, {
            h5pJsonPath: props.h5p.baseUrl,
            frameJs: '/vendor/h5p/frame.bundle.js',
            frameCss: '/vendor/h5p/styles/h5p.css',
        });

        const h5pGlobal = (window as unknown as { H5P?: H5pGlobal }).H5P;

        if (props.h5p.xapiUrl && h5pGlobal?.externalDispatcher) {
            xapiHandler = (event: XApiEvent) => {
                const score = event.data?.statement?.result?.score;

                if (
                    score &&
                    typeof score.raw === 'number' &&
                    typeof score.max === 'number' &&
                    score.max > 0
                ) {
                    void reportScore(score.raw, score.max);
                }
            };

            h5pGlobal.externalDispatcher.on('xAPI', xapiHandler);
        }
    } catch {
        loadError.value =
            'Paket H5P tidak dapat diputar. Pastikan paket .h5p lengkap dengan library-nya.';
    } finally {
        loading.value = false;
    }
});

onBeforeUnmount(() => {
    const h5pGlobal = (window as unknown as { H5P?: H5pGlobal }).H5P;

    if (xapiHandler && h5pGlobal?.externalDispatcher) {
        h5pGlobal.externalDispatcher.off('xAPI', xapiHandler);
    }
});
</script>

<template>
    <div class="grid gap-3" data-test="h5p-player">
        <div
            v-if="!h5p.installed"
            class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <Puzzle class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-medium">Pengaya H5P belum dipasang</p>
                <p class="mt-0.5 text-xs opacity-90">
                    Minta administrator memasang pengaya
                    <strong>Konten Interaktif H5P</strong> di menu
                    <strong>Pengaya</strong> untuk memutar konten ini.
                </p>
            </div>
        </div>

        <div
            v-else-if="!h5p.hasPackage"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Belum ada paket .h5p yang diunggah untuk konten ini.
        </div>

        <template v-else>
            <div
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-muted/30 px-4 py-2.5 text-xs text-muted-foreground"
            >
                <div class="flex items-center gap-2">
                    <Puzzle class="size-4 text-violet-600" />
                    <span class="font-medium text-foreground">{{
                        h5p.mainLibrary ?? 'Konten H5P'
                    }}</span>
                    <span v-if="h5p.originalName"
                        >· {{ h5p.originalName }}</span
                    >
                </div>
                <span
                    v-if="recordedScore !== null"
                    class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400"
                    data-test="h5p-recorded-score"
                >
                    <CheckCircle2 class="size-3.5" />
                    Nilai tersimpan: {{ recordedScore
                    }}<template v-if="maxPoints">/{{ maxPoints }}</template>
                </span>
            </div>

            <p
                v-if="loadError"
                class="rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive"
            >
                {{ loadError }}
            </p>

            <div
                class="overflow-hidden rounded-2xl border bg-background p-2 shadow-xs"
            >
                <p
                    v-if="loading"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    Memuat konten interaktif H5P...
                </p>
                <div ref="container" class="min-h-40 w-full" />
            </div>
        </template>
    </div>
</template>
