<script setup lang="ts">
import { Head, Link, router, useForm, usePoll } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BookmarkCheck,
    CheckCircle2,
    Code2,
    Download,
    Flame,
    Layers,
    Puzzle,
    Save,
    Sliders,
    Sparkles,
    Trophy,
    Upload,
    Users,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import AddonController from '@/actions/App/Http/Controllers/Admin/AddonController';
import H5pSettingsController from '@/actions/App/Http/Controllers/Admin/H5pSettingsController';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';

type GlobalSettings = {
    scoring_mode: 'best' | 'first' | 'last' | 'none';
    resume_mode: 'always' | 'never' | 'author_on' | 'author_off';
    allow_download: boolean;
    show_copyright: boolean;
    show_attempts: boolean;
    show_learner_report: boolean;
    allow_student_authoring: boolean;
    custom_css: string;
};

const props = defineProps<{
    settings: GlobalSettings;
    libraries: {
        types: Array<{ name: string; title: string; version: string | null }>;
        progress: {
            running: boolean;
            done: number;
            total: number;
            current: string | null;
            failed: string[];
            error: string | null;
        };
    };
    stats: {
        packages: number;
        attempts: number;
        learners: number;
        topLibraries: Array<{ library: string; count: number }>;
    };
}>();

const form = useForm<GlobalSettings>({
    scoring_mode: props.settings.scoring_mode,
    resume_mode: props.settings.resume_mode,
    allow_download: props.settings.allow_download,
    show_copyright: props.settings.show_copyright,
    show_attempts: props.settings.show_attempts,
    show_learner_report: props.settings.show_learner_report,
    allow_student_authoring: props.settings.allow_student_authoring,
    custom_css: props.settings.custom_css,
});

const scoringOptions: Array<{
    value: GlobalSettings['scoring_mode'];
    label: string;
    desc: string;
}> = [
    {
        value: 'best',
        label: 'Skor Terbaik',
        desc: 'Nilai tertinggi dari semua percobaan masuk ke Buku Nilai.',
    },
    {
        value: 'first',
        label: 'Percobaan Pertama',
        desc: 'Hanya percobaan pertama yang dikunci sebagai nilai resmi.',
    },
    {
        value: 'last',
        label: 'Percobaan Terakhir',
        desc: 'Nilai selalu diperbarui mengikuti percobaan paling baru.',
    },
    {
        value: 'none',
        label: 'Mode Latihan',
        desc: 'Tetap dicatat di laporan, tidak dikirim ke Buku Nilai.',
    },
];

const resumeOptions: Array<{
    value: GlobalSettings['resume_mode'];
    label: string;
    desc: string;
}> = [
    {
        value: 'author_on',
        label: 'Aktif (Guru bisa ubah)',
        desc: 'Default aktif di konten baru, guru tetap bisa menonaktifkan.',
    },
    {
        value: 'author_off',
        label: 'Nonaktif (Guru bisa ubah)',
        desc: 'Default nonaktif, guru dapat mengaktifkan per konten.',
    },
    {
        value: 'always',
        label: 'Selalu Aktif',
        desc: 'Semua konten H5P otomatis menyimpan progres siswa.',
    },
    {
        value: 'never',
        label: 'Selalu Nonaktif',
        desc: 'Content Resume dimatikan secara global di seluruh sekolah.',
    },
];

const installedTypes = computed(
    () => props.libraries.types.filter((type) => type.version !== null).length,
);
const missingTypes = computed(() =>
    props.libraries.types.filter((type) => type.version === null),
);
const percent = computed(() =>
    props.libraries.progress.total > 0
        ? Math.round(
              (props.libraries.progress.done / props.libraries.progress.total) *
                  100,
          )
        : 0,
);

const { start, stop } = usePoll(
    2000,
    { only: ['libraries'] },
    { autoStart: false },
);
watch(
    () => props.libraries.progress.running,
    (running) => (running ? start() : stop()),
    { immediate: true },
);

const uploadForm = useForm({ packages: [] as File[] });

function installLibraries(): void {
    router.post(
        H5pSettingsController.installLibraries.url(),
        {},
        { preserveScroll: true },
    );
}

function uploadLibraries(event: Event): void {
    const input = event.target as HTMLInputElement;
    uploadForm.packages = Array.from(input.files ?? []);
    input.value = '';

    if (uploadForm.packages.length > 0) {
        uploadForm.post(H5pSettingsController.uploadLibraries.url(), {
            preserveScroll: true,
        });
    }
}

