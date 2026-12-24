<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CalendarEventController from '@/actions/App/Http/Controllers/Calendar/CalendarEventController';
import AgendaList from '@/components/content/AgendaList.vue';
import { Button } from '@/components/ui/button';
import { useNewActions } from '@/composables/useNewActions';
import { LOOKS } from '@/lib/calendar';
import { addDays, formatDay } from '@/lib/format';
import { calendar } from '@/routes';
import type { CalendarEntry, CreationContext } from '@/types';

const props = defineProps<{
    context: CreationContext;
    month: string;
    from: string;
    to: string;
    today: string;
    selected: string | null;
    courseId: number | null;
    entries: CalendarEntry[];
}>();

const page = usePage();
const courses = computed(() => page.props.nav?.courses ?? []);
const { openEvent } = useNewActions();
const canAdd = computed(() => props.context.allowed.includes('event'));

const FILTERS = [
    { key: 'tasks', label: 'Tugas', kinds: ['assignment', 'h5p', 'publish'] },
    {
        key: 'events',
        label: 'Acara & ulangan',
        kinds: ['exam', 'activity', 'meeting', 'holiday'],
    },
    { key: 'lessons', label: 'Jadwal pelajaran', kinds: ['lesson'] },
    { key: 'attendance', label: 'Presensi', kinds: ['attendance'] },
] as const;

const hidden = ref<string[]>([]);
const view = ref<'month' | 'list'>('month');

function defaultDay(): string {
    if (props.selected) {
        return props.selected;
    }

    return props.today.startsWith(props.month)
        ? props.today
        : `${props.month}-01`;
}

const selectedDay = ref(defaultDay());
watch(
    () => [props.month, props.selected],
    () => {
        selectedDay.value = defaultDay();
    },
);

const visible = computed(() => {
    const kinds = FILTERS.filter(
        (filter) => !hidden.value.includes(filter.key),
    ).flatMap((filter) => [...filter.kinds] as string[]);

    return props.entries.filter((entry) => kinds.includes(entry.kind));
});

const days = computed(() => {
    const result = [];

    for (let day = props.from; day <= props.to; day = addDays(day, 1)) {
        const entries = visible.value.filter(
            (entry) => entry.date <= day && entry.endDate >= day,
        );
        result.push({
            day,
            entries,
            // Weekly lessons are in the day's list; the grid keeps the rest readable.
            chips: entries.filter((entry) => entry.kind !== 'lesson'),
            lessons: entries.filter((entry) => entry.kind === 'lesson').length,
            holiday: entries.some((entry) => entry.kind === 'holiday'),
            inMonth: day.startsWith(props.month),
        });
    }

    return result;
});

const selectedEntries = computed(
    () =>
        days.value.find((day) => day.day === selectedDay.value)?.entries ?? [],
);
const monthEntries = computed(() =>
    visible.value.filter(
        (entry) =>
            entry.kind !== 'lesson' &&
            entry.date.slice(0, 7) <= props.month &&
            entry.endDate.slice(0, 7) >= props.month,
    ),
);

function visit(month: string, courseId = props.courseId): void {
    router.get(
        calendar.url({
            query: { bulan: month, kelas: courseId ?? undefined },
        }),
        {},
        { preserveState: true, preserveScroll: true },
    );
}

function move(months: number): void {
    const date = new Date(`${props.month}-01T00:00:00Z`);
    date.setUTCMonth(date.getUTCMonth() + months);
    visit(date.toISOString().slice(0, 7));
}

function toggle(key: string): void {
    hidden.value = hidden.value.includes(key)
        ? hidden.value.filter((entry) => entry !== key)
        : [...hidden.value, key];
}

function pickCourse(event: Event): void {
    visit(
        props.month,
        Number((event.target as HTMLSelectElement).value) || null,
    );
}

function remove(entry: CalendarEntry): void {
    if (entry.event && confirm(`Hapus acara "${entry.title}"?`)) {
        router.delete(CalendarEventController.destroy.url(entry.event.id), {
            preserveScroll: true,
        });
    }
}

const MAX_CHIPS = 3;
</script>

