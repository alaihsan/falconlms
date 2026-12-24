<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { BellRing, Copy, Plus, TriangleAlert, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import CourseController from '@/actions/App/Http/Controllers/Courses/CourseController';
import ManageController from '@/actions/App/Http/Controllers/Courses/ManageController';
import ScheduleController from '@/actions/App/Http/Controllers/Courses/ScheduleController';
import CourseHeader from '@/components/content/CourseHeader.vue';
import ItemIcon from '@/components/content/ItemIcon.vue';
import InputError from '@/components/InputError.vue';
import FormDialog from '@/components/new/FormDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatNumber, isPast } from '@/lib/format';
import { calendar } from '@/routes';
import { recap } from '@/routes/courses';
import { index as submissions } from '@/routes/submissions';
import { show as itemShow } from '@/routes/items';
import type { CourseHeader as Course, CreationContext } from '@/types';

type Task = {
    id: number;
    title: string;
    type: 'assignment' | 'h5p';
    dueAt: string | null;
    done: number;
    total: number;
    toGrade: number;
};

const props = defineProps<{
    course: Course;
    context: CreationContext;
    totals: {
        students: number;
        tasks: number;
        completion: number | null;
        toGrade: number;
        average: number | null;
    };
    attention: { id: number; name: string; reasons: string[] }[];
    tasks: Task[];
    schedules: {
        id: number;
        weekday: number;
        startsAt: string;
        endsAt: string;
        room: string | null;
    }[];
}>();

const WEEKDAYS = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];

const cards = computed(() => [
    { label: 'Siswa', value: props.totals.students },
    {
        label: 'Tugas selesai',
        value:
            props.totals.completion === null
                ? '–'
                : `${props.totals.completion}%`,
    },
    { label: 'Menunggu dinilai', value: props.totals.toGrade },
    {
        label: 'Rata-rata nilai',
        value:
            props.totals.average === null
                ? '–'
                : `${formatNumber(props.totals.average)}%`,
    },
]);

// Work that still needs something first, the latest deadline on top.
const showAll = ref(false);
const openTasks = computed(() =>
    [...props.tasks]
        .filter(
            (task) =>
                showAll.value || task.toGrade > 0 || task.done < task.total,
        )
        .sort((a, b) => (b.dueAt ?? '').localeCompare(a.dueAt ?? '')),
);

const reminding = ref<number | null>(null);

function remind(task: Task): void {
    reminding.value = task.id;
    router.post(
        ManageController.remind.url({ course: props.course.id, item: task.id }),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                reminding.value = null;
            },
        },
    );
}

const lesson = useForm({
    weekday: 1,
    starts_at: '07:30',
    ends_at: '09:00',
    room: '',
});

function addLesson(): void {
    lesson.post(ScheduleController.store.url(props.course.id), {
        preserveScroll: true,
    });
}

function removeLesson(id: number): void {
    router.delete(ScheduleController.destroy.url(id), { preserveScroll: true });
}

const details = useForm({
    name: props.course.name,
    section: props.course.section ?? '',
    subject: props.course.subject ?? '',
});

function saveDetails(): void {
    details.patch(CourseController.update.url(props.course.id), {
        preserveScroll: true,
    });
}

const duplicating = ref(false);
</script>

