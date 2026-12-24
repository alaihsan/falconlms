<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, FileDown, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import CourseHeader from '@/components/content/CourseHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { recap } from '@/routes/courses';
import { pdf } from '@/routes/courses/recap';
import type { CourseHeader as Course, CreationContext, TaskRow } from '@/types';

type StudentRow = {
    id: number;
    name: string;
    username: string;
    total: number;
    done: number;
    pending: number;
    overdue: number;
    late: number;
    average: number | null;
    attendanceRate: number | null;
};

const props = defineProps<{
    course: Course;
    context: CreationContext;
    student: { id: number; name: string; username: string } | null;
    // The class list, for teachers.
    students: StudentRow[] | null;
    hasAttendance?: boolean;
    // One student's tasks.
    rows?: TaskRow[];
    summary?: {
        total: number;
        done: number;
        pending: number;
        overdue: number;
        average: number | null;
    };
    grades?: {
        id: number;
        title: string;
        categoryLabel: string;
        maxPoints: number;
        date: string | null;
        score: number | null;
        note: string | null;
    }[];
    attendance?: {
        totalSessions: number;
        present: number;
        sick: number;
        excused: number;
        absent: number;
    } | null;
}>();

type Filter = 'all' | 'pending' | 'overdue' | 'done';

const filter = ref<Filter>('all');
const search = ref('');

const cards = computed(() =>
    props.summary
        ? ([
              { key: 'all', label: 'Semua tugas', value: props.summary.total },
              {
                  key: 'done',
                  label: 'Sudah dikerjakan',
                  value: props.summary.done,
              },
              {
                  key: 'pending',
                  label: 'Belum dikerjakan',
                  value: props.summary.pending,
              },
              {
                  key: 'overdue',
                  label: 'Lewat tenggat',
                  value: props.summary.overdue,
              },
          ] as { key: Filter; label: string; value: number }[])
        : [],
);

const matches = (text: string): boolean =>
    text.toLowerCase().includes(search.value.trim().toLowerCase());

const visibleRows = computed(() =>
    (props.rows ?? []).filter(
        (row) =>
            (filter.value === 'all' ||
                (filter.value === 'done' && row.done) ||
                (filter.value === 'pending' && !row.done) ||
                (filter.value === 'overdue' && row.overdue)) &&
            matches(`${row.title} ${row.topic ?? ''}`),
    ),
);

const visibleStudents = computed(() =>
    (props.students ?? []).filter((student) =>
        matches(`${student.name} ${student.username}`),
    ),
);

const pdfUrl = computed(() =>
    pdf.url(props.course.id, {
        query: {
            siswa: props.course.canManage ? props.student?.id : undefined,
            status:
                props.student && filter.value !== 'all'
                    ? filter.value
                    : undefined,
        },
    }),
);

function statusClass(row: TaskRow): string {
    if (row.done) {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';
    }

    return row.overdue
        ? 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300'
        : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200';
}
</script>

