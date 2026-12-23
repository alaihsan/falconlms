<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CalendarCheck2,
    Check,
    CheckCheck,
    Copy,
    Download,
    KeyRound,
    Lock,
    Plus,
    Save,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AttendanceController from '@/actions/App/Http/Controllers/Addons/AttendanceController';
import CourseHeader from '@/components/content/CourseHeader.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import type { CourseHeader as CourseHeaderType } from '@/types';

type AttendanceStatus = 'present' | 'sick' | 'excused' | 'absent';

type SessionRecord = {
    status: AttendanceStatus;
    note: string | null;
    checkedInAt: string | null;
};

type AttendanceSessionItem = {
    id: number;
    title: string;
    date: string;
    notes: string | null;
    codeActive: boolean;
    code: string | null;
    codeExpiresAt: string | null;
    counts: Record<AttendanceStatus, number>;
    records: Record<string, SessionRecord>;
    myStatus: AttendanceStatus | null;
    myNote: string | null;
    myCheckedInAt: string | null;
};

type StudentRow = {
    id: number;
    name: string;
    username: string;
};

type RecapRow = {
    id: number;
    name: string;
    username: string;
    totalSessions: number;
    present: number;
    sick: number;
    excused: number;
    absent: number;
    rate: number;
};

const props = defineProps<{
    course: CourseHeaderType;
    canManage: boolean;
    sessions: AttendanceSessionItem[];
    students: StudentRow[];
    recap: RecapRow[];
    mySummary: RecapRow | null;
}>();

const showCreate = ref(false);
const activeSessionId = ref<number | null>(props.sessions[0]?.id ?? null);
const savingRecords = ref(false);

const activeSession = computed(
    () =>
        props.sessions.find((s) => s.id === activeSessionId.value) ??
        props.sessions[0] ??
        null,
);

const createForm = useForm({
    title: '',
    date: new Date().toISOString().slice(0, 10),
    notes: '',
    enable_self_checkin: true,
    duration_minutes: 15,
});

// Editable roll-call state for the currently selected session
const draftRecords = reactive<
    Record<number, { status: AttendanceStatus; note: string }>
>({});

function syncDrafts(): void {
    const sess = activeSession.value;

    for (const s of props.students) {
        const existing = sess?.records?.[String(s.id)];
        draftRecords[s.id] = {
            status: existing?.status ?? 'present',
            note: existing?.note ?? '',
        };
    }
}

watch(
    () => [activeSession.value?.id, props.sessions],
    () => {
        if (activeSessionId.value === null && props.sessions.length > 0) {
            activeSessionId.value = props.sessions[0].id;
        }

        syncDrafts();
    },
    { immediate: true, deep: true },
);

const checkInCodes = reactive<Record<number, string>>({});
const checkInForm = useForm({ code: '' });

const statusMeta: Record<
    AttendanceStatus,
    { label: string; short: string; activeClass: string; badgeClass: string }
> = {
    present: {
        label: 'Hadir',
        short: 'H',
        activeClass: 'border-emerald-600 bg-emerald-500 text-white',
        badgeClass:
            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    },
    sick: {
        label: 'Sakit',
        short: 'S',
        activeClass: 'border-amber-500 bg-amber-400 text-amber-950',
        badgeClass:
            'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-300',
    },
    excused: {
        label: 'Izin',
        short: 'I',
        activeClass: 'border-sky-600 bg-sky-500 text-white',
        badgeClass: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    },
    absent: {
        label: 'Alpa',
        short: 'A',
        activeClass: 'border-rose-600 bg-rose-500 text-white',
        badgeClass:
            'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
    },
};

const statusOrder: AttendanceStatus[] = [
    'present',
    'sick',
    'excused',
    'absent',
];

const activeCheckInSessions = computed(() =>
    props.sessions.filter((s) => s.codeActive && s.myStatus !== 'present'),
);

function submitCreate(): void {
    createForm.post(AttendanceController.store.url(props.course.id), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset('title', 'notes');
            showCreate.value = false;
        },
    });
}

function markAllPresent(sessionId: number): void {
    router.post(
        AttendanceController.markAllPresent.url(sessionId),
        {},
        { preserveScroll: true },
    );
}

function saveRollCall(): void {
    if (!activeSession.value) {
        return;
    }

    savingRecords.value = true;
    const payload = props.students.map((s) => ({
        student_id: s.id,
        status: draftRecords[s.id]?.status ?? 'present',
        note: draftRecords[s.id]?.note ?? '',
    }));

    router.put(
        AttendanceController.updateRecords.url(activeSession.value.id),
        { records: payload },
        {
            preserveScroll: true,
            onFinish: () => {
                savingRecords.value = false;
            },
        },
    );
}

