<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import CalendarController from '@/actions/App/Http/Controllers/Calendar/CalendarController';
import { formatDay } from '@/lib/format';

const props = defineProps<{ courseId: number; itemId?: number }>();
/** The value of a datetime-local input: "2026-12-24T07:30". */
const dueAt = defineModel<string>({ required: true });

type Day = {
    here: number;
    elsewhere: number;
    holiday: string | null;
    exam: string | null;
};

const nextLessons = ref<string[]>([]);
const day = ref<Day | null>(null);
let request = 0;

// These are only hints, so a failed request is silently ignored.
async function load(date: string): Promise<void> {
    const current = ++request;

    try {
        const response = await fetch(
            CalendarController.load.url(props.courseId, {
                query: { tanggal: date || undefined, kecuali: props.itemId },
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (response.ok && current === request) {
            const data = await response.json();
            nextLessons.value = data.nextLessons;
            day.value = data.day;
        }
    } catch {
        day.value = null;
    }
}

// While typing, the year passes through values like 0002.
const date = computed(() =>
    /^20\d\d-/.test(dueAt.value) ? dueAt.value.slice(0, 10) : '',
);

onMounted(() => load(date.value));
watch(date, (value) => load(value));

const warnings = computed(() => {
    if (!day.value || !date.value) {
        return [];
    }

    const { here, elsewhere, holiday, exam } = day.value;

    return [
        holiday ? `Hari itu libur: ${holiday}.` : null,
        exam ? `Ada ulangan di hari yang sama: ${exam}.` : null,
        here + elsewhere > 0
            ? `Siswa kelas ini punya ${here + elsewhere} tugas lain dengan tenggat di hari yang sama${elsewhere > 0 && here === 0 ? ' (di kelas lain)' : ''}.`
            : null,
    ].filter(Boolean);
});

function label(lesson: string): string {
    return `${formatDay(lesson.slice(0, 10), { weekday: 'short', day: 'numeric', month: 'short' })}, ${lesson.slice(11).replace(':', '.')}`;
}
</script>

<template>
    <div
        v-if="nextLessons.length > 0"
        class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
    >
        Pelajaran berikutnya:
        <button
            v-for="lesson in nextLessons"
            :key="lesson"
            type="button"
            class="rounded-full border px-2.5 py-1 text-foreground hover:bg-accent"
            data-test="due-next-lesson"
            @click="dueAt = lesson"
        >
            {{ label(lesson) }}
        </button>
    </div>
    <p
        v-for="warning in warnings"
        :key="warning ?? ''"
        class="flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400"
        data-test="due-warning"
    >
        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" /> {{ warning }}
    </p>
</template>
