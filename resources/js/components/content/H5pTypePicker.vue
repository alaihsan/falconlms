<script setup lang="ts">
import { Camera, Globe, Mic, Puzzle, Search, Trophy } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';

export type H5pType = {
    name: string;
    /** Null when the library is not installed on this server. */
    library: string | null;
    title: string;
    description: string;
    group: 'soal' | 'permainan' | 'materi' | 'media';
    scored: boolean;
    needs: 'microphone' | 'camera' | 'internet' | null;
    icon: string | null;
};

const props = defineProps<{ types: H5pType[] }>();
const emit = defineEmits<{ select: [type: H5pType] }>();

const groups = [
    { id: 'semua', label: 'Semua' },
    { id: 'permainan', label: 'Permainan' },
    { id: 'soal', label: 'Soal' },
    { id: 'materi', label: 'Materi' },
    { id: 'media', label: 'Media' },
] as const;
const needs = {
    microphone: { icon: Mic, label: 'Mikrofon' },
    camera: { icon: Camera, label: 'Kamera' },
    internet: { icon: Globe, label: 'Internet' },
};

const search = ref('');
const group = ref<(typeof groups)[number]['id']>('semua');

const available = computed(() => props.types.filter((type) => type.library));
const visible = computed(() => {
    const words = search.value.trim().toLowerCase().split(/\s+/);

    return available.value.filter((type) => {
        const text =
            `${type.title} ${type.description} ${type.name}`.toLowerCase();

        return (
            (group.value === 'semua' || type.group === group.value) &&
            words.every((word) => text.includes(word))
        );
    });
});
</script>

<template>
    <div class="grid gap-3" data-test="h5p-type-picker">
        <div class="relative">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="search"
                type="search"
                class="pl-9"
                :placeholder="`Cari dari ${available.length} jenis aktivitas`"
                aria-label="Cari jenis aktivitas"
                data-test="h5p-type-search"
                @keydown.enter.prevent
            />
        </div>

        <div class="flex flex-wrap gap-2">
            <button
                v-for="option in groups"
                :key="option.id"
                type="button"
                class="cursor-pointer rounded-full border-2 px-3 py-1 text-xs font-bold transition"
                :class="
                    group === option.id
                        ? 'border-emerald-600 bg-emerald-500 text-white'
                        : 'border-border bg-background hover:bg-muted/50'
                "
                :aria-pressed="group === option.id"
                @click="group = option.id"
            >
                {{ option.label }}
            </button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2">
            <button
                v-for="type in visible"
                :key="type.name"
                type="button"
                class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-b-4 border-border bg-background p-3 text-left transition-all hover:border-emerald-400 hover:bg-emerald-50/50 active:translate-y-0.5 active:border-b-2 dark:hover:bg-emerald-950/20"
                :data-test="`h5p-type-${type.name}`"
                @click="emit('select', type)"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white"
                >
                    <img
                        v-if="type.icon"
                        :src="type.icon"
                        alt=""
                        loading="lazy"
                        class="size-full object-contain"
                    />
                    <Puzzle v-else class="size-6 text-violet-500" />
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-bold">{{
                        type.title
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        type.description
                    }}</span>
                    <span
                        v-if="type.scored || type.needs"
                        class="mt-1 flex flex-wrap gap-2 text-[11px] font-semibold"
                    >
                        <span
                            v-if="type.scored"
                            class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400"
                        >
                            <Trophy class="size-3" /> Bernilai
                        </span>
                        <span
                            v-if="type.needs"
                            class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-400"
                        >
                            <component
                                :is="needs[type.needs].icon"
                                class="size-3"
                            />
                            {{ needs[type.needs].label }}
                        </span>
                    </span>
                </span>
            </button>
        </div>

        <p
            v-if="visible.length === 0"
            class="rounded-2xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Tidak ada jenis yang cocok.
        </p>
    </div>
</template>
