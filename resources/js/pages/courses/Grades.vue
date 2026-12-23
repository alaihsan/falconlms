<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CheckCheck,
    Download,
    EllipsisVertical,
    FileSpreadsheet,
    FileText,
    MessageSquareText,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import GradebookController from '@/actions/App/Http/Controllers/Courses/GradebookController';
import CourseHeader from '@/components/content/CourseHeader.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { edit as itemEdit, show as itemShow } from '@/routes/items';
import { index as submissionsIndex } from '@/routes/submissions';
import type {
    CourseHeader as Course,
    CreationContext,
    GradeCategory,
    GradeCategoryOption,
    GradeCell,
    GradeColumn,
    GradeStudentRow,
    StudentGradeItem,
    SubmissionStatus,
} from '@/types';

const props = defineProps<{
    course: Course;
    context: CreationContext;
    categories: GradeCategoryOption[];
    columns?: GradeColumn[];
    students?: GradeStudentRow[];
    overallAverage?: number | null;
    myGrades?: StudentGradeItem[];
    myAverage?: number | null;
}>();

const canManage = computed(() => props.course.canManage);

// Filters (teacher view)
const search = ref('');
const categoryFilter = ref<'all' | GradeCategory>('all');

const filteredColumns = computed(() => {
    const cols = props.columns ?? [];

    if (categoryFilter.value === 'all') {
        return cols;
    }

    return cols.filter((col) => col.category === categoryFilter.value);
});

const filteredStudents = computed(() => {
    const list = props.students ?? [];
    const q = search.value.trim().toLowerCase();

    if (!q) {
        return list;
    }

    return list.filter(
        (student) =>
            student.name.toLowerCase().includes(q) ||
            student.username.toLowerCase().includes(q),
    );
});

// Local draft values per "studentId:columnKey" so spreadsheet editing feels instant.
const drafts = reactive<Record<string, string>>({});
const savingCells = reactive<Record<string, boolean>>({});
const cellErrors = reactive<Record<string, string>>({});

function cellId(studentId: number, columnKey: string): string {
    return `${studentId}:${columnKey}`;
}

function syncDrafts(): void {
    for (const student of props.students ?? []) {
        for (const col of props.columns ?? []) {
            const id = cellId(student.id, col.key);
            const score = student.cells[col.key]?.score;
            drafts[id] =
                score !== null && score !== undefined ? String(score) : '';
            delete cellErrors[id];
        }
    }
}

syncDrafts();
watch(
    () => [props.students, props.columns],
    () => syncDrafts(),
    { deep: true },
);

function getCell(student: GradeStudentRow, col: GradeColumn): GradeCell {
    return (
        student.cells[col.key] ?? {
            score: null,
            status: null,
            isLate: false,
            note: null,
            returned: true,
        }
    );
}

function saveCell(
    student: GradeStudentRow,
    col: GradeColumn,
    options?: { returnWork?: boolean; note?: string | null },
): void {
    const id = cellId(student.id, col.key);
    const raw = (drafts[id] ?? '').trim();
    const existing = getCell(student, col);
    const existingStr =
        existing.score !== null && existing.score !== undefined
            ? String(existing.score)
            : '';

    const noteChanged =
        options?.note !== undefined &&
        (options.note ?? '') !== (existing.note ?? '');

    if (raw === existingStr && !options?.returnWork && !noteChanged) {
        delete cellErrors[id];
        return;
    }

    if (raw !== '') {
        const numeric = Number(raw);

        if (Number.isNaN(numeric) || numeric < 0 || numeric > col.maxPoints) {
            cellErrors[id] = `0–${col.maxPoints}`;
            return;
        }
    }

    delete cellErrors[id];
    savingCells[id] = true;

    const payload: Record<string, string | number | boolean | null> = {
        kind: col.kind,
        column_id: col.id,
        student_id: student.id,
        score: raw === '' ? null : Number(raw),
        return: options?.returnWork ?? false,
    };

    if (options?.note !== undefined) {
        payload.note = options.note;
    }

    router.put(GradebookController.updateCell.url(props.course.id), payload, {
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => {
            cellErrors[id] = errors.score ?? 'Gagal menyimpan';
        },
        onFinish: () => {
            savingCells[id] = false;
        },
    });
}

