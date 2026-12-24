<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { UnfinishedError } from '@/lib/h5p';

export type H5pContent = { library: string; params: string };

const props = defineProps<{
    src: string;
    title: string;
}>();

const frame = ref<HTMLIFrameElement | null>(null);
const height = ref(400);
const loaded = ref(false);
let waiting: {
    resolve: (content: H5pContent) => void;
    reject: (error: Error) => void;
    timer: ReturnType<typeof setTimeout>;
} | null = null;

function send(message: Record<string, unknown>): void {
    frame.value?.contentWindow?.postMessage(
        { source: 'falcon', ...message },
        window.location.origin,
    );
}

function settle(result: H5pContent | Error | string): void {
    if (!waiting) {
        return;
    }

    clearTimeout(waiting.timer);

    if (typeof result === 'string') {
        waiting.reject(new Error(result));
    } else if (result instanceof Error) {
        waiting.reject(result);
    } else {
        waiting.resolve(result);
    }

    waiting = null;
}

function handleMessage(event: MessageEvent): void {
    if (
        event.origin !== window.location.origin ||
        event.source !== frame.value?.contentWindow ||
        event.data?.source !== 'falcon-h5p-editor'
    ) {
        return;
    }

    switch (event.data.type) {
        case 'ready':
            send({ type: 'title', title: props.title });
            break;
        case 'loaded':
            loaded.value = true;
            break;
        case 'height':
            height.value = Math.max(400, Number(event.data.height) || 0);
            break;
        case 'content':
            settle({ library: event.data.library, params: event.data.params });
            break;
        case 'invalid':
            settle(
                event.data.reason === 'loading'
                    ? 'Editor masih dimuat. Coba lagi sebentar.'
                    : event.data.reason === 'required'
                      ? new UnfinishedError(event.data.message)
                      : 'Aktivitas belum lengkap. Periksa kolom yang bertanda merah.',
            );
            break;
    }
}

/**
 * Ask the editor for the activity. An unfinished one is only given when allowed.
 */
function collect(allowUnfinished: boolean): Promise<H5pContent> {
    settle('Penyimpanan dibatalkan.');

    return new Promise((resolve, reject) => {
        waiting = {
            resolve,
            reject,
            timer: setTimeout(
                () => settle('Editor tidak menjawab. Muat ulang halaman ini.'),
                15000,
            ),
        };
        send({ type: 'collect', title: props.title, force: allowUnfinished });
    });
}

onMounted(() => window.addEventListener('message', handleMessage));
onBeforeUnmount(() => {
    window.removeEventListener('message', handleMessage);
    settle('Editor ditutup.');
});

defineExpose({ collect });
</script>

<template>
    <div class="overflow-hidden rounded-2xl border-2 bg-white">
        <p
            v-if="!loaded"
            class="flex items-center justify-center gap-2 p-10 text-sm text-neutral-600"
        >
            <Spinner /> Memuat editor...
        </p>
        <iframe
            ref="frame"
            :src="src"
            title="Editor aktivitas H5P"
            allow="fullscreen; microphone; camera; autoplay"
            allowfullscreen
            class="block w-full border-0"
            :style="{ height: loaded ? `${height}px` : '1px' }"
            data-test="h5p-editor-frame"
        />
    </div>
</template>