function toggleCode(session: AttendanceSessionItem, open: boolean): void {
    router.post(
        AttendanceController.toggleCode.url(session.id),
        { open, duration_minutes: 15 },
        { preserveScroll: true },
    );
}

function destroySession(session: AttendanceSessionItem): void {
    if (!confirm(`Hapus sesi presensi "${session.title}"?`)) {
        return;
    }

    router.delete(AttendanceController.destroy.url(session.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (activeSessionId.value === session.id) {
                activeSessionId.value = null;
            }
        },
    });
}

function submitCheckIn(sessionId: number): void {
    checkInForm.code = (checkInCodes[sessionId] ?? '').trim().toUpperCase();
    checkInForm.post(AttendanceController.checkIn.url(sessionId), {
        preserveScroll: true,
        onSuccess: () => {
            checkInCodes[sessionId] = '';
        },
    });
}

async function copyCode(code: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(code);
        toast.success(`Kode presensi ${code} disalin!`);
    } catch {
        toast.info(`Kode presensi: ${code}`);
    }
}
</script>

<template>
    <Head :title="`Presensi — ${course.name}`" />

    <CourseHeader :course="course" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-6 p-6"
        data-test="attendance-page"
    >
        <!-- Hero Banner -->
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-emerald-300 bg-gradient-to-r from-emerald-50 via-white to-sky-50 p-5 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-background dark:to-sky-950/40"
        >
            <div class="flex items-start gap-3.5">
                <span
                    class="flex size-12 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 text-white"
                >
                    <CalendarCheck2 class="size-6" />
                </span>
                <div>
                    <h2 class="text-xl font-extrabold tracking-tight">
                        Presensi &amp; Absensi Kelas
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Catat kehadiran per pertemuan, buka kode presensi
                        mandiri di kelas, dan pantau persentase kehadiran siswa.
                    </p>
                </div>
            </div>

            <div v-if="canManage" class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="open-create-attendance"
                    @click="showCreate = !showCreate"
                >
                    <Plus class="size-4" />
                    {{ showCreate ? 'Tutup Form' : 'Buat Pertemuan' }}
                </button>
                <a
                    :href="`${AttendanceController.export.url(course.id)}?format=csv`"
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-3.5 py-2 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                    data-test="export-attendance-csv"
                >
                    <Download class="size-3.5" /> CSV
                </a>
                <a
                    :href="`${AttendanceController.export.url(course.id)}?format=xlsx`"
                    class="inline-flex items-center gap-1.5 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-3.5 py-2 text-xs font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2"
                    data-test="export-attendance-xlsx"
                >
                    <Download class="size-3.5" /> Excel (.xlsx)
                </a>
            </div>
        </header>

        <!-- TEACHER VIEW -->
        <template v-if="canManage">
            <!-- Create Session Form -->
            <form
                v-if="showCreate"
                class="grid gap-4 rounded-3xl border-2 border-b-4 border-sky-300 bg-background p-5 dark:border-sky-900"
                data-test="create-attendance-form"
                @submit.prevent="submitCreate"
            >
                <h3 class="text-base font-extrabold">
                    Buat Sesi Pertemuan Baru
                </h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="att_title">Nama Pertemuan</Label>
                        <Input
                            id="att_title"
                            v-model="createForm.title"
                            required
                            placeholder="Contoh: Pertemuan 5 — Persamaan Linear"
                            data-test="attendance-title"
                        />
                        <InputError :message="createForm.errors.title" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="att_date">Tanggal</Label>
                        <Input
                            id="att_date"
                            v-model="createForm.date"
                            type="date"
                            required
                            data-test="attendance-date"
                        />
                        <InputError :message="createForm.errors.date" />
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-sky-50/50 p-3.5 dark:bg-sky-950/20"
                >
                    <label
                        class="flex cursor-pointer items-center gap-2 text-xs font-extrabold"
                    >
                        <input
                            v-model="createForm.enable_self_checkin"
                            type="checkbox"
                            class="size-4 accent-emerald-500"
                        />
                        Aktifkan Kode Presensi Mandiri (siswa isi sendiri)
                    </label>
                    <div
                        v-if="createForm.enable_self_checkin"
                        class="flex items-center gap-2 text-xs"
                    >
                        <Label for="att_dur">Berlaku (menit):</Label>
                        <Input
                            id="att_dur"
                            v-model.number="createForm.duration_minutes"
                            type="number"
                            min="5"
                            max="240"
                            class="h-8 w-20"
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-5 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                        data-test="submit-attendance-session"
                    >
                        <Spinner v-if="createForm.processing" />
                        <Check v-else class="size-4" />
                        Simpan Pertemuan
                    </button>
                </div>
            </form>

            <!-- Empty state -->
            <div
                v-if="sessions.length === 0"
                class="rounded-2xl border-2 border-dashed p-10 text-center text-sm text-muted-foreground"
            >
                Belum ada sesi presensi di kelas ini. Klik
                <strong>Buat Pertemuan</strong> di atas untuk mulai mencatat
                kehadiran.
            </div>

            <!-- Sessions + Roll-Call Workspace -->
            <div v-else class="grid gap-6 lg:grid-cols-[18rem_1fr]">
                <!-- Left: Sessions list -->
                <aside class="grid content-start gap-2">
                    <p
                        class="text-xs font-extrabold tracking-wide text-muted-foreground uppercase"
                    >
                        Daftar Pertemuan ({{ sessions.length }})
                    </p>
                    <button
                        v-for="s in sessions"
                        :key="s.id"
                        type="button"
                        class="grid cursor-pointer gap-1 rounded-2xl border-2 border-b-4 p-3.5 text-left transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            activeSession?.id === s.id
                                ? 'border-emerald-500 bg-emerald-50 dark:border-emerald-600 dark:bg-emerald-950/40'
                                : 'border-border bg-background hover:bg-muted/30'
                        "
                        @click="activeSessionId = s.id"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-sm font-extrabold">{{
                                s.title
                            }}</span>
                            <span
                                v-if="s.codeActive"
                                class="shrink-0 rounded-full bg-emerald-500 px-2 py-0.5 text-[10px] font-extrabold text-white"
                            >
                                KODE AKTIF
                            </span>
                        </div>
                        <span class="text-xs text-muted-foreground">{{
                            s.date
                        }}</span>
                        <div class="mt-1 flex gap-1.5 text-[11px] font-bold">
                            <span class="text-emerald-600"
                                >H:{{ s.counts.present }}</span
                            >
                            <span class="text-amber-600"
                                >S:{{ s.counts.sick }}</span
                            >
                            <span class="text-sky-600"
                                >I:{{ s.counts.excused }}</span
                            >
                            <span class="text-rose-600"
                                >A:{{ s.counts.absent }}</span
                            >
                        </div>
                    </button>
                </aside>

                <!-- Right: Active Session Roll-Call -->
                <section
                    v-if="activeSession"
                    class="grid content-start gap-4 rounded-3xl border-2 border-b-4 border-border bg-background p-5"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3 border-b pb-4"
                    >
                        <div>
                            <h3 class="text-lg font-extrabold">
                                {{ activeSession.title }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Tanggal {{ activeSession.date }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-3 py-1.5 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                                data-test="mark-all-present"
                                @click="markAllPresent(activeSession.id)"
                            >
                                <CheckCheck class="size-3.5" />
                                Tandai Semua Hadir
                            </button>
                            <button
                                type="button"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-xl border-2 border-border px-2.5 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50"
                                @click="destroySession(activeSession)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </div>
                    </div>

                    <!-- Self Check-in Code Card -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 p-4"
                        :class="
                            activeSession.codeActive
                                ? 'border-sky-400 bg-sky-50/70 dark:border-sky-800 dark:bg-sky-950/30'
                                : 'border-dashed border-border bg-muted/20'
                        "
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sky-500 text-white"
                            >
                                <KeyRound class="size-5" />
                            </span>
                            <div>
                                <p class="text-xs font-extrabold">
                                    Kode Presensi Mandiri
                                </p>
                                <p
                                    v-if="
                                        activeSession.codeActive &&
                                        activeSession.code
                                    "
                                    class="flex items-center gap-2"
                                >
                                    <span
                                        class="font-mono text-2xl font-extrabold tracking-widest text-sky-700 dark:text-sky-300"
                                        data-test="attendance-code-value"
                                    >
                                        {{ activeSession.code }}
                                    </span>
                                    <button
                                        type="button"
                                        class="cursor-pointer rounded-lg p-1 text-sky-700 hover:bg-sky-100"
                                        @click="copyCode(activeSession.code)"
                                    >
                                        <Copy class="size-4" />
                                    </button>
                                </p>
                                <p v-else class="text-xs text-muted-foreground">
                                    Tidak aktif. Buka kode agar siswa dapat
                                    absen mandiri.
                                </p>
                            </div>
                        </div>

                        <button
                            v-if="activeSession.codeActive"
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border-2 border-b-4 border-rose-500 bg-rose-500 px-3 py-1.5 text-xs font-extrabold text-white transition-all hover:bg-rose-400 active:translate-y-0.5 active:border-b-2"
                            @click="toggleCode(activeSession, false)"
                        >
                            <Lock class="size-3.5" /> Tutup Kode
                        </button>
                        <button
                            v-else
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border-2 border-b-4 border-sky-600 bg-sky-500 px-3 py-1.5 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                            @click="toggleCode(activeSession, true)"
                        >
                            <KeyRound class="size-3.5" /> Buka Kode (15 mnt)
                        </button>
                    </div>

                    <!-- Student Roster -->
                    <div class="grid gap-2.5">
                        <div
                            v-for="student in students"
                            :key="student.id"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-border p-3"
                            :data-test="`attendance-student-${student.id}`"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-extrabold">
                                    {{ student.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    @{{ student.username }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="st in statusOrder"
                                    :key="st"
                                    type="button"
                                    class="cursor-pointer rounded-xl border-2 border-b-4 px-2.5 py-1 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                                    :class="
                                        draftRecords[student.id]?.status === st
                                            ? statusMeta[st].activeClass
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/40'
                                    "
                                    @click="
                                        draftRecords[student.id].status = st
                                    "
                                >
                                    {{ statusMeta[st].label }}
                                </button>
                                <input
                                    v-model="draftRecords[student.id].note"
                                    type="text"
                                    placeholder="Catatan..."
                                    class="h-8 w-36 rounded-xl border px-2.5 text-xs focus:border-emerald-500 focus:outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            :disabled="savingRecords"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-5 py-2.5 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-50"
                            data-test="save-attendance-records"
                            @click="saveRollCall"
                        >
                            <Spinner v-if="savingRecords" />
                            <Save v-else class="size-4" />
                            Simpan Daftar Hadir
                        </button>
                    </div>
                </section>
            </div>

            <!-- Rekap Matrix Table -->
            <section
                v-if="recap.length > 0"
                class="grid gap-3 rounded-3xl border-2 border-b-4 border-border bg-background p-5"
            >
                <h3 class="flex items-center gap-2 text-base font-extrabold">
                    <Users class="size-5 text-emerald-500" />
                    Rekap Kehadiran Siswa
                </h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b-2 text-muted-foreground">
                                <th class="py-2 pr-4 font-extrabold">Siswa</th>
                                <th
                                    class="px-2 py-2 text-center font-extrabold"
                                >
                                    Hadir
                                </th>
                                <th
                                    class="px-2 py-2 text-center font-extrabold"
                                >
                                    Sakit
                                </th>
                                <th
                                    class="px-2 py-2 text-center font-extrabold"
                                >
                                    Izin
                                </th>
                                <th
                                    class="px-2 py-2 text-center font-extrabold"
                                >
                                    Alpa
                                </th>
                                <th class="py-2 pl-4 font-extrabold">
                                    Kehadiran
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in recap"
                                :key="row.id"
                                class="border-b last:border-0"
                            >
                                <td class="py-2.5 pr-4 font-bold">
                                    {{ row.name }}
                                    <span
                                        class="ml-1 font-normal text-muted-foreground"
                                        >@{{ row.username }}</span
                                    >
                                </td>
                                <td
                                    class="px-2 py-2.5 text-center font-extrabold text-emerald-600"
                                >
                                    {{ row.present }}
                                </td>
                                <td
                                    class="px-2 py-2.5 text-center font-extrabold text-amber-600"
                                >
                                    {{ row.sick }}
                                </td>
                                <td
                                    class="px-2 py-2.5 text-center font-extrabold text-sky-600"
                                >
                                    {{ row.excused }}
                                </td>
                                <td
                                    class="px-2 py-2.5 text-center font-extrabold text-rose-600"
                                >
                                    {{ row.absent }}
                                </td>
                                <td class="py-2.5 pl-4">
                                    <div class="flex items-center gap-2">
                                        <div
                                            class="h-2.5 w-24 overflow-hidden rounded-full bg-muted"
                                        >
                                            <div
                                                class="h-full rounded-full bg-emerald-500"
                                                :style="{
                                                    width: `${row.rate}%`,
                                                }"
                                            />
                                        </div>
                                        <span class="font-extrabold"
                                            >{{ row.rate }}%</span
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <!-- STUDENT VIEW -->
        <template v-else>
            <!-- Active Self Check-In Cards -->
            <section
                v-if="activeCheckInSessions.length > 0"
                class="grid gap-3"
                data-test="student-checkin-section"
            >
                <form
                    v-for="s in activeCheckInSessions"
                    :key="s.id"
                    class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-sky-400 bg-sky-50/70 p-5 dark:border-sky-800 dark:bg-sky-950/30"
                    @submit.prevent="submitCheckIn(s.id)"
                >
                    <div>
                        <span
                            class="rounded-full bg-emerald-500 px-2.5 py-0.5 text-[10px] font-extrabold text-white"
                        >
                            PRESENSI DIBUKA
                        </span>
                        <h3 class="mt-1 text-base font-extrabold">
                            {{ s.title }}
                        </h3>
                        <p class="text-xs text-muted-foreground">
                            Masukkan kode 6 karakter yang ditampilkan guru di
                            kelas.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Input
                            v-model="checkInCodes[s.id]"
                            maxlength="12"
                            placeholder="KODE 6 HURUF"
                            class="w-40 font-mono font-extrabold tracking-widest uppercase"
                            data-test="student-checkin-code"
                        />
                        <button
                            type="submit"
                            :disabled="checkInForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                            data-test="student-checkin-submit"
                        >
                            <Check class="size-4" /> Hadir Sekarang
                        </button>
                    </div>
                    <InputError
                        v-if="checkInForm.errors.code"
                        :message="checkInForm.errors.code"
                        class="w-full"
                    />
                </form>
            </section>

            <!-- Personal Summary Cards -->
            <section
                v-if="mySummary"
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
            >
                <div
                    class="rounded-2xl border-2 border-b-4 border-emerald-300 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30"
                >
                    <p class="text-xs font-extrabold text-emerald-700">Hadir</p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ mySummary.present }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border-2 border-b-4 border-amber-300 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/30"
                >
                    <p class="text-xs font-extrabold text-amber-700">Sakit</p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ mySummary.sick }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border-2 border-b-4 border-sky-300 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30"
                >
                    <p class="text-xs font-extrabold text-sky-700">Izin</p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ mySummary.excused }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border-2 border-b-4 border-rose-300 bg-rose-50/70 p-4 dark:border-rose-900 dark:bg-rose-950/30"
                >
                    <p class="text-xs font-extrabold text-rose-700">Alpa</p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ mySummary.absent }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border-2 border-b-4 border-violet-300 bg-violet-50/70 p-4 dark:border-violet-900 dark:bg-violet-950/30"
                >
                    <p class="text-xs font-extrabold text-violet-700">
                        Persentase
                    </p>
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ mySummary.rate }}%
                    </p>
                </div>
            </section>

            <!-- History List -->
            <section
                class="grid gap-3 rounded-3xl border-2 border-b-4 border-border bg-background p-5"
            >
                <h3 class="text-base font-extrabold">Riwayat Presensi Saya</h3>
                <p
                    v-if="sessions.length === 0"
                    class="py-6 text-center text-xs text-muted-foreground"
                >
                    Belum ada pertemuan yang dicatat oleh guru.
                </p>
                <ul v-else class="grid gap-2">
                    <li
                        v-for="s in sessions"
                        :key="s.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-2 border-border px-4 py-3 text-xs"
                    >
                        <div>
                            <p class="font-extrabold text-foreground">
                                {{ s.title }}
                            </p>
                            <p class="text-muted-foreground">
                                {{ s.date }}
                                <template v-if="s.myCheckedInAt">
                                    · Tercatat
                                    {{ formatDateTime(s.myCheckedInAt) }}
                                </template>
                                <template v-if="s.myNote">
                                    · {{ s.myNote }}
                                </template>
                            </p>
                        </div>
                        <span
                            v-if="s.myStatus"
                            class="rounded-xl px-3 py-1 font-extrabold"
                            :class="statusMeta[s.myStatus].badgeClass"
                        >
                            {{ statusMeta[s.myStatus].label }}
                        </span>
                        <span
                            v-else
                            class="rounded-xl bg-muted px-3 py-1 font-bold text-muted-foreground"
                        >
                            Belum dicatat
                        </span>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
