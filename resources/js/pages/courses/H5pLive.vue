<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    BarChart3,
    Check,
    Cloud,
    Flame,
    Play,
    Plus,
    Radio,
    ShieldCheck,
    Smile,
    Sparkles,
    Trash2,
    Trophy,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import H5pLiveController from '@/actions/App/Http/Controllers/Addons/H5pLiveController';
import H5pStudentAuthoringController from '@/actions/App/Http/Controllers/Addons/H5pStudentAuthoringController';
import CourseHeader from '@/components/content/CourseHeader.vue';
import H5pStudioEditor from '@/components/content/H5pStudioEditor.vue';
import type { StudioPayload } from '@/components/content/H5pStudioEditor.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import type { CourseHeader as CourseHeaderType } from '@/types';

type LiveSessionSummary = {
    id: number;
    title: string;
    mode: 'poll' | 'word_cloud' | 'emoji' | 'chase';
    status: 'lobby' | 'active' | 'ended';
    creator: string | null;
    responsesCount: number;
    createdAt: string | null;
    url: string;
};

type StudentWorkSummary = {
    id: number;
    title: string;
    author: string | null;
    library: string | null;
    createdAt: string | null;
    url: string;
};

const props = defineProps<{
    course: CourseHeaderType;
    canManage: boolean;
    sessions: LiveSessionSummary[];
    studioQuizzes: Array<{ id: number; title: string }>;
    studentWorks: StudentWorkSummary[];
    allowStudentAuthoring: boolean;
    studentAuthoringEnabled: boolean;
}>();

const showLauncher = ref(false);
const showStudentStudio = ref(false);
const chaseSource = ref<'existing' | 'quick'>(
    props.studioQuizzes.length > 0 ? 'existing' : 'quick',
);

const form = useForm({
    title: '',
    mode: 'poll' as 'poll' | 'word_cloud' | 'emoji' | 'chase',
    prompt: '',
    options: ['', ''],
    item_id: props.studioQuizzes[0]?.id ?? (null as number | null),
    questions: [
        {
            question: '',
            options: ['', '', '', ''],
            correctIndex: 0,
        },
    ],
    time_limit: 20,
    profanity_filter: true,
    blocked_words: '',
    start_now: true,
});

const studentStudioPayload = ref<StudioPayload | null>(null);
const studentForm = useForm({
    title: '',
    h5p_studio: '',
});

const modeCards: Array<{
    value: 'poll' | 'word_cloud' | 'emoji' | 'chase';
    label: string;
    desc: string;
    icon: typeof BarChart3;
    activeClass: string;
    badgeClass: string;
}> = [
    {
        value: 'poll',
        label: 'Polling Kelas',
        desc: 'Voting pilihan ganda real-time',
        icon: BarChart3,
        activeClass:
            'border-sky-500 bg-sky-50 dark:border-sky-600 dark:bg-sky-950/40',
        badgeClass: 'bg-sky-500 text-white',
    },
    {
        value: 'word_cloud',
        label: 'Word Cloud',
        desc: 'Awan kata dari jawaban siswa',
        icon: Cloud,
        activeClass:
            'border-violet-500 bg-violet-50 dark:border-violet-600 dark:bg-violet-950/40',
        badgeClass: 'bg-violet-500 text-white',
    },
    {
        value: 'emoji',
        label: 'Emoji Cloud',
        desc: 'Cek suasana & reaksi kelas',
        icon: Smile,
        activeClass:
            'border-amber-500 bg-amber-50 dark:border-amber-600 dark:bg-amber-950/40',
        badgeClass: 'bg-amber-500 text-white',
    },
    {
        value: 'chase',
        label: 'The Chase',
        desc: 'Balapan kuis live + leaderboard',
        icon: Trophy,
        activeClass:
            'border-emerald-500 bg-emerald-50 dark:border-emerald-600 dark:bg-emerald-950/40',
        badgeClass: 'bg-emerald-500 text-white',
    },
];