function submit(): void {
    form.put(H5pSettingsController.update.url(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Pengaturan Pengaya H5P" />

    <div
        class="mx-auto grid w-full max-w-5xl gap-6 p-6"
        data-test="admin-h5p-settings"
    >
        <!-- Duolingo-style Hero Banner -->
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-b-4 border-violet-300 bg-gradient-to-r from-violet-50 via-white to-emerald-50 p-5 dark:border-violet-900 dark:from-violet-950/40 dark:via-background dark:to-emerald-950/40"
        >
            <div class="flex items-start gap-3.5">
                <Link
                    :href="AddonController.index.url()"
                    class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-2xl border-2 border-b-4 border-border bg-background text-foreground transition-all hover:bg-accent active:translate-y-0.5 active:border-b-2"
                    aria-label="Kembali ke Pengaya"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-violet-500 px-2.5 py-0.5 text-[11px] font-extrabold text-white"
                    >
                        <Puzzle class="size-3" />
                        Pengaya Konten Interaktif H5P
                    </span>
                    <h1
                        class="mt-1 text-2xl font-extrabold tracking-tight text-foreground"
                    >
                        Pengaturan & Statistik H5P
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Atur kebijakan global penilaian, Content Resume, opsi
                        tampilan, dan tema CSS kustom untuk seluruh kelas.
                    </p>
                </div>
            </div>
        </header>

        <!-- 3 Chunky Usage Stat Cards -->
        <section class="grid gap-4 sm:grid-cols-3">
            <div
                class="flex items-center justify-between rounded-2xl border-2 border-b-4 border-violet-300 bg-violet-50/70 p-4 dark:border-violet-900 dark:bg-violet-950/30"
            >
                <div>
                    <p
                        class="text-xs font-extrabold text-violet-800 uppercase dark:text-violet-300"
                    >
                        Paket H5P Aktif
                    </p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">
                        {{ stats.packages }}
                    </p>
                </div>
                <span
                    class="flex size-11 items-center justify-center rounded-2xl bg-violet-500 text-white"
                >
                    <Layers class="size-5" />
                </span>
            </div>

            <div
                class="flex items-center justify-between rounded-2xl border-2 border-b-4 border-emerald-300 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30"
            >
                <div>
                    <p
                        class="text-xs font-extrabold text-emerald-800 uppercase dark:text-emerald-300"
                    >
                        Total Percobaan
                    </p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">
                        {{ stats.attempts }}
                    </p>
                </div>
                <span
                    class="flex size-11 items-center justify-center rounded-2xl bg-emerald-500 text-white"
                >
                    <Flame class="size-5" />
                </span>
            </div>

            <div
                class="flex items-center justify-between rounded-2xl border-2 border-b-4 border-sky-300 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30"
            >
                <div>
                    <p
                        class="text-xs font-extrabold text-sky-800 uppercase dark:text-sky-300"
                    >
                        Siswa Berpartisipasi
                    </p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">
                        {{ stats.learners }}
                    </p>
                </div>
                <span
                    class="flex size-11 items-center justify-center rounded-2xl bg-sky-500 text-white"
                >
                    <Users class="size-5" />
                </span>
            </div>
        </section>

        <!-- Content type libraries -->
        <section
            class="grid gap-4 rounded-2xl border-2 border-b-4 border-violet-300 bg-background p-5 dark:border-violet-900"
            data-test="h5p-libraries"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        class="flex items-center gap-2 text-base font-extrabold"
                    >
                        <Puzzle class="size-5 text-violet-500" />
                        Jenis Permainan &amp; Soal
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ installedTypes }} dari
                        {{ libraries.types.length }} jenis terpasang. Setelah
                        terpasang, semuanya bekerja tanpa internet kecuali yang
                        memutar isi dari situs lain.
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="libraries.progress.running"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-4 py-2 text-sm font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-50"
                    data-test="h5p-install-libraries"
                    @click="installLibraries"
                >
                    <Spinner v-if="libraries.progress.running" />
                    <Download v-else class="size-4" />
                    {{
                        missingTypes.length > 0
                            ? 'Pasang semua jenis'
                            : 'Periksa pembaruan'
                    }}
                </button>
            </div>

            <div v-if="libraries.progress.running" class="grid gap-1.5">
                <div
                    class="h-3 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="percent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div
                        class="h-full bg-violet-500 transition-all"
                        :style="{ width: `${percent}%` }"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    <template v-if="libraries.progress.total > 0">
                        {{ libraries.progress.done }} dari
                        {{ libraries.progress.total }} selesai<template
                            v-if="libraries.progress.current"
                            >, sedang memasang
                            {{ libraries.progress.current }}</template
                        >.
                    </template>
                    <template v-else>Menghubungi H5P Hub...</template>
                    Halaman ini boleh ditutup.
                </p>
            </div>

            <p
                v-if="libraries.progress.error"
                class="text-sm font-semibold text-destructive"
            >
                {{ libraries.progress.error }}
            </p>
            <p
                v-else-if="libraries.progress.failed.length > 0"
                class="text-sm font-semibold text-destructive"
            >
                Gagal dipasang: {{ libraries.progress.failed.join(', ') }}.
                Tekan tombol di atas untuk mencoba lagi.
            </p>

            <details class="text-sm">
                <summary class="cursor-pointer font-bold">
                    Lihat daftar jenis
                </summary>
                <ul class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-3">
                    <li
                        v-for="type in libraries.types"
                        :key="type.name"
                        class="flex items-center gap-1.5 text-xs"
                        :class="{ 'text-muted-foreground': !type.version }"
                    >
                        <CheckCircle2
                            v-if="type.version"
                            class="size-3.5 shrink-0 text-emerald-600"
                        />
                        <span v-else class="size-3.5 shrink-0" />
                        {{ type.title }}
                        <span class="text-muted-foreground">{{
                            type.version ?? 'belum terpasang'
                        }}</span>
                    </li>
                </ul>
            </details>

            <div class="border-t pt-3">
                <p class="text-sm font-bold">Server tanpa internet?</p>
                <p class="text-xs text-muted-foreground">
                    Unduh contoh paket <code>.h5p</code> dari h5p.org lewat
                    komputer lain, lalu unggah di sini. Hanya unggah berkas dari
                    sumber tepercaya, karena isinya berjalan untuk semua
                    pengguna.
                </p>
                <label
                    class="mt-2 inline-flex cursor-pointer items-center gap-2 rounded-xl border-2 border-b-4 border-border px-3 py-1.5 text-xs font-bold hover:bg-muted/40"
                >
                    <Spinner v-if="uploadForm.processing" />
                    <Upload v-else class="size-4" />
                    Unggah pustaka .h5p
                    <input
                        type="file"
                        multiple
                        accept=".h5p,.zip"
                        class="sr-only"
                        :disabled="uploadForm.processing"
                        data-test="h5p-upload-libraries"
                        @change="uploadLibraries"
                    />
                </label>
                <InputError
                    :message="Object.values(uploadForm.errors)[0]"
                    class="mt-1"
                />
            </div>
        </section>

        <!-- Top Libraries Strip -->
        <section
            v-if="stats.topLibraries.length > 0"
            class="grid gap-2.5 rounded-2xl border-2 border-border bg-muted/20 p-4"
        >
            <p
                class="flex items-center gap-1.5 text-xs font-extrabold tracking-wide text-muted-foreground uppercase"
            >
                <Sparkles class="size-3.5 text-amber-500" />
                Tipe Konten H5P Terpopuler di Sekolah
            </p>
            <div class="flex flex-wrap gap-2">
                <span
                    v-for="lib in stats.topLibraries"
                    :key="lib.library"
                    class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-amber-300 bg-amber-50 px-3 py-1 text-xs font-extrabold text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                >
                    {{ lib.library }}
                    <span
                        class="rounded-md bg-amber-400 px-1.5 py-0.5 text-[10px] text-amber-950"
                    >
                        {{ lib.count }}
                    </span>
                </span>
            </div>
        </section>

        <!-- Settings Form -->
        <form class="grid gap-6" @submit.prevent="submit">
            <!-- Scoring Rules -->
            <section
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-border bg-background p-5"
            >
                <div class="flex items-center gap-2">
                    <Trophy class="size-5 text-amber-500" />
                    <h2 class="text-base font-extrabold">
                        Aturan Penilaian Default (Scoring Rules)
                    </h2>
                </div>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    <button
                        v-for="opt in scoringOptions"
                        :key="opt.value"
                        type="button"
                        class="cursor-pointer rounded-2xl border-2 border-b-4 p-3.5 text-left transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            form.scoring_mode === opt.value
                                ? 'border-emerald-500 bg-emerald-50 dark:border-emerald-600 dark:bg-emerald-950/40'
                                : 'border-border bg-background hover:bg-muted/40'
                        "
                        @click="form.scoring_mode = opt.value"
                    >
                        <p class="text-sm font-extrabold text-foreground">
                            {{ opt.label }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ opt.desc }}
                        </p>
                    </button>
                </div>
                <InputError :message="form.errors.scoring_mode" />
            </section>

            <!-- Content Resume Mode -->
            <section
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-border bg-background p-5"
            >
                <div class="flex items-center gap-2">
                    <BookmarkCheck class="size-5 text-sky-500" />
                    <h2 class="text-base font-extrabold">
                        Kebijakan Content Resume (Simpan Progres)
                    </h2>
                </div>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    <button
                        v-for="opt in resumeOptions"
                        :key="opt.value"
                        type="button"
                        class="cursor-pointer rounded-2xl border-2 border-b-4 p-3.5 text-left transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            form.resume_mode === opt.value
                                ? 'border-sky-500 bg-sky-50 dark:border-sky-600 dark:bg-sky-950/40'
                                : 'border-border bg-background hover:bg-muted/40'
                        "
                        @click="form.resume_mode = opt.value"
                    >
                        <p class="text-sm font-extrabold text-foreground">
                            {{ opt.label }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ opt.desc }}
                        </p>
                    </button>
                </div>
                <InputError :message="form.errors.resume_mode" />
            </section>

            <!-- Display Options & Learner Reports -->
            <section
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-border bg-background p-5"
            >
                <div class="flex items-center gap-2">
                    <Sliders class="size-5 text-violet-500" />
                    <h2 class="text-base font-extrabold">
                        Opsi Tampilan & Laporan Siswa Default
                    </h2>
                </div>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-border p-3.5 transition hover:bg-muted/30"
                    >
                        <input
                            v-model="form.allow_download"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-emerald-500"
                        />
                        <div class="text-xs">
                            <p class="font-extrabold text-foreground">
                                <Download
                                    class="mr-1 inline size-3.5 text-sky-500"
                                />
                                Izinkan Unduh Paket .h5p (Reuse)
                            </p>
                            <p class="mt-0.5 text-muted-foreground">
                                Menampilkan tombol "Unduh .h5p" di bawah player
                                agar paket bisa dipakai ulang.
                            </p>
                        </div>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-border p-3.5 transition hover:bg-muted/30"
                    >
                        <input
                            v-model="form.show_copyright"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-emerald-500"
                        />
                        <div class="text-xs">
                            <p class="font-extrabold text-foreground">
                                Tampilkan Tombol Hak Cipta
                            </p>
                            <p class="mt-0.5 text-muted-foreground">
                                Menampilkan informasi lisensi dan pembuat dari
                                metadata h5p.json.
                            </p>
                        </div>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-border p-3.5 transition hover:bg-muted/30"
                    >
                        <input
                            v-model="form.show_attempts"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-emerald-500"
                        />
                        <div class="text-xs">
                            <p class="font-extrabold text-foreground">
                                Tampilkan Penghitung Percobaan
                            </p>
                            <p class="mt-0.5 text-muted-foreground">
                                Menampilkan badge jumlah percobaan siswa di atas
                                player H5P.
                            </p>
                        </div>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-border p-3.5 transition hover:bg-muted/30"
                    >
                        <input
                            v-model="form.show_learner_report"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-emerald-500"
                        />
                        <div class="text-xs">
                            <p class="font-extrabold text-foreground">
                                Aktifkan Laporan Siswa (Learner Reports)
                            </p>
                            <p class="mt-0.5 text-muted-foreground">
                                Siswa dapat melihat riwayat percobaan &amp;
                                skornya sendiri di bawah aktivitas.
                            </p>
                        </div>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-violet-300 bg-violet-50/40 p-3.5 transition hover:bg-violet-50 sm:col-span-2 dark:border-violet-900 dark:bg-violet-950/20"
                    >
                        <input
                            v-model="form.allow_student_authoring"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-violet-500"
                            data-test="toggle-student-authoring"
                        />
                        <div class="text-xs">
                            <p class="font-extrabold text-foreground">
                                Izinkan Siswa Membuat Konten H5P (Student
                                Authoring)
                            </p>
                            <p class="mt-0.5 text-muted-foreground">
                                Siswa dapat membuat konten H5P Studio di tab
                                Live H5P kelasnya. Karya siswa otomatis
                                berstatus <strong>Protected</strong> dan tidak
                                mengirim nilai ke Buku Nilai.
                            </p>
                        </div>
                    </label>
                </div>
            </section>

            <!-- Custom CSS -->
            <section
                class="grid gap-3 rounded-2xl border-2 border-b-4 border-border bg-background p-5"
            >
                <div class="flex items-center gap-2">
                    <Code2 class="size-5 text-emerald-600" />
                    <h2 class="text-base font-extrabold">
                        CSS Kustom Player H5P (Opsional)
                    </h2>
                </div>
                <p class="text-xs text-muted-foreground">
                    Gaya CSS tambahan yang otomatis disuntikkan saat halaman
                    player H5P dibuka (misalnya warna branding sekolah atau
                    ukuran huruf).
                </p>
                <textarea
                    v-model="form.custom_css"
                    rows="5"
                    placeholder="/* Contoh: .h5p-content { border-radius: 1rem; } */"
                    class="w-full rounded-2xl border-2 border-border bg-muted/20 p-3.5 font-mono text-xs focus:border-emerald-500 focus:outline-none"
                />
                <InputError :message="form.errors.custom_css" />
            </section>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-50"
                    data-test="save-h5p-settings"
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else class="size-4" />
                    Simpan Pengaturan H5P
                </button>
            </div>
        </form>
    </div>
</template>