function focusCell(rowIdx: number, colIdx: number): void {
    const el = document.querySelector<HTMLInputElement>(
        `[data-grid-cell="${rowIdx}:${colIdx}"]`,
    );

    if (el) {
        el.focus();
        el.select();
    }
}

function onCellKeydown(
    event: KeyboardEvent,
    rowIdx: number,
    colIdx: number,
    student: GradeStudentRow,
    col: GradeColumn,
): void {
    if (event.key === 'Enter' || event.key === 'ArrowDown') {
        event.preventDefault();
        saveCell(student, col);
        focusCell(rowIdx + 1, colIdx);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        saveCell(student, col);
        focusCell(rowIdx - 1, colIdx);
    } else if (event.key === 'Escape') {
        const existing = getCell(student, col);
        const id = cellId(student.id, col.key);
        drafts[id] =
            existing.score !== null && existing.score !== undefined
                ? String(existing.score)
                : '';
        delete cellErrors[id];
        (event.target as HTMLInputElement).blur();
    }
}

// Column CRUD dialog (Create / Edit manual column)
const columnDialogOpen = ref(false);
const editingColumn = ref<GradeColumn | null>(null);
const columnForm = useForm({
    title: '',
    category: 'exam' as GradeCategory,
    max_points: '100',
    graded_at: '',
});

function openCreateColumn(): void {
    editingColumn.value = null;
    columnForm.reset();
    columnForm.category = 'exam';
    columnForm.max_points = '100';
    columnForm.graded_at = new Date().toISOString().slice(0, 10);
    columnForm.clearErrors();
    columnDialogOpen.value = true;
}

function openEditColumn(col: GradeColumn): void {
    editingColumn.value = col;
    columnForm.title = col.title;
    columnForm.category = col.category;
    columnForm.max_points = String(col.maxPoints);
    columnForm.graded_at = col.date ?? '';
    columnForm.clearErrors();
    columnDialogOpen.value = true;
}

function submitColumn(): void {
    if (editingColumn.value) {
        columnForm.patch(
            GradebookController.updateColumn.url({
                course: props.course.id,
                column: editingColumn.value.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    columnDialogOpen.value = false;
                },
            },
        );
    } else {
        columnForm.post(GradebookController.storeColumn.url(props.course.id), {
            preserveScroll: true,
            onSuccess: () => {
                columnDialogOpen.value = false;
            },
        });
    }
}

function deleteColumn(col: GradeColumn): void {
    if (
        !confirm(
            `Hapus kolom nilai "${col.title}"? Semua nilai di kolom ini akan ikut terhapus.`,
        )
    ) {
        return;
    }

    router.delete(
        GradebookController.destroyColumn.url({
            course: props.course.id,
            column: col.id,
        }),
        { preserveScroll: true },
    );
}

function returnAllAssignment(col: GradeColumn): void {
    router.post(
        GradebookController.returnAssignment.url({
            course: props.course.id,
            item: col.id,
        }),
        {},
        { preserveScroll: true },
    );
}

// Cell detail / note dialog
const detailDialogOpen = ref(false);
const detailTarget = ref<{
    student: GradeStudentRow;
    column: GradeColumn;
} | null>(null);
const detailScore = ref('');
const detailNote = ref('');

function openCellDetail(student: GradeStudentRow, col: GradeColumn): void {
    const cell = getCell(student, col);
    detailTarget.value = { student, column: col };
    detailScore.value =
        cell.score !== null && cell.score !== undefined
            ? String(cell.score)
            : '';
    detailNote.value = cell.note ?? '';
    detailDialogOpen.value = true;
}

function saveCellDetail(returnWork: boolean): void {
    if (!detailTarget.value) {
        return;
    }

    const { student, column } = detailTarget.value;
    drafts[cellId(student.id, column.key)] = detailScore.value;
    saveCell(student, column, {
        note: detailNote.value,
        returnWork,
    });
    detailDialogOpen.value = false;
}

function clearCellDetail(): void {
    if (!detailTarget.value) {
        return;
    }

    const { student, column } = detailTarget.value;
    detailScore.value = '';
    detailNote.value = '';
    drafts[cellId(student.id, column.key)] = '';
    saveCell(student, column, { note: '' });
    detailDialogOpen.value = false;
}