<template>
    <Head title="Kalender" />

    <div class="grid w-full gap-4 p-4 sm:p-6">
        <header class="flex flex-wrap items-center gap-2">
            <h1
                class="mr-2 min-w-48 text-2xl font-semibold"
                data-test="calendar-title"
            >
                {{
                    formatDay(`${month}-01`, { month: 'long', year: 'numeric' })
                }}
            </h1>
            <Button
                variant="outline"
                size="icon"
                aria-label="Bulan sebelumnya"
                data-test="previous-month"
                @click="move(-1)"
            >
                <ChevronLeft />
            </Button>
            <Button
                variant="outline"
                size="icon"
                aria-label="Bulan berikutnya"
                data-test="next-month"
                @click="move(1)"
            >
                <ChevronRight />
            </Button>
            <Button variant="outline" @click="visit(today.slice(0, 7))"
                >Hari ini</Button
            >

            <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
                <select
                    :value="courseId ?? ''"
                    aria-label="Kelas"
                    class="h-9 max-w-56 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                    data-test="calendar-course"
                    @change="pickCourse"
                >
                    <option value="">Semua kelas</option>
                    <option
                        v-for="course in courses"
                        :key="course.id"
                        :value="course.id"
                    >
                        {{ course.name }}
                    </option>
                </select>
                <div class="flex rounded-md border p-0.5 text-sm">
                    <button
                        v-for="option in [
                            { key: 'month', label: 'Bulan' },
                            { key: 'list', label: 'Daftar' },
                        ] as const"
                        :key="option.key"
                        type="button"
                        class="rounded px-3 py-1"
                        :class="
                            view === option.key
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="view === option.key"
                        :data-test="`view-${option.key}`"
                        @click="view = option.key"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>
        </header>

        <div class="flex flex-wrap gap-2">
            <button
                v-for="filter in FILTERS.filter(
                    (option) => view === 'month' || option.key !== 'lessons',
                )"
                :key="filter.key"
                type="button"
                class="rounded-full border px-3 py-1 text-xs"
                :class="
                    hidden.includes(filter.key)
                        ? 'text-muted-foreground line-through opacity-60'
                        : 'border-primary/40 bg-primary/10 font-medium text-foreground'
                "
                :aria-pressed="!hidden.includes(filter.key)"
                @click="toggle(filter.key)"
            >
                {{ filter.label }}
            </button>
        </div>

        <section
            v-if="view === 'list'"
            class="mx-auto w-full max-w-3xl rounded-2xl border p-4"
        >
            <p
                v-if="monthEntries.length === 0"
                class="p-6 text-center text-sm text-muted-foreground"
            >
                Tidak ada apa pun di bulan ini.
            </p>
            <AgendaList
                :entries="monthEntries"
                grouped
                editable
                @edit="openEvent({ entry: $event })"
                @remove="remove"
            />
        </section>

        <div v-else class="grid gap-4 xl:grid-cols-[1fr_20rem]">
            <div class="overflow-hidden rounded-2xl border">
                <div
                    class="grid grid-cols-7 border-b bg-muted/40 text-center text-xs font-medium text-muted-foreground"
                >
                    <span
                        v-for="name in [
                            'Sen',
                            'Sel',
                            'Rab',
                            'Kam',
                            'Jum',
                            'Sab',
                            'Min',
                        ]"
                        :key="name"
                        class="py-2"
                        :class="{ 'text-red-600': name === 'Min' }"
                        >{{ name }}</span
                    >
                </div>
                <div class="grid grid-cols-7">
                    <button
                        v-for="(cell, index) in days"
                        :key="cell.day"
                        type="button"
                        class="flex min-h-16 min-w-0 flex-col items-stretch gap-1 border-b p-1 text-left align-top hover:bg-accent/60 sm:min-h-28 sm:p-1.5"
                        :class="[
                            index % 7 !== 6 && 'border-r',
                            !cell.inMonth && 'bg-muted/30',
                            cell.holiday && 'bg-red-50 dark:bg-red-950/30',
                            selectedDay === cell.day &&
                                'ring-2 ring-primary ring-inset',
                        ]"
                        :aria-label="`${formatDay(cell.day)}, ${cell.entries.length} agenda`"
                        :data-day="cell.day"
                        @click="selectedDay = cell.day"
                    >
                        <span class="flex items-center justify-between">
                            <span
                                class="flex size-6 items-center justify-center rounded-full text-xs"
                                :class="[
                                    cell.day === today
                                        ? 'bg-primary font-semibold text-primary-foreground'
                                        : cell.holiday || index % 7 === 6
                                          ? 'text-red-600'
                                          : '',
                                    !cell.inMonth && 'opacity-50',
                                ]"
                                >{{ Number(cell.day.slice(8)) }}</span
                            >
                            <span
                                v-if="cell.lessons > 0"
                                class="hidden text-[10px] text-muted-foreground sm:inline"
                                >{{ cell.lessons }} pelajaran</span
                            >
                        </span>
                        <!-- Phones: dots; larger screens: titles. -->
                        <span class="flex flex-wrap gap-0.5 sm:hidden">
                            <span
                                v-for="entry in cell.chips.slice(0, 5)"
                                :key="entry.key"
                                :class="[
                                    LOOKS[entry.kind].dot,
                                    'size-1.5 rounded-full',
                                ]"
                            />
                        </span>
                        <span
                            v-for="entry in cell.chips.slice(0, MAX_CHIPS)"
                            :key="entry.key"
                            class="hidden truncate rounded px-1.5 py-0.5 text-[11px] leading-4 sm:block"
                            :class="[
                                LOOKS[entry.kind].chip,
                                entry.state === 'done' &&
                                    'line-through opacity-60',
                                entry.state === 'overdue' &&
                                    'ring-1 ring-destructive ring-inset',
                            ]"
                            :title="entry.title"
                            >{{ entry.title }}</span
                        >
                        <span
                            v-if="cell.chips.length > MAX_CHIPS"
                            class="hidden px-1.5 text-[11px] text-muted-foreground sm:block"
                            >+{{ cell.chips.length - MAX_CHIPS }} lagi</span
                        >
                    </button>
                </div>
            </div>

            <aside
                class="grid content-start gap-3 rounded-2xl border p-4"
                data-test="day-panel"
            >
                <div class="flex items-start justify-between gap-2">
                    <h2 class="font-medium">{{ formatDay(selectedDay) }}</h2>
                    <Button
                        v-if="canAdd"
                        size="sm"
                        variant="outline"
                        data-test="add-event"
                        @click="openEvent({ date: selectedDay })"
                    >
                        <Plus /> Acara
                    </Button>
                </div>
                <p
                    v-if="selectedEntries.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Tidak ada agenda di hari ini.
                </p>
                <AgendaList
                    :entries="selectedEntries"
                    editable
                    @edit="openEvent({ entry: $event })"
                    @remove="remove"
                />
            </aside>
        </div>
    </div>
</template>
