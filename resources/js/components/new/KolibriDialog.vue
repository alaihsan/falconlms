<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ChevronRight, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import KolibriController from '@/actions/App/Http/Controllers/Addons/KolibriController';
import InputError from '@/components/InputError.vue';
import DestinationPicker from '@/components/new/DestinationPicker.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMinutes, kolibriKind } from '@/lib/kolibri';
import type { Destination } from '@/types';

type Channel = {
    id: string;
    name: string;
    description: string;
    resources: number;
    thumbnail: string | null;
};

type Node = {
    id: string;
    title: string;
    description: string;
    kind: string;
    resources: number;
    duration: number | null;
    channel: string;
    thumbnail: string | null;
};

const destination = defineModel<Destination>('destination', { required: true });
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const channels = ref<Channel[]>([]);
const nodes = ref<Node[]>([]);
const next = ref<string | null>(null);
const trail = ref<{ id: string; title: string }[]>([]);
const keywords = ref('');
const searched = ref('');
const loading = ref(false);
const error = ref('');
const selected = ref<Map<string, Node>>(new Map());
const form = useForm<{ type: 'material' | 'assignment' }>({ type: 'material' });
const formErrors = computed(() => Object.values(form.errors)[0]);

const selectedCount = computed(() =>
    [...selected.value.values()].reduce((sum, node) => sum + node.resources, 0),
);
const showsChannels = computed(
    () => trail.value.length === 0 && searched.value === '',
);

// Only the answer to the latest click counts.
let request = 0;

async function load(cursor: string | null = null): Promise<void> {
    const current = ++request;
    loading.value = true;
    error.value = '';

    try {
        const response = await fetch(
            KolibriController.browse.url({
                query: {
                    q: searched.value || undefined,
                    parent: searched.value ? undefined : trail.value.at(-1)?.id,
                    cursor: cursor ?? undefined,
                },
            }),
            { headers: { Accept: 'application/json' } },
        );
        const data = await response.json();

        if (current !== request) {
            return;
        }

        if (!response.ok) {
            throw new Error(data.message);
        }

        if (data.channels) {
            channels.value = data.channels;
        } else {
            nodes.value = cursor ? [...nodes.value, ...data.nodes] : data.nodes;
            next.value = data.next;
        }
    } catch (e) {
        if (current === request) {
            error.value =
                (e instanceof Error && e.message) ||
                'Konten Kolibri tidak bisa dimuat. Coba lagi.';
        }
    } finally {
        if (current === request) {
            loading.value = false;
        }
    }
}

function show(): void {
    nodes.value = [];
    next.value = null;
    load();
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            trail.value = [];
            keywords.value = '';
            searched.value = '';
            selected.value = new Map();
            form.reset();
            form.clearErrors();
            show();
        }
    },
    // The dialog is created at the moment it opens for the first time.
    { immediate: true },
);

function enter(id: string, title: string): void {
    keywords.value = '';
    searched.value = '';
    trail.value = [...trail.value, { id, title }];
    show();
}

/** Go back to a step of the trail; 0 is the list of channels. */
function backTo(length: number): void {
    keywords.value = '';
    searched.value = '';
    trail.value = trail.value.slice(0, length);
    show();
}

function search(): void {
    trail.value = [];
    searched.value = keywords.value.trim();
    show();
}

function toggle(node: Node): void {
    const copy = new Map(selected.value);

    if (!copy.delete(node.id)) {
        copy.set(node.id, node);
    }

    selected.value = copy;
}

function submit(): void {
    const place = destination.value;

    form.transform((data) => ({
        ...data,
        nodes: [...selected.value.keys()],
        ...(place.space.kind === 'course'
            ? { topic_id: place.topic?.id ?? null }
            : { folder_id: place.folder?.id ?? null }),
    })).post(KolibriController.store.url(place.space.id), {
        onSuccess: () => emit('update:open', false),
    });
}