const exportXlsxUrl = computed(() =>
    GradebookController.export.url(props.course.id, {
        query: { format: 'xlsx' },
    }),
);
const exportCsvUrl = computed(() =>
    GradebookController.export.url(props.course.id, {
        query: { format: 'csv' },
    }),
);

const statusLabels: Record<SubmissionStatus, string> = {
    assigned: 'Belum diserahkan',
    draft: 'Draf',
    turned_in: 'Diserahkan',
    returned: 'Dikembalikan',
};

function formatScore(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return '—';
    }

    return Number.isInteger(value) ? String(value) : value.toFixed(1);
}
</script>

<template>
    <Head :title="`Nilai · ${course.name}`" />

    <CourseHeader :course="course" />

    <!-- Teacher / Admin Spreadsheet Gradebook -->
    <div v-if="canManage" class="grid gap-4 p-6">
        <!-- Toolbar -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-60">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Cari siswa atau NIS..."
                        class="h-9 pl-8 text-sm"
                    />
                </div>
                <select
                    v-model="categoryFilter"
                    aria-label="Filter kategori nilai"
                    class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                >
                    <option value="all">Semua kategori</option>
                    <option
                        v-for="cat in categories"
                        :key="cat.value"
                        :value="cat.value"
                    >
                        {{ cat.label }}
                    </option>
                </select>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    data-test="add-grade-column"
                    @click="openCreateColumn"
                >
                    <Plus class="mr-1.5 size-4" />
                    Tambah Kolom
                </Button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-test="export-grades"
                        >
                            <Download class="mr-1.5 size-4" />
                            Ekspor
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem as-child>
                            <a :href="exportXlsxUrl">
                                <FileSpreadsheet class="mr-2 size-4" />
                                Ekspor Excel (.xlsx)
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <a :href="exportCsvUrl">
                                <FileText class="mr-2 size-4" />
                                Ekspor CSV (.csv)
                            </a>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <!-- Empty state: no students or no columns -->
        <div
            v-if="(students?.length ?? 0) === 0"
            class="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Belum ada siswa di kelas ini. Tambahkan siswa di tab Anggota agar
            buku nilai dapat diisi.
        </div>

        <div
            v-else-if="(columns?.length ?? 0) === 0"
            class="grid justify-items-center gap-3 rounded-2xl border border-dashed p-10 text-center"
        >
            <p class="text-sm text-muted-foreground">
                Belum ada tugas yang dinilai atau kolom ulangan. Tugas baru
                dengan poin akan muncul otomatis di sini, atau tambahkan kolom
                nilai secara manual.
            </p>
            <Button type="button" size="sm" @click="openCreateColumn">
                <Plus class="mr-1.5 size-4" />
                Tambah Kolom Nilai
            </Button>
        </div>

        <!-- Spreadsheet Grid -->
        <div
            v-else
            class="overflow-x-auto rounded-xl border bg-background shadow-xs"
            data-test="gradebook-grid"
        >
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b bg-muted/40">
                        <th
                            class="sticky left-0 z-20 min-w-56 border-r bg-muted/95 px-4 py-3 text-left font-semibold backdrop-blur-xs"
                        >
                            Siswa ({{ filteredStudents.length }})
                        </th>
                        <th
                            v-for="col in filteredColumns"
                            :key="col.key"
                            class="min-w-40 border-r px-3 py-2.5 text-left align-top font-medium"
                            :data-test="`grade-col-${col.key}`"
                        >
                            <div class="flex items-start justify-between gap-1">
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="mb-1 flex flex-wrap items-center gap-1"
                                    >
                                        <Badge
                                            variant="secondary"
                                            class="px-1.5 py-0 text-[10px] font-medium"
                                        >
                                            {{ col.categoryLabel }}
                                        </Badge>
                                        <Badge
                                            v-if="!col.isPublished"
                                            variant="outline"
                                            class="px-1.5 py-0 text-[10px]"
                                        >
                                            Draf
                                        </Badge>
                                    </div>
                                    <Link
                                        v-if="col.kind === 'assignment'"
                                        :href="submissionsIndex(col.id)"
                                        class="line-clamp-2 font-semibold hover:underline"
                                        :title="col.title"
                                    >
                                        {{ col.title }}
                                    </Link>
                                    <p
                                        v-else
                                        class="line-clamp-2 font-semibold"
                                        :title="col.title"
                                    >
                                        {{ col.title }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] font-normal text-muted-foreground"
                                    >
                                        Maks {{ col.maxPoints }}
                                        <template v-if="col.date">
                                            · {{ formatDate(col.date) }}
                                        </template>
                                    </p>
                                </div>

                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <button
                                            type="button"
                                            class="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                                            :aria-label="`Opsi ${col.title}`"
                                        >
                                            <EllipsisVertical class="size-4" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <template
                                            v-if="col.kind === 'assignment'"
                                        >
                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="
                                                        submissionsIndex(col.id)
                                                    "
                                                >
                                                    Buka jawaban siswa
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem as-child>
                                                <Link :href="itemEdit(col.id)">
                                                    <Pencil
                                                        class="mr-2 size-3.5"
                                                    />
                                                    Ubah tugas
                                                </Link>
                                            </DropdownMenuItem>
                                            <template
                                                v-if="col.unreturnedCount > 0"
                                            >
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    @select="
                                                        returnAllAssignment(col)
                                                    "
                                                >
                                                    <CheckCheck
                                                        class="mr-2 size-3.5"
                                                    />
                                                    Kembalikan semua ({{
                                                        col.unreturnedCount
                                                    }})
                                                </DropdownMenuItem>
                                            </template>
                                        </template>
                                        <template v-else>
                                            <DropdownMenuItem
                                                @select="openEditColumn(col)"
                                            >
                                                <Pencil class="mr-2 size-3.5" />
                                                Ubah kolom
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                class="text-destructive focus:text-destructive"
                                                @select="deleteColumn(col)"
                                            >
                                                <Trash2 class="mr-2 size-3.5" />
                                                Hapus kolom
                                            </DropdownMenuItem>
                                        </template>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </th>
                        <th
                            class="sticky right-0 z-20 min-w-28 bg-muted/95 px-3 py-3 text-right font-semibold backdrop-blur-xs"
                        >
                            Rata-rata
                        </th>
                    </tr>

                    <!-- Class Average Summary Row -->
                    <tr class="border-b bg-primary/5 text-xs font-medium">
                        <td
                            class="sticky left-0 z-10 border-r bg-background px-4 py-2 text-muted-foreground"
                        >
                            Rata-rata Kelas
                        </td>
                        <td
                            v-for="col in filteredColumns"
                            :key="`avg-${col.key}`"
                            class="border-r px-3 py-2 text-center tabular-nums"
                        >
                            <span v-if="col.average !== null">
                                {{ formatScore(col.average) }}
                                <span class="text-muted-foreground"
                                    >/{{ col.maxPoints }}</span
                                >
                            </span>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td
                            class="sticky right-0 z-10 bg-background px-3 py-2 text-right font-semibold tabular-nums"
                        >
                            {{
                                overallAverage !== null &&
                                overallAverage !== undefined
                                    ? `${formatScore(overallAverage)}%`
                                    : '—'
                            }}
                        </td>
                    </tr>
                </thead>

                <tbody>
                    <tr
                        v-for="(student, rowIdx) in filteredStudents"
                        :key="student.id"
                        class="border-b last:border-b-0 hover:bg-muted/20"
                        :data-test="`grade-row-${student.id}`"
                    >
                        <td
                            class="sticky left-0 z-10 border-r bg-background px-4 py-2"
                        >
                            <p class="truncate font-medium">
                                {{ student.name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ student.username }}
                            </p>
                        </td>

                        <td
                            v-for="(col, colIdx) in filteredColumns"
                            :key="`${student.id}-${col.key}`"
                            class="group relative border-r p-0 align-middle"
                        >
                            <div class="flex items-center px-2 py-1">
                                <input
                                    v-model="
                                        drafts[cellId(student.id, col.key)]
                                    "
                                    type="number"
                                    min="0"
                                    :max="col.maxPoints"
                                    step="0.5"
                                    inputmode="decimal"
                                    :placeholder="
                                        getCell(student, col).status ===
                                        'turned_in'
                                            ? 'Serahkan'
                                            : '—'
                                    "
                                    :data-grid-cell="`${rowIdx}:${colIdx}`"
                                    :aria-label="`Nilai ${student.name} untuk ${col.title}`"
                                    :class="[
                                        'h-8 w-full rounded bg-transparent px-2 text-center text-sm tabular-nums outline-none focus:bg-accent/50 focus:ring-2 focus:ring-primary/40',
                                        cellErrors[cellId(student.id, col.key)]
                                            ? 'ring-2 ring-destructive'
                                            : '',
                                        savingCells[cellId(student.id, col.key)]
                                            ? 'opacity-50'
                                            : '',
                                    ]"
                                    @blur="saveCell(student, col)"
                                    @keydown="
                                        onCellKeydown(
                                            $event,
                                            rowIdx,
                                            colIdx,
                                            student,
                                            col,
                                        )
                                    "
                                />
                                <button
                                    type="button"
                                    :class="[
                                        'ml-0.5 rounded p-1 text-muted-foreground transition hover:bg-accent hover:text-foreground',
                                        getCell(student, col).note
                                            ? 'text-primary opacity-100'
                                            : 'opacity-0 group-hover:opacity-100 focus:opacity-100',
                                    ]"
                                    title="Catatan & detail nilai"
                                    @click="openCellDetail(student, col)"
                                >
                                    <MessageSquareText class="size-3.5" />
                                </button>
                            </div>

                            <div
                                v-if="
                                    cellErrors[cellId(student.id, col.key)] ||
                                    (col.kind === 'assignment' &&
                                        ((getCell(student, col).score !==
                                            null &&
                                            !getCell(student, col).returned) ||
                                            getCell(student, col).isLate))
                                "
                                class="flex items-center justify-center gap-1 pb-1 text-[10px]"
                            >
                                <span
                                    v-if="
                                        cellErrors[cellId(student.id, col.key)]
                                    "
                                    class="text-destructive"
                                >
                                    {{
                                        cellErrors[cellId(student.id, col.key)]
                                    }}
                                </span>
                                <span
                                    v-else-if="
                                        getCell(student, col).score !== null &&
                                        !getCell(student, col).returned
                                    "
                                    class="text-amber-600 dark:text-amber-400"
                                >
                                    Draf
                                </span>
                                <span
                                    v-if="getCell(student, col).isLate"
                                    class="text-destructive"
                                >
                                    Terlambat
                                </span>
                            </div>
                        </td>

                        <td
                            class="sticky right-0 z-10 bg-background px-3 py-2 text-right font-semibold tabular-nums"
                        >
                            {{
                                student.average !== null
                                    ? `${formatScore(student.average)}%`
                                    : '—'
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p
            v-if="(students?.length ?? 0) > 0 && (columns?.length ?? 0) > 0"
            class="text-xs text-muted-foreground"
        >
            Tips: Klik sel untuk langsung mengisi nilai, tekan
            <kbd class="rounded border px-1 py-0.5 text-[10px]">Enter</kbd>
            untuk menyimpan &amp; pindah ke siswa berikutnya. Kosongkan sel
            untuk menghapus nilai. Tugas baru dengan poin di Tugas Kelas akan
            muncul otomatis sebagai kolom.
        </p>
    </div>

    <!-- Student Personal Grade Summary -->
    <div v-else class="mx-auto grid w-full max-w-4xl gap-6 p-6">
        <div
            class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-5"
        >
            <div>
                <p class="text-sm text-muted-foreground">
                    Rata-rata Nilai Anda
                </p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">
                    {{
                        myAverage !== null && myAverage !== undefined
                            ? `${formatScore(myAverage)}%`
                            : '—'
                    }}
                </p>
            </div>
            <p class="text-xs text-muted-foreground">
                Nilai tugas baru muncul setelah dikembalikan oleh guru.
            </p>
        </div>

        <p
            v-if="(myGrades?.length ?? 0) === 0"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Belum ada nilai yang tersedia di kelas ini.
        </p>

        <div v-else class="overflow-x-auto rounded-xl border">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b bg-muted/40 text-left">
                        <th class="px-4 py-3 font-medium">Penilaian</th>
                        <th class="px-4 py-3 font-medium">Kategori</th>
                        <th class="px-4 py-3 font-medium">Tanggal</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in myGrades"
                        :key="item.key"
                        class="border-b last:border-b-0"
                    >
                        <td class="px-4 py-3">
                            <Link
                                v-if="item.kind === 'assignment'"
                                :href="itemShow(item.id)"
                                class="font-medium hover:underline"
                            >
                                {{ item.title }}
                            </Link>
                            <p v-else class="font-medium">{{ item.title }}</p>
                            <p
                                v-if="item.note"
                                class="mt-0.5 text-xs text-muted-foreground"
                            >
                                Catatan: {{ item.note }}
                            </p>
                        </td>
                        <td class="px-4 py-3">
                            <Badge variant="secondary">{{
                                item.categoryLabel
                            }}</Badge>
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{ item.date ? formatDate(item.date) : '—' }}
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{
                                item.status
                                    ? statusLabels[item.status]
                                    : item.score !== null
                                      ? 'Dinilai'
                                      : 'Belum dinilai'
                            }}
                        </td>
                        <td
                            class="px-4 py-3 text-right font-semibold tabular-nums"
                        >
                            <span v-if="item.score !== null">
                                {{ formatScore(item.score) }}
                                <span class="font-normal text-muted-foreground"
                                    >/{{ item.maxPoints }}</span
                                >
                            </span>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create / Edit Manual Grade Column Dialog -->
    <Dialog v-model:open="columnDialogOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editingColumn
                            ? 'Ubah Kolom Nilai'
                            : 'Tambah Kolom Nilai'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Tambahkan kolom untuk ulangan harian, PTS, PAS, praktik,
                    atau penilaian luring lainnya.
                </DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" @submit.prevent="submitColumn">
                <div class="grid gap-1.5">
                    <Label for="col-title">Judul penilaian</Label>
                    <Input
                        id="col-title"
                        v-model="columnForm.title"
                        placeholder="Contoh: Ulangan Harian 1"
                        required
                    />
                    <InputError :message="columnForm.errors.title" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="col-category">Kategori</Label>
                        <select
                            id="col-category"
                            v-model="columnForm.category"
                            class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                        >
                            <option
                                v-for="cat in categories"
                                :key="cat.value"
                                :value="cat.value"
                            >
                                {{ cat.label }}
                            </option>
                        </select>
                        <InputError :message="columnForm.errors.category" />
                    </div>

                    <div class="grid gap-1.5">
                        <Label for="col-max">Poin maksimal</Label>
                        <Input
                            id="col-max"
                            v-model="columnForm.max_points"
                            type="number"
                            min="1"
                            max="1000"
                            required
                        />
                        <InputError :message="columnForm.errors.max_points" />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="col-date">Tanggal (opsional)</Label>
                    <Input
                        id="col-date"
                        v-model="columnForm.graded_at"
                        type="date"
                    />
                    <InputError :message="columnForm.errors.graded_at" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="columnDialogOpen = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="columnForm.processing">
                        {{ editingColumn ? 'Simpan' : 'Tambah' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Cell Detail / Note Dialog -->
    <Dialog v-model:open="detailDialogOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ detailTarget?.student.name }}</DialogTitle>
                <DialogDescription>
                    {{ detailTarget?.column.title }} (Maks
                    {{ detailTarget?.column.maxPoints }})
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <Label for="detail-score">Nilai</Label>
                    <Input
                        id="detail-score"
                        v-model="detailScore"
                        type="number"
                        min="0"
                        :max="detailTarget?.column.maxPoints ?? 100"
                        step="0.5"
                    />
                </div>

                <div class="grid gap-1.5">
                    <Label for="detail-note">Catatan untuk siswa</Label>
                    <Textarea
                        id="detail-note"
                        v-model="detailNote"
                        rows="3"
                        placeholder="Tambahkan catatan opsional..."
                    />
                </div>
            </div>

            <DialogFooter
                class="flex-wrap justify-between gap-2 sm:justify-between"
            >
                <Button
                    type="button"
                    variant="ghost"
                    class="text-destructive hover:text-destructive"
                    @click="clearCellDetail"
                >
                    Hapus nilai
                </Button>
                <div class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="saveCellDetail(false)"
                    >
                        Simpan
                    </Button>
                    <Button
                        v-if="detailTarget?.column.kind === 'assignment'"
                        type="button"
                        @click="saveCellDetail(true)"
                    >
                        Simpan &amp; Kembalikan
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