function modeLabel(mode: LiveSessionSummary['mode']): string {
    return (
        {
            poll: 'Polling',
            word_cloud: 'Word Cloud',
            emoji: 'Emoji Cloud',
            chase: 'The Chase',
        }[mode] ?? mode
    );
}

function submitLive(): void {
    form.transform((data) => ({
        ...data,
        options:
            data.mode === 'poll'
                ? data.options.map((o) => o.trim()).filter((o) => o !== '')
                : undefined,
        item_id:
            data.mode === 'chase' && chaseSource.value === 'existing'
                ? data.item_id
                : undefined,
        questions:
            data.mode === 'chase' && chaseSource.value === 'quick'
                ? data.questions
                : undefined,
    })).post(H5pLiveController.store.url(props.course.id));
}

function submitStudentWork(): void {
    if (!studentStudioPayload.value) {
        return;
    }

    studentForm
        .transform((data) => ({
            ...data,
            h5p_studio: JSON.stringify(studentStudioPayload.value),
        }))
        .post(H5pStudentAuthoringController.store.url(props.course.id));
}
</script>

<template>
    <Head :title="`Live H5P — ${course.name}`" />

    <CourseHeader :course="course" />

    <div
        class="mx-auto grid w-full max-w-5xl gap-6 p-6"
        data-test="h5p-live-hub"
    >
        <!-- Duolingo-style Hero Banner -->
        <section
            class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-emerald-300 bg-gradient-to-r from-emerald-50 via-white to-violet-50 p-5 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-background dark:to-violet-950/40"
        >
            <div class="flex items-start gap-3.5">
                <span
                    class="flex size-12 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 text-white"
                >
                    <Radio class="size-6" />
                </span>
                <div>
                    <h2 class="text-xl font-extrabold tracking-tight">
                        Live Classroom H5P
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Multipoll (Polling, Word Cloud, Emoji Cloud) &amp;
                        balapan kuis live <strong>The Chase</strong> langsung di
                        jaringan LAN sekolah tanpa internet.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="open-live-launcher"
                    @click="showLauncher = !showLauncher"
                >
                    <Plus class="size-4" />
                    {{ showLauncher ? 'Tutup Form' : 'Buat Sesi Live' }}
                </button>

                <button
                    v-if="allowStudentAuthoring"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2"
                    data-test="open-student-studio"
                    @click="showStudentStudio = !showStudentStudio"
                >
                    <Sparkles class="size-4" />
                    {{
                        showStudentStudio
                            ? 'Tutup Studio'
                            : 'Buat Karya H5P Saya'
                    }}
                </button>
            </div>
        </section>

        <!-- Teacher Live Session Launcher -->
        <form
            v-if="canManage && showLauncher"
            class="grid gap-4 rounded-3xl border-2 border-b-4 border-sky-300 bg-background p-5 dark:border-sky-900"
            data-test="live-launcher-form"
            @submit.prevent="submitLive"
        >
            <h3 class="text-base font-extrabold">Luncurkan Sesi Live Baru</h3>

            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                <button
                    v-for="card in modeCards"
                    :key="card.value"
                    type="button"
                    class="flex cursor-pointer flex-col items-start gap-1.5 rounded-2xl border-2 border-b-4 p-3.5 text-left transition-all active:translate-y-0.5 active:border-b-2"
                    :class="
                        form.mode === card.value
                            ? card.activeClass
                            : 'border-border bg-background hover:bg-muted/40'
                    "
                    :data-test="`live-mode-${card.value}`"
                    @click="form.mode = card.value"
                >
                    <span
                        class="flex size-9 items-center justify-center rounded-xl"
                        :class="card.badgeClass"
                    >
                        <component :is="card.icon" class="size-4" />
                    </span>
                    <span class="text-xs font-extrabold">{{ card.label }}</span>
                    <span class="text-[11px] text-muted-foreground">{{
                        card.desc
                    }}</span>
                </button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="live_title">Judul Sesi</Label>
                    <Input
                        id="live_title"
                        v-model="form.title"
                        required
                        placeholder="Contoh: Pemanasan Bab Ekosistem"
                        data-test="live-title"
                    />
                    <InputError :message="form.errors.title" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="live_prompt"
                        >Pertanyaan / Ajakan (opsional)</Label
                    >
                    <Input
                        id="live_prompt"
                        v-model="form.prompt"
                        placeholder="Contoh: Satu kata yang menggambarkan pelajaran hari ini?"
                    />
                </div>
            </div>

            <!-- Poll Options -->
            <div v-if="form.mode === 'poll'" class="grid gap-2">
                <Label>Pilihan Jawaban Polling</Label>
                <div
                    v-for="(_, idx) in form.options"
                    :key="idx"
                    class="flex items-center gap-2"
                >
                    <Input
                        v-model="form.options[idx]"
                        :placeholder="`Pilihan ${idx + 1}`"
                        :data-test="`live-poll-opt-${idx}`"
                    />
                    <button
                        v-if="form.options.length > 2"
                        type="button"
                        class="cursor-pointer rounded-lg p-1.5 text-rose-600 hover:bg-rose-50"
                        @click="form.options.splice(idx, 1)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
                <button
                    v-if="form.options.length < 8"
                    type="button"
                    class="inline-flex w-fit cursor-pointer items-center gap-1 rounded-xl border border-dashed border-sky-400 px-3 py-1 text-xs font-bold text-sky-700"
                    @click="form.options.push('')"
                >
                    <Plus class="size-3.5" /> Tambah Pilihan
                </button>
                <InputError :message="form.errors.options" />
            </div>

            <!-- Word Cloud Profanity Filter -->
            <div
                v-if="form.mode === 'word_cloud'"
                class="grid gap-2 rounded-2xl border bg-violet-50/40 p-3.5 dark:bg-violet-950/20"
            >
                <label
                    class="flex cursor-pointer items-center gap-2 text-xs font-bold"
                >
                    <input
                        v-model="form.profanity_filter"
                        type="checkbox"
                        class="size-4 accent-violet-500"
                    />
                    <ShieldCheck class="size-4 text-violet-600" />
                    Aktifkan Filter Kata Tidak Pantas (Profanity Filter)
                </label>
                <Input
                    v-if="form.profanity_filter"
                    v-model="form.blocked_words"
                    placeholder="Kata terlarang tambahan (pisahkan dengan koma, opsional)"
                />
            </div>

            <!-- The Chase Setup -->
            <div
                v-if="form.mode === 'chase'"
                class="grid gap-3 rounded-2xl border bg-emerald-50/40 p-4 dark:bg-emerald-950/20"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <button
                            v-if="studioQuizzes.length > 0"
                            type="button"
                            class="cursor-pointer rounded-xl border-2 px-3 py-1 text-xs font-extrabold"
                            :class="
                                chaseSource === 'existing'
                                    ? 'border-emerald-500 bg-emerald-500 text-white'
                                    : 'border-border bg-background'
                            "
                            @click="chaseSource = 'existing'"
                        >
                            Pakai Kuis H5P Studio
                        </button>
                        <button
                            type="button"
                            class="cursor-pointer rounded-xl border-2 px-3 py-1 text-xs font-extrabold"
                            :class="
                                chaseSource === 'quick'
                                    ? 'border-emerald-500 bg-emerald-500 text-white'
                                    : 'border-border bg-background'
                            "
                            @click="chaseSource = 'quick'"
                        >
                            Tulis Soal Cepat
                        </button>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <Label for="time_limit">Detik/soal:</Label>
                        <Input
                            id="time_limit"
                            v-model.number="form.time_limit"
                            type="number"
                            min="5"
                            max="120"
                            class="h-8 w-20"
                        />
                    </div>
                </div>

                <div
                    v-if="
                        chaseSource === 'existing' && studioQuizzes.length > 0
                    "
                >
                    <select
                        v-model="form.item_id"
                        class="h-9 w-full rounded-xl border-2 border-input bg-background px-3 text-sm font-semibold"
                    >
                        <option
                            v-for="q in studioQuizzes"
                            :key="q.id"
                            :value="q.id"
                        >
                            {{ q.title }}
                        </option>
                    </select>
                </div>

                <div v-else class="grid gap-3">
                    <div
                        v-for="(q, qIdx) in form.questions"
                        :key="qIdx"
                        class="grid gap-2 rounded-xl border bg-background p-3"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-extrabold"
                                >Soal #{{ qIdx + 1 }}</span
                            >
                            <button
                                v-if="form.questions.length > 1"
                                type="button"
                                class="cursor-pointer text-rose-600"
                                @click="form.questions.splice(qIdx, 1)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </div>
                        <Input
                            v-model="q.question"
                            placeholder="Tulis pertanyaan kuis live..."
                        />
                        <div class="grid gap-1.5 sm:grid-cols-2">
                            <div
                                v-for="(_, oIdx) in q.options"
                                :key="oIdx"
                                class="flex items-center gap-1.5"
                            >
                                <button
                                    type="button"
                                    class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border-2"
                                    :class="
                                        q.correctIndex === oIdx
                                            ? 'border-emerald-600 bg-emerald-500 text-white'
                                            : 'border-border bg-muted/40'
                                    "
                                    @click="q.correctIndex = oIdx"
                                >
                                    <Check class="size-3.5" />
                                </button>
                                <Input
                                    v-model="q.options[oIdx]"
                                    :placeholder="`Opsi ${String.fromCharCode(65 + oIdx)}`"
                                />
                            </div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="inline-flex w-fit cursor-pointer items-center gap-1 rounded-xl border border-dashed border-emerald-500 px-3 py-1 text-xs font-bold text-emerald-700"
                        @click="
                            form.questions.push({
                                question: '',
                                options: ['', '', '', ''],
                                correctIndex: 0,
                            })
                        "
                    >
                        <Plus class="size-3.5" /> Tambah Soal
                    </button>
                </div>
                <InputError :message="form.errors.questions" />
            </div>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-5 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-50"
                    data-test="launch-live-btn"
                >
                    <Spinner v-if="form.processing" />
                    <Play v-else class="size-4" />
                    Mulai Sesi Live Sekarang
                </button>
            </div>
        </form>

        <!-- Student Authoring Drawer (when enabled by Admin) -->
        <form
            v-if="allowStudentAuthoring && showStudentStudio"
            class="grid gap-4 rounded-3xl border-2 border-b-4 border-violet-300 bg-background p-5 dark:border-violet-900"
            data-test="student-authoring-form"
            @submit.prevent="submitStudentWork"
        >
            <div>
                <h3 class="text-base font-extrabold">
                    Buat Karya Interaktif H5P Saya
                </h3>
                <p class="text-xs text-muted-foreground">
                    Karya siswa berstatus <strong>Protected</strong> (khusus
                    kelas ini) dan tidak memengaruhi Buku Nilai.
                </p>
            </div>
            <div class="grid gap-1.5">
                <Label for="student_h5p_title">Judul Karya</Label>
                <Input
                    id="student_h5p_title"
                    v-model="studentForm.title"
                    required
                    placeholder="Contoh: Kartu Belajar Kosakata Biologi"
                />
                <InputError :message="studentForm.errors.title" />
            </div>
            <H5pStudioEditor
                @change="(payload) => (studentStudioPayload = payload)"
            />
            <InputError :message="studentForm.errors.h5p_studio" />
            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="studentForm.processing"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-5 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2"
                >
                    <Spinner v-if="studentForm.processing" />
                    <Sparkles v-else class="size-4" />
                    Terbitkan Karya H5P
                </button>
            </div>
        </form>

        <!-- Sessions List -->
        <section class="grid gap-3">
            <h3 class="text-base font-extrabold">Daftar Sesi Live</h3>
            <div
                v-if="sessions.length === 0"
                class="rounded-2xl border-2 border-dashed p-10 text-center text-sm text-muted-foreground"
            >
                Belum ada sesi Live H5P di kelas ini.
                <template v-if="canManage">
                    Klik <strong>Buat Sesi Live</strong> di atas untuk memulai
                    Polling, Word Cloud, Emoji Cloud, atau The Chase!
                </template>
            </div>

            <div v-else class="grid gap-3 sm:grid-cols-2">
                <Link
                    v-for="s in sessions"
                    :key="s.id"
                    :href="s.url"
                    class="flex flex-col justify-between gap-3 rounded-2xl border-2 border-b-4 p-4 transition-all hover:bg-muted/30 active:translate-y-0.5 active:border-b-2"
                    :class="
                        s.status === 'active'
                            ? 'border-emerald-400 bg-emerald-50/50 dark:border-emerald-800 dark:bg-emerald-950/20'
                            : 'border-border bg-background'
                    "
                    :data-test="`live-session-card-${s.id}`"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="s.status === 'active'"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500 px-2.5 py-0.5 text-[10px] font-extrabold text-white uppercase"
                                >
                                    <Flame class="size-3" />
                                    Live Sekarang
                                </span>
                                <span
                                    v-else-if="s.status === 'lobby'"
                                    class="rounded-full bg-amber-400 px-2.5 py-0.5 text-[10px] font-extrabold text-amber-950 uppercase"
                                >
                                    Menunggu
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-muted px-2.5 py-0.5 text-[10px] font-extrabold text-muted-foreground uppercase"
                                >
                                    Selesai
                                </span>
                                <span
                                    class="rounded-full bg-violet-100 px-2.5 py-0.5 text-[10px] font-extrabold text-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                >
                                    {{ modeLabel(s.mode) }}
                                </span>
                            </div>
                            <p class="mt-1.5 text-base font-extrabold">
                                {{ s.title }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between text-xs text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1 font-bold">
                            <Users class="size-3.5" />
                            {{ s.responsesCount }} respons
                        </span>
                        <span>{{ formatDateTime(s.createdAt) }}</span>
                    </div>
                </Link>
            </div>
        </section>

        <!-- Student Authored H5P Showcase -->
        <section
            v-if="studentWorks.length > 0 || studentAuthoringEnabled"
            class="grid gap-3"
        >
            <h3 class="flex items-center gap-2 text-base font-extrabold">
                <Sparkles class="size-4 text-violet-500" />
                Galeri Karya H5P Siswa
            </h3>
            <p
                v-if="studentWorks.length === 0"
                class="rounded-2xl border-2 border-dashed p-6 text-center text-xs text-muted-foreground"
            >
                Belum ada karya H5P dari siswa di kelas ini.
            </p>
            <div v-else class="grid gap-3 sm:grid-cols-2">
                <Link
                    v-for="work in studentWorks"
                    :key="work.id"
                    :href="work.url"
                    class="flex items-center justify-between gap-3 rounded-2xl border-2 border-b-4 border-violet-200 bg-violet-50/40 p-4 transition-all hover:bg-violet-50 dark:border-violet-900 dark:bg-violet-950/20"
                >
                    <div class="min-w-0">
                        <p class="truncate font-extrabold text-foreground">
                            {{ work.title }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Oleh <strong>{{ work.author }}</strong> ·
                            {{ work.library ?? 'H5P' }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 rounded-xl bg-violet-500 px-2.5 py-1 text-[11px] font-extrabold text-white"
                    >
                        Karya Siswa
                    </span>
                </Link>
            </div>
        </section>
    </div>
</template>