<template>
    <Head :title="`Kelola ${course.name}`" />

    <CourseHeader :course="course" />

    <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div
                v-for="card in cards"
                :key="card.label"
                class="rounded-2xl border p-4"
            >
                <p class="text-2xl font-semibold">{{ card.value }}</p>
                <p class="text-xs text-muted-foreground">{{ card.label }}</p>
            </div>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="grid gap-6">
                <section class="grid gap-3 rounded-2xl border p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-medium">Perkembangan tugas</h2>
                        <label
                            class="flex items-center gap-2 text-xs text-muted-foreground"
                        >
                            <input v-model="showAll" type="checkbox" />
                            Tampilkan yang tuntas
                        </label>
                    </div>
                    <p
                        v-if="openTasks.length === 0"
                        class="py-4 text-sm text-muted-foreground"
                    >
                        {{
                            tasks.length === 0
                                ? 'Belum ada tugas yang diposting.'
                                : 'Semua tugas sudah tuntas.'
                        }}
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="task in openTasks"
                            :key="task.id"
                            class="flex flex-wrap items-center gap-3 py-3"
                            data-test="manage-task"
                        >
                            <ItemIcon :type="task.type" />
                            <div class="min-w-40 flex-1">
                                <Link
                                    :href="itemShow(task.id)"
                                    class="text-sm font-medium hover:underline"
                                    >{{ task.title }}</Link
                                >
                                <p
                                    class="text-xs"
                                    :class="
                                        isPast(task.dueAt) &&
                                        task.done < task.total
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{
                                        task.dueAt
                                            ? `Tenggat ${formatDateTime(task.dueAt)}`
                                            : 'Tanpa tenggat'
                                    }}
                                    · {{ task.done }} dari
                                    {{ task.total }} selesai
                                </p>
                                <div
                                    class="mt-1.5 h-1.5 max-w-60 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full bg-emerald-500"
                                        :style="{
                                            width: `${task.total ? (task.done / task.total) * 100 : 0}%`,
                                        }"
                                    />
                                </div>
                            </div>
                            <Button
                                v-if="task.toGrade > 0"
                                as-child
                                size="sm"
                                variant="outline"
                            >
                                <Link :href="submissions(task.id)"
                                    >Nilai ({{ task.toGrade }})</Link
                                >
                            </Button>
                            <Button
                                v-if="task.done < task.total"
                                size="sm"
                                variant="outline"
                                :disabled="reminding === task.id"
                                :title="`Kirim notifikasi ke ${task.total - task.done} siswa yang belum`"
                                data-test="remind"
                                @click="remind(task)"
                            >
                                <BellRing /> Ingatkan
                                {{ task.total - task.done }} siswa
                            </Button>
                        </li>
                    </ul>
                </section>

                <section class="grid gap-3 rounded-2xl border p-4">
                    <h2 class="flex items-center gap-2 font-medium">
                        <TriangleAlert class="size-4 text-amber-600" /> Siswa
                        yang perlu perhatian
                    </h2>
                    <p
                        v-if="attention.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Tidak ada. Siswa muncul di sini bila punya 2 tugas atau
                        lebih yang lewat tenggat, rata-rata nilai di bawah 60%,
                        atau kehadiran di bawah 75%.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="student in attention"
                            :key="student.id"
                            class="flex flex-wrap items-center gap-2 py-2.5"
                            data-test="attention"
                        >
                            <Link
                                :href="
                                    recap(course.id, {
                                        query: { siswa: student.id },
                                    })
                                "
                                class="mr-auto text-sm font-medium hover:underline"
                                >{{ student.name }}</Link
                            >
                            <span
                                v-for="reason in student.reasons"
                                :key="reason"
                                class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                >{{ reason }}</span
                            >
                        </li>
                    </ul>
                </section>
            </div>

            <div class="grid gap-6">
                <section class="grid gap-3 rounded-2xl border p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="font-medium">Jadwal pelajaran</h2>
                        <Link
                            :href="calendar({ query: { kelas: course.id } })"
                            class="text-xs text-primary hover:underline"
                            >Lihat kalender</Link
                        >
                    </div>
                    <ul v-if="schedules.length > 0" class="grid gap-1">
                        <li
                            v-for="item in schedules"
                            :key="item.id"
                            class="flex items-center gap-2 text-sm"
                            data-test="schedule"
                        >
                            <span class="w-14 font-medium">{{
                                WEEKDAYS[item.weekday - 1]
                            }}</span>
                            <span class="tabular-nums"
                                >{{ item.startsAt }}–{{ item.endsAt }}</span
                            >
                            <span class="truncate text-muted-foreground">{{
                                item.room
                            }}</span>
                            <button
                                type="button"
                                class="ml-auto rounded p-1 text-muted-foreground hover:bg-accent hover:text-destructive"
                                :aria-label="`Hapus jadwal ${WEEKDAYS[item.weekday - 1]} ${item.startsAt}`"
                                @click="removeLesson(item.id)"
                            >
                                <X class="size-4" />
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Isi jadwal mingguan agar tampil di kalender guru dan
                        siswa.
                    </p>
                    <form
                        class="grid grid-cols-2 gap-2 border-t pt-3"
                        @submit.prevent="addLesson"
                    >
                        <select
                            v-model="lesson.weekday"
                            aria-label="Hari"
                            class="h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs"
                        >
                            <option
                                v-for="(name, index) in WEEKDAYS"
                                :key="name"
                                :value="index + 1"
                            >
                                {{ name }}
                            </option>
                        </select>
                        <Input
                            v-model="lesson.room"
                            placeholder="Ruang"
                            aria-label="Ruang"
                            maxlength="50"
                        />
                        <Input
                            v-model="lesson.starts_at"
                            type="time"
                            required
                            aria-label="Mulai"
                        />
                        <Input
                            v-model="lesson.ends_at"
                            type="time"
                            required
                            aria-label="Selesai"
                        />
                        <InputError
                            class="col-span-2"
                            :message="
                                lesson.errors.starts_at ||
                                lesson.errors.ends_at ||
                                lesson.errors.room
                            "
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="col-span-2"
                            :disabled="lesson.processing"
                            data-test="add-schedule"
                        >
                            <Plus /> Tambah jadwal
                        </Button>
                    </form>
                </section>

                <section class="grid gap-3 rounded-2xl border p-4">
                    <h2 class="font-medium">Data kelas</h2>
                    <form class="grid gap-3" @submit.prevent="saveDetails">
                        <div class="grid gap-1.5">
                            <Label for="class-name">Nama kelas</Label>
                            <Input
                                id="class-name"
                                v-model="details.name"
                                required
                                maxlength="100"
                            />
                            <InputError :message="details.errors.name" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="class-section">Bagian</Label>
                            <Input
                                id="class-section"
                                v-model="details.section"
                                maxlength="100"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="class-subject">Mata pelajaran</Label>
                            <Input
                                id="class-subject"
                                v-model="details.subject"
                                maxlength="100"
                            />
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="details.processing || !details.isDirty"
                            >Simpan</Button
                        >
                    </form>
                </section>

                <section class="grid gap-2 rounded-2xl border p-4">
                    <h2 class="font-medium">Salin kelas</h2>
                    <p class="text-sm text-muted-foreground">
                        Untuk kelas atau semester lain: topik, materi, tugas,
                        dan jadwal ikut tersalin sebagai draf. Siswa dan nilai
                        tidak ikut.
                    </p>
                    <Button
                        size="sm"
                        variant="outline"
                        data-test="duplicate-course"
                        @click="duplicating = true"
                    >
                        <Copy /> Salin kelas ini
                    </Button>
                </section>
            </div>
        </div>
    </div>

    <FormDialog
        v-model:open="duplicating"
        title="Salin kelas"
        description="Semua materi dan tugas disalin sebagai draf tanpa tenggat."
        :fields="[
            { name: 'name', label: 'Nama kelas baru', required: true },
            { name: 'section', label: 'Bagian (opsional)' },
            { name: 'subject', label: 'Mata pelajaran (opsional)' },
        ]"
        :initial="{
            name: `${course.name} (salinan)`,
            section: course.section ?? '',
            subject: course.subject ?? '',
        }"
        :action="ManageController.duplicate.url(course.id)"
        submit-label="Salin"
    />
</template>