<template>
    <Head :title="`Rekap ${course.name}`" />

    <CourseHeader :course="course" />

    <div class="mx-auto grid w-full max-w-6xl gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-center gap-3">
            <Link
                v-if="student && course.canManage"
                :href="recap(course.id)"
                class="rounded-full p-2 hover:bg-accent"
                aria-label="Kembali ke daftar siswa"
            >
                <ArrowLeft class="size-5" />
            </Link>
            <div class="min-w-0">
                <h2 class="text-lg font-medium">
                    {{
                        student
                            ? course.canManage
                                ? student.name
                                : 'Rekap tugas saya'
                            : 'Rekap tugas per siswa'
                    }}
                </h2>
                <p
                    v-if="student && course.canManage"
                    class="text-sm text-muted-foreground"
                >
                    {{ student.username }}
                </p>
            </div>
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        class="w-48 pl-9"
                        :placeholder="student ? 'Cari tugas' : 'Cari siswa'"
                        :aria-label="student ? 'Cari tugas' : 'Cari siswa'"
                    />
                </div>
                <!-- Plain links: the browser saves the file. -->
                <Button
                    v-if="students && students.length > 0"
                    as-child
                    variant="outline"
                >
                    <a
                        :href="pdf.url(course.id, { query: { semua: 1 } })"
                        data-test="recap-pdf-all"
                        ><FileDown /> PDF tiap siswa</a
                    >
                </Button>
                <Button as-child>
                    <a :href="pdfUrl" data-test="recap-pdf"
                        ><FileDown /> Unduh PDF</a
                    >
                </Button>
            </div>
        </div>

        <!-- One student -->
        <template v-if="student && summary">
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <button
                    v-for="card in cards"
                    :key="card.key"
                    type="button"
                    class="rounded-2xl border p-4 text-left hover:bg-accent"
                    :class="{
                        'border-primary bg-primary/5': filter === card.key,
                    }"
                    :aria-pressed="filter === card.key"
                    :data-test="`recap-filter-${card.key}`"
                    @click="filter = card.key"
                >
                    <span class="block text-2xl font-semibold">{{
                        card.value
                    }}</span>
                    <span class="text-xs text-muted-foreground">{{
                        card.label
                    }}</span>
                </button>
            </div>
            <p
                v-if="summary.average !== null || attendance"
                class="flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted-foreground"
            >
                <span v-if="summary.average !== null"
                    >Rata-rata nilai
                    <strong class="text-foreground"
                        >{{ formatNumber(summary.average) }}%</strong
                    ></span
                >
                <span v-if="attendance"
                    >Kehadiran
                    <strong class="text-foreground"
                        >{{ attendance.present }} dari
                        {{ attendance.totalSessions }} pertemuan</strong
                    >
                    (sakit {{ attendance.sick }}, izin {{ attendance.excused }},
                    alpa {{ attendance.absent }})</span
                >
            </p>

            <div class="overflow-x-auto rounded-2xl border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/40 text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Nama tugas</th>
                            <th
                                class="hidden px-4 py-3 font-medium sm:table-cell"
                            >
                                Tenggat
                            </th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Dikumpulkan</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Nilai
                            </th>
                            <th class="min-w-48 px-4 py-3 font-medium">
                                Catatan guru
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="visibleRows.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-10 text-center text-muted-foreground"
                            >
                                {{
                                    summary.total === 0
                                        ? 'Belum ada tugas di kelas ini.'
                                        : 'Tidak ada tugas yang cocok.'
                                }}
                            </td>
                        </tr>
                        <tr
                            v-for="row in visibleRows"
                            :key="row.id"
                            class="align-top hover:bg-accent/50"
                            data-test="recap-row"
                        >
                            <td class="max-w-72 min-w-44 px-4 py-3">
                                <Link
                                    :href="row.url"
                                    class="font-medium hover:underline"
                                    >{{ row.title }}</Link
                                >
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        [row.typeLabel, row.topic]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                                <p
                                    class="mt-1 text-xs sm:hidden"
                                    :class="{
                                        'font-medium text-destructive':
                                            row.overdue,
                                    }"
                                >
                                    {{
                                        row.dueAt
                                            ? `Tenggat ${formatDateTime(row.dueAt)}`
                                            : 'Tanpa tenggat'
                                    }}
                                </p>
                            </td>
                            <td
                                class="hidden px-4 py-3 whitespace-nowrap sm:table-cell"
                                :class="{
                                    'font-medium text-destructive': row.overdue,
                                }"
                            >
                                {{
                                    row.dueAt
                                        ? formatDateTime(row.dueAt)
                                        : 'Tanpa tenggat'
                                }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    :class="[
                                        statusClass(row),
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                    ]"
                                    data-test="recap-status"
                                    >{{ row.statusLabel }}</span
                                >
                                <p
                                    v-if="row.timing"
                                    class="mt-1.5 text-xs"
                                    :class="
                                        row.late || row.overdue
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ row.timing }}
                                </p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ formatDateTime(row.doneAt) || '–' }}
                                <p
                                    v-if="row.files > 0 || row.attempts > 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        row.attempts > 0
                                            ? `${row.attempts}× percobaan`
                                            : `${row.files} berkas`
                                    }}
                                </p>
                            </td>
                            <td
                                class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ formatNumber(row.score)
                                }}<span
                                    v-if="row.score !== null && row.maxPoints"
                                    class="text-muted-foreground"
                                    >/{{ row.maxPoints }}</span
                                >
                            </td>
                            <td
                                class="max-w-64 px-4 py-3 text-xs whitespace-pre-line text-muted-foreground"
                            >
                                {{ row.feedback }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <section v-if="grades && grades.length > 0" class="grid gap-2">
                <h3 class="font-medium">Nilai ulangan dan lainnya</h3>
                <div class="overflow-x-auto rounded-2xl border">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="bg-muted/40 text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-3 font-medium">Nama</th>
                                <th class="px-4 py-3 font-medium">Jenis</th>
                                <th class="px-4 py-3 font-medium">Tanggal</th>
                                <th class="px-4 py-3 text-right font-medium">
                                    Nilai
                                </th>
                                <th class="px-4 py-3 font-medium">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="grade in grades" :key="grade.id">
                                <td class="px-4 py-3 font-medium">
                                    {{ grade.title }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ grade.categoryLabel }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{
                                        grade.date
                                            ? formatDay(grade.date, {
                                                  day: 'numeric',
                                                  month: 'short',
                                                  year: 'numeric',
                                              })
                                            : '–'
                                    }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ formatNumber(grade.score)
                                    }}<span
                                        v-if="grade.score !== null"
                                        class="text-muted-foreground"
                                        >/{{ grade.maxPoints }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-xs text-muted-foreground"
                                >
                                    {{ grade.note }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <!-- The whole class -->
        <div v-else class="overflow-x-auto rounded-2xl border">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/40 text-xs text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Siswa</th>
                        <th class="px-4 py-3 font-medium">Selesai</th>
                        <th class="px-4 py-3 text-right font-medium">Belum</th>
                        <th class="px-4 py-3 text-right font-medium">
                            Lewat tenggat
                        </th>
                        <th class="px-4 py-3 text-right font-medium">
                            Terlambat kumpul
                        </th>
                        <th class="px-4 py-3 text-right font-medium">
                            Rata-rata
                        </th>
                        <th
                            v-if="hasAttendance"
                            class="px-4 py-3 text-right font-medium"
                        >
                            Kehadiran
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="visibleStudents.length === 0">
                        <td
                            colspan="7"
                            class="px-4 py-10 text-center text-muted-foreground"
                        >
                            {{
                                students?.length
                                    ? 'Tidak ada siswa yang cocok.'
                                    : 'Belum ada siswa di kelas ini.'
                            }}
                        </td>
                    </tr>
                    <tr
                        v-for="row in visibleStudents"
                        :key="row.id"
                        class="hover:bg-accent/50"
                        data-test="recap-student"
                    >
                        <td class="px-4 py-3">
                            <Link
                                :href="
                                    recap(course.id, {
                                        query: { siswa: row.id },
                                    })
                                "
                                class="font-medium hover:underline"
                                >{{ row.name }}</Link
                            >
                            <p class="text-xs text-muted-foreground">
                                {{ row.username }}
                            </p>
                        </td>
                        <td class="px-4 py-3">
                            <span class="flex items-center gap-2 tabular-nums">
                                <span
                                    class="h-1.5 w-20 overflow-hidden rounded-full bg-muted"
                                >
                                    <span
                                        class="block h-full rounded-full bg-emerald-500"
                                        :style="{
                                            width: `${row.total ? (row.done / row.total) * 100 : 0}%`,
                                        }"
                                    />
                                </span>
                                {{ row.done }}/{{ row.total }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ row.pending }}
                        </td>
                        <td
                            class="px-4 py-3 text-right tabular-nums"
                            :class="{
                                'font-medium text-destructive': row.overdue > 0,
                            }"
                        >
                            {{ row.overdue }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ row.late }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{
                                row.average === null
                                    ? '–'
                                    : `${formatNumber(row.average)}%`
                            }}
                        </td>
                        <td
                            v-if="hasAttendance"
                            class="px-4 py-3 text-right tabular-nums"
                        >
                            {{
                                row.attendanceRate === null
                                    ? '–'
                                    : `${formatNumber(row.attendanceRate)}%`
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