function details(node: Node): string {
    return [
        node.kind === 'topic'
            ? `${node.resources} konten`
            : kolibriKind(node.kind).label,
        formatMinutes(node.duration),
        searched.value ? node.channel : '',
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Dari Kolibri</DialogTitle>
                <DialogDescription>
                    Pilih konten atau satu topik sekaligus. Siswa membukanya di
                    server Kolibri sekolah.
                </DialogDescription>
            </DialogHeader>

            <form class="flex gap-2" @submit.prevent="search">
                <Input
                    v-model="keywords"
                    type="search"
                    maxlength="100"
                    placeholder="Cari, misalnya: perkalian"
                    aria-label="Cari konten Kolibri"
                    data-test="kolibri-search"
                />
                <Button type="submit" variant="outline">
                    <Search /> Cari
                </Button>
            </form>

            <nav
                v-if="!showsChannels"
                aria-label="Lokasi di Kolibri"
                class="flex flex-wrap items-center gap-1 text-sm"
            >
                <button
                    type="button"
                    class="rounded px-1 text-primary hover:underline"
                    @click="backTo(0)"
                >
                    Semua channel
                </button>
                <template v-if="searched">
                    <ChevronRight class="size-4 text-muted-foreground" />
                    <span>Hasil untuk "{{ searched }}"</span>
                </template>
                <template v-for="(step, index) in trail" :key="step.id">
                    <ChevronRight class="size-4 text-muted-foreground" />
                    <span v-if="index === trail.length - 1">{{
                        step.title
                    }}</span>
                    <button
                        v-else
                        type="button"
                        class="rounded px-1 text-primary hover:underline"
                        @click="backTo(index + 1)"
                    >
                        {{ step.title }}
                    </button>
                </template>
            </nav>

            <div
                class="h-80 overflow-y-auto rounded-lg border p-2"
                data-test="kolibri-list"
            >
                <p
                    v-if="error"
                    role="alert"
                    class="p-6 text-center text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <template v-else-if="showsChannels">
                    <button
                        v-for="channel in channels"
                        :key="channel.id"
                        type="button"
                        class="flex w-full items-center gap-3 rounded-md p-2 text-left hover:bg-accent"
                        data-test="kolibri-channel"
                        @click="enter(channel.id, channel.name)"
                    >
                        <img
                            v-if="channel.thumbnail"
                            :src="channel.thumbnail"
                            alt=""
                            class="h-12 w-20 shrink-0 rounded object-contain"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium">{{
                                channel.name
                            }}</span>
                            <span
                                class="line-clamp-2 text-xs text-muted-foreground"
                                >{{ channel.description }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </button>
                </template>
                <template v-else>
                    <div
                        v-for="node in nodes"
                        :key="node.id"
                        class="flex items-center gap-3 rounded-md px-2 py-1.5 hover:bg-accent"
                        data-test="kolibri-node"
                    >
                        <input
                            :id="`kolibri-${node.id}`"
                            type="checkbox"
                            class="size-4 shrink-0 accent-primary"
                            :checked="selected.has(node.id)"
                            :aria-label="`Pilih ${node.title}`"
                            @change="toggle(node)"
                        />
                        <component
                            :is="node.kind === 'topic' ? 'button' : 'label'"
                            :type="node.kind === 'topic' ? 'button' : undefined"
                            :for="
                                node.kind === 'topic'
                                    ? undefined
                                    : `kolibri-${node.id}`
                            "
                            class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 text-left"
                            @click="
                                node.kind === 'topic' &&
                                enter(node.id, node.title)
                            "
                        >
                            <img
                                v-if="node.thumbnail"
                                :src="node.thumbnail"
                                alt=""
                                loading="lazy"
                                class="h-10 w-16 shrink-0 rounded bg-muted object-contain"
                            />
                            <span
                                v-else
                                class="flex h-10 w-16 shrink-0 items-center justify-center rounded bg-muted"
                            >
                                <component
                                    :is="kolibriKind(node.kind).icon"
                                    class="size-5 text-muted-foreground"
                                />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm">{{
                                    node.title
                                }}</span>
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ details(node) }}</span
                                >
                            </span>
                            <ChevronRight
                                v-if="node.kind === 'topic'"
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                        </component>
                    </div>
                    <Button
                        v-if="next && !loading"
                        type="button"
                        variant="ghost"
                        class="w-full"
                        @click="load(next)"
                    >
                        Tampilkan lagi
                    </Button>
                </template>
                <div
                    v-if="loading"
                    class="flex justify-center p-6 text-muted-foreground"
                >
                    <Spinner />
                </div>
                <p
                    v-else-if="
                        !error &&
                        (showsChannels ? channels : nodes).length === 0
                    "
                    class="p-6 text-center text-sm text-muted-foreground"
                >
                    {{
                        showsChannels
                            ? 'Belum ada channel yang bisa dipakai. Minta admin memilihnya di Pengaya › Kolibri.'
                            : searched
                              ? 'Tidak ditemukan. Coba kata lain.'
                              : 'Tidak ada konten di sini.'
                    }}
                </p>
            </div>

            <form class="grid gap-4" @submit.prevent="submit">
                <fieldset class="flex flex-wrap items-center gap-4 text-sm">
                    <legend class="sr-only">Simpan sebagai</legend>
                    <span class="font-medium">Simpan sebagai</span>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.type"
                            type="radio"
                            value="material"
                            class="accent-primary"
                        />
                        Materi
                    </label>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.type"
                            type="radio"
                            value="assignment"
                            class="accent-primary"
                        />
                        Tugas
                    </label>
                </fieldset>
                <DestinationPicker v-model="destination" />
                <InputError :message="formErrors" />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="emit('update:open', false)"
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing || selected.size === 0"
                        data-test="kolibri-submit"
                    >
                        <Spinner v-if="form.processing" />
                        {{
                            selectedCount > 0
                                ? `Tambahkan ${selectedCount} konten`
                                : 'Tambahkan'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
