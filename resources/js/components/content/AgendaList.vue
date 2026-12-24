<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CheckCircle2, Pencil, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { LOOKS } from '@/lib/calendar';
import { formatDay } from '@/lib/format';
import { calendar } from '@/routes';
import type { CalendarEntry } from '@/types';

const props = defineProps<{
    entries: CalendarEntry[];
    /** Group by day under a heading. */
    grouped?: boolean;
    today?: string;
    hideCourse?: boolean;
    editable?: boolean;
}>();

defineEmits<{ edit: [entry: CalendarEntry]; remove: [entry: CalendarEntry] }>();

const groups = computed(() => {
    if (!props.grouped) {
        return [{ day: '', entries: props.entries }];
    }

    const days = new Map<string, CalendarEntry[]>();

    for (const entry of props.entries) {
        // Something that started earlier and still runs is shown under today.
        const day =
            props.today &&
            entry.date < props.today &&
            entry.endDate >= props.today
                ? props.today
                : entry.date;
        days.set(day, [...(days.get(day) ?? []), entry]);
    }

    return [...days]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([day, entries]) => ({ day, entries }));
});

function when(entry: CalendarEntry): string {
    const parts = [];

    if (entry.endDate !== entry.date) {
        const short = { day: 'numeric', month: 'short' } as const;
        parts.push(
            `${formatDay(entry.date, short)} – ${formatDay(entry.endDate, short)}`,
        );
    }

    if (entry.time) {
        const time =
            entry.endTime && entry.endTime !== entry.time
                ? `${entry.time}–${entry.endTime}`
                : entry.time;
        parts.push(
            entry.kind === 'assignment' || entry.kind === 'h5p'
                ? `Tenggat ${time}`
                : time,
        );
    }

    return parts.join(', ');
}

function details(entry: CalendarEntry): string {
    return [
        when(entry),
        props.hideCourse || entry.kind === 'lesson' ? null : entry.courseName,
        entry.note,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <div class="grid content-start gap-4">
        <section v-for="group in groups" :key="group.day" class="grid gap-1">
            <h3
                v-if="group.day"
                class="text-xs font-medium text-muted-foreground"
            >
                {{
                    group.day === today
                        ? 'Hari ini'
                        : formatDay(group.day, {
                              weekday: 'long',
                              day: 'numeric',
                              month: 'short',
                          })
                }}
            </h3>
            <div
                v-for="entry in group.entries"
                :key="entry.key"
                class="flex items-center gap-1 rounded-xl hover:bg-accent"
                :data-test="`agenda-${entry.kind}`"
            >
                <component
                    :is="entry.event ? 'div' : Link"
                    :href="
                        entry.event ? undefined : (entry.url ?? calendar.url())
                    "
                    class="flex min-w-0 flex-1 items-center gap-3 px-2 py-2"
                >
                    <span
                        :class="[
                            LOOKS[entry.kind].chip,
                            'flex size-8 shrink-0 items-center justify-center rounded-full',
                        ]"
                    >
                        <component
                            :is="LOOKS[entry.kind].icon"
                            class="size-4"
                        />
                    </span>
                    <span class="min-w-0">
                        <span
                            class="block text-sm font-medium"
                            :class="{
                                'text-muted-foreground line-through':
                                    entry.state === 'done',
                            }"
                            >{{ entry.title }}</span
                        >
                        <span
                            class="block text-xs"
                            :class="
                                entry.state === 'overdue'
                                    ? 'font-medium text-destructive'
                                    : 'text-muted-foreground'
                            "
                            >{{ details(entry) }}</span
                        >
                        <span
                            v-if="entry.event?.description"
                            class="mt-1 block text-xs whitespace-pre-line text-muted-foreground"
                            >{{ entry.event.description }}</span
                        >
                    </span>
                    <CheckCircle2
                        v-if="entry.state === 'done'"
                        class="ml-auto size-4 shrink-0 text-emerald-600"
                    />
                </component>
                <template v-if="editable && entry.event?.canEdit">
                    <button
                        type="button"
                        class="rounded p-1.5 text-muted-foreground hover:bg-background"
                        :aria-label="`Ubah ${entry.title}`"
                        data-test="edit-event"
                        @click="$emit('edit', entry)"
                    >
                        <Pencil class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-1.5 text-muted-foreground hover:bg-background hover:text-destructive"
                        :aria-label="`Hapus ${entry.title}`"
                        data-test="delete-event"
                        @click="$emit('remove', entry)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </template>
            </div>
        </section>
    </div>
</template>
