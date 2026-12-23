<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    BookOpen,
    Check,
    CheckCircle2,
    HelpCircle,
    Layers,
    ListChecks,
    PenLine,
    Plus,
    Sparkles,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type StudioType =
    | 'quiz'
    | 'true_false'
    | 'fill_blanks'
    | 'dialog_cards'
    | 'accordion';

export type QuizQuestion = {
    question: string;
    options: string[];
    correctIndex: number;
    explanation: string;
};

export type TrueFalseStatement = {
    statement: string;
    isTrue: boolean;
    explanation: string;
};

export type FillBlankItem = {
    text: string;
    hint: string;
};

export type DialogCardItem = {
    front: string;
    back: string;
    tip: string;
};

export type AccordionPanelItem = {
    title: string;
    content: string;
};

export type StudioPayload =
    | { type: 'quiz'; questions: QuizQuestion[] }
    | { type: 'true_false'; statements: TrueFalseStatement[] }
    | { type: 'fill_blanks'; items: FillBlankItem[] }
    | { type: 'dialog_cards'; cards: DialogCardItem[] }
    | { type: 'accordion'; panels: AccordionPanelItem[] };

const props = defineProps<{
    initial?: { type: StudioType; data: Record<string, unknown> } | null;
}>();

const emit = defineEmits<{
    change: [payload: StudioPayload];
}>();

const state = reactive<{
    type: StudioType;
    questions: QuizQuestion[];
    statements: TrueFalseStatement[];
    items: FillBlankItem[];
    cards: DialogCardItem[];
    panels: AccordionPanelItem[];
}>({
    type: props.initial?.type ?? 'quiz',
    questions:
        props.initial?.type === 'quiz' &&
        Array.isArray(props.initial.data.questions)
            ? (props.initial.data.questions as QuizQuestion[]).map((q) => ({
                  question: q.question ?? '',
                  options: Array.isArray(q.options) ? [...q.options] : ['', ''],
                  correctIndex:
                      typeof q.correctIndex === 'number' ? q.correctIndex : 0,
                  explanation: q.explanation ?? '',
              }))
            : [
                  {
                      question: '',
                      options: ['', '', '', ''],
                      correctIndex: 0,
                      explanation: '',
                  },
              ],
    statements:
        props.initial?.type === 'true_false' &&
        Array.isArray(props.initial.data.statements)
            ? (props.initial.data.statements as TrueFalseStatement[]).map(
                  (s) => ({
                      statement: s.statement ?? '',
                      isTrue: Boolean(s.isTrue),
                      explanation: s.explanation ?? '',
                  }),
              )
            : [
                  {
                      statement: '',
                      isTrue: true,
                      explanation: '',
                  },
              ],
    items:
        props.initial?.type === 'fill_blanks' &&
        Array.isArray(props.initial.data.items)
            ? (props.initial.data.items as FillBlankItem[]).map((it) => ({
                  text: it.text ?? '',
                  hint: it.hint ?? '',
              }))
            : [
                  {
                      text: '',
                      hint: '',
                  },
              ],
    cards:
        props.initial?.type === 'dialog_cards' &&
        Array.isArray(props.initial.data.cards)
            ? (props.initial.data.cards as DialogCardItem[]).map((c) => ({
                  front: c.front ?? '',
                  back: c.back ?? '',
                  tip: c.tip ?? '',
              }))
            : [
                  {
                      front: '',
                      back: '',
                      tip: '',
                  },
              ],
    panels:
        props.initial?.type === 'accordion' &&
        Array.isArray(props.initial.data.panels)
            ? (props.initial.data.panels as AccordionPanelItem[]).map((p) => ({
                  title: p.title ?? '',
                  content: p.content ?? '',
              }))
            : [
                  {
                      title: '',
                      content: '',
                  },
              ],
});

const typeOptions: Array<{
    value: StudioType;
    label: string;
    subtitle: string;
    icon: typeof ListChecks;
    activeClass: string;
    badgeClass: string;
}> = [
    {
        value: 'quiz',
        label: 'Pilihan Ganda',
        subtitle: 'Kuis interaktif dengan umpan balik',
        icon: ListChecks,
        activeClass:
            'border-emerald-500 bg-emerald-50 dark:border-emerald-600 dark:bg-emerald-950/40',
        badgeClass: 'bg-emerald-500 text-white',
    },
    {
        value: 'true_false',
        label: 'Benar / Salah',
        subtitle: 'Cek pemahaman cepat',
        icon: CheckCircle2,
        activeClass:
            'border-sky-500 bg-sky-50 dark:border-sky-600 dark:bg-sky-950/40',
        badgeClass: 'bg-sky-500 text-white',
    },
    {
        value: 'fill_blanks',
        label: 'Isian Rumpang',
        subtitle: 'Lengkapi kata dalam kalimat',
        icon: PenLine,
        activeClass:
            'border-amber-500 bg-amber-50 dark:border-amber-600 dark:bg-amber-950/40',
        badgeClass: 'bg-amber-500 text-white',
    },
    {
        value: 'dialog_cards',
        label: 'Kartu Dialog',
        subtitle: 'Flashcard bolak-balik 3D',
        icon: Layers,
        activeClass:
            'border-violet-500 bg-violet-50 dark:border-violet-600 dark:bg-violet-950/40',
        badgeClass: 'bg-violet-500 text-white',
    },
    {
        value: 'accordion',
        label: 'Accordion Materi',
        subtitle: 'Ringkasan lipat rapi',
        icon: BookOpen,
        activeClass:
            'border-rose-500 bg-rose-50 dark:border-rose-600 dark:bg-rose-950/40',
        badgeClass: 'bg-rose-500 text-white',
    },
];

const currentPayload = computed<StudioPayload>(() => {
    switch (state.type) {
        case 'true_false':
            return { type: 'true_false', statements: state.statements };
        case 'fill_blanks':
            return { type: 'fill_blanks', items: state.items };
        case 'dialog_cards':
            return { type: 'dialog_cards', cards: state.cards };
        case 'accordion':
            return { type: 'accordion', panels: state.panels };
        default:
            return { type: 'quiz', questions: state.questions };
    }
});

watch(
    currentPayload,
    (val) => {
        emit('change', val);
    },
    { deep: true, immediate: true },
);

function detectBlanks(text: string): string[] {
    const matches = text.match(/\*([^*]+)\*/g) ?? [];

    return matches.map((m) => m.slice(1, -1));
}

function moveItem<T>(list: T[], index: number, delta: -1 | 1): void {
    const target = index + delta;

    if (target < 0 || target >= list.length) {
        return;
    }

    const [moved] = list.splice(index, 1);
    list.splice(target, 0, moved);
}

function addQuizQuestion(): void {
    state.questions.push({
        question: '',
        options: ['', '', '', ''],
        correctIndex: 0,
        explanation: '',
    });
}

function addQuizOption(q: QuizQuestion): void {
    if (q.options.length < 6) {
        q.options.push('');
    }
}

function removeQuizOption(q: QuizQuestion, optIdx: number): void {
    if (q.options.length <= 2) {
        return;
    }

    q.options.splice(optIdx, 1);

    if (q.correctIndex >= q.options.length) {
        q.correctIndex = 0;
    }
}

function addStatement(): void {
    state.statements.push({ statement: '', isTrue: true, explanation: '' });
}

function addBlankItem(): void {
    state.items.push({ text: '', hint: '' });
}

function addCard(): void {
    state.cards.push({ front: '', back: '', tip: '' });
}

function addPanel(): void {
    state.panels.push({ title: '', content: '' });
}
</script>

<template>
    <div
        class="grid gap-4 rounded-2xl border-2 border-b-4 border-emerald-200 bg-gradient-to-b from-emerald-50/50 to-background p-4 dark:border-emerald-900 dark:from-emerald-950/20"
        data-test="h5p-studio-editor"
    >
        <!-- Studio Header -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span
                    class="flex size-9 items-center justify-center rounded-xl border-2 border-b-4 border-emerald-600 bg-emerald-500 text-white"
                >
                    <Sparkles class="size-4" />
                </span>
                <div>
                    <p class="text-sm font-extrabold text-foreground">
                        Falcon H5P Studio
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Buat konten interaktif langsung di browser — otomatis
                        dikemas menjadi paket <code>.h5p</code> standar.
                    </p>
                </div>
            </div>
        </div>

        <!-- 5 Chunky Content Type Picker Cards -->
        <div class="grid gap-2 sm:grid-cols-3 lg:grid-cols-5">
            <button
                v-for="opt in typeOptions"
                :key="opt.value"
                type="button"
                class="flex cursor-pointer flex-col items-start gap-1.5 rounded-2xl border-2 border-b-4 p-3 text-left transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    state.type === opt.value
                        ? opt.activeClass
                        : 'border-border bg-background hover:bg-muted/40'
                "
                :data-test="`studio-type-${opt.value}`"
                @click="state.type = opt.value"
            >
                <span
                    class="flex size-8 items-center justify-center rounded-xl"
                    :class="opt.badgeClass"
                >
                    <component :is="opt.icon" class="size-4" />
                </span>
                <span class="text-xs font-extrabold text-foreground">{{
                    opt.label
                }}</span>
                <span class="text-[11px] leading-tight text-muted-foreground">{{
                    opt.subtitle
                }}</span>
            </button>
        </div>

        <!-- 1. QUIZ (MULTIPLE CHOICE) -->
        <div v-if="state.type === 'quiz'" class="grid gap-3">
            <article
                v-for="(q, qIdx) in state.questions"
                :key="qIdx"
                class="grid gap-3 rounded-2xl border-2 border-border bg-background p-4"
                :data-test="`studio-quiz-q-${qIdx}`"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-100 px-2.5 py-1 text-xs font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                    >
                        <HelpCircle class="size-3.5" />
                        Soal #{{ qIdx + 1 }}
                    </span>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="cursor-pointer rounded-lg p-1 text-muted-foreground hover:bg-muted disabled:opacity-30"
                            :disabled="qIdx === 0"
                            aria-label="Naikkan soal"
                            @click="moveItem(state.questions, qIdx, -1)"
                        >
                            <ArrowUp class="size-3.5" />
                        </button>
                        <button
                            type="button"
                            class="cursor-pointer rounded-lg p-1 text-muted-foreground hover:bg-muted disabled:opacity-30"
                            :disabled="qIdx === state.questions.length - 1"
                            aria-label="Turunkan soal"
                            @click="moveItem(state.questions, qIdx, 1)"
                        >
                            <ArrowDown class="size-3.5" />
                        </button>
                        <button
                            v-if="state.questions.length > 1"
                            type="button"
                            class="cursor-pointer rounded-lg p-1 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40"
                            aria-label="Hapus soal"
                            @click="state.questions.splice(qIdx, 1)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label>Pertanyaan</Label>
                    <Input
                        v-model="q.question"
                        placeholder="Contoh: Berapakah hasil dari 7 x 8?"
                        :data-test="`quiz-question-${qIdx}`"
                    />
                </div>

                <div class="grid gap-2">
                    <Label
                        >Pilihan Jawaban (klik lingkaran untuk menandai kunci
                        benar)</Label
                    >
                    <div
                        v-for="(_, oIdx) in q.options"
                        :key="oIdx"
                        class="flex items-center gap-2"
                    >
                        <button
                            type="button"
                            class="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-xl border-2 border-b-4 transition-all active:translate-y-0.5 active:border-b-2"
                            :class="
                                q.correctIndex === oIdx
                                    ? 'border-emerald-600 bg-emerald-500 text-white'
                                    : 'border-border bg-muted/40 text-muted-foreground hover:border-emerald-400'
                            "
                            :aria-label="`Tandai pilihan ${oIdx + 1} benar`"
                            :data-test="`quiz-correct-${qIdx}-${oIdx}`"
                            @click="q.correctIndex = oIdx"
                        >
                            <Check class="size-4" />
                        </button>
                        <Input
                            v-model="q.options[oIdx]"
                            :placeholder="`Pilihan ${String.fromCharCode(65 + oIdx)}`"
                            :data-test="`quiz-option-${qIdx}-${oIdx}`"
                        />
                        <button
                            v-if="q.options.length > 2"
                            type="button"
                            class="cursor-pointer rounded-lg p-1.5 text-muted-foreground hover:text-rose-600"
                            aria-label="Hapus pilihan"
                            @click="removeQuizOption(q, oIdx)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                    <button
                        v-if="q.options.length < 6"
                        type="button"
                        class="inline-flex w-fit cursor-pointer items-center gap-1 rounded-xl border border-dashed border-emerald-400 px-3 py-1 text-xs font-bold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/30"
                        @click="addQuizOption(q)"
                    >
                        <Plus class="size-3.5" />
                        Tambah Pilihan
                    </button>
                </div>

                <div class="grid gap-1.5">
                    <Label>Pembahasan / Umpan Balik (opsional)</Label>
                    <Input
                        v-model="q.explanation"
                        placeholder="Ditampilkan setelah siswa memeriksa jawaban..."
                    />
                </div>
            </article>

            <button
                type="button"
                class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                data-test="studio-add-question"
                @click="addQuizQuestion"
            >
                <Plus class="size-4" />
                Tambah Soal Pilihan Ganda
            </button>
        </div>

        <!-- 2. TRUE / FALSE -->
        <div v-else-if="state.type === 'true_false'" class="grid gap-3">
            <article
                v-for="(s, sIdx) in state.statements"
                :key="sIdx"
                class="grid gap-3 rounded-2xl border-2 border-border bg-background p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="rounded-xl bg-sky-100 px-2.5 py-1 text-xs font-extrabold text-sky-800 dark:bg-sky-950 dark:text-sky-300"
                    >
                        Pernyataan #{{ sIdx + 1 }}
                    </span>
                    <button
                        v-if="state.statements.length > 1"
                        type="button"
                        class="cursor-pointer rounded-lg p-1 text-rose-600 hover:bg-rose-50"
                        @click="state.statements.splice(sIdx, 1)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>

                <div class="grid gap-1.5">
                    <Label>Pernyataan</Label>
                    <Input
                        v-model="s.statement"
                        placeholder="Contoh: Bumi mengelilingi Matahari."
                        :data-test="`tf-statement-${sIdx}`"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="cursor-pointer rounded-xl border-2 border-b-4 px-4 py-1.5 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            s.isTrue
                                ? 'border-emerald-600 bg-emerald-500 text-white'
                                : 'border-border bg-background text-muted-foreground'
                        "
                        @click="s.isTrue = true"
                    >
                        Benar
                    </button>
                    <button
                        type="button"
                        class="cursor-pointer rounded-xl border-2 border-b-4 px-4 py-1.5 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            !s.isTrue
                                ? 'border-rose-600 bg-rose-500 text-white'
                                : 'border-border bg-background text-muted-foreground'
                        "
                        @click="s.isTrue = false"
                    >
                        Salah
                    </button>
                </div>

                <div class="grid gap-1.5">
                    <Label>Pembahasan (opsional)</Label>
                    <Input
                        v-model="s.explanation"
                        placeholder="Penjelasan singkat jawaban benar/salah..."
                    />
                </div>
            </article>

            <button
                type="button"
                class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                @click="addStatement"
            >
                <Plus class="size-4" />
                Tambah Pernyataan
            </button>
        </div>

        <!-- 3. FILL IN THE BLANKS -->
        <div v-else-if="state.type === 'fill_blanks'" class="grid gap-3">
            <p
                class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
            >
                Tip: Bungkus kata yang harus diisi siswa dengan tanda bintang
                <code>*kata*</code>. Untuk beberapa variasi jawaban benar,
                pisahkan dengan garis miring:
                <code>*Jakarta/DKI Jakarta*</code>.
            </p>

            <article
                v-for="(it, idx) in state.items"
                :key="idx"
                class="grid gap-3 rounded-2xl border-2 border-border bg-background p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="rounded-xl bg-amber-100 px-2.5 py-1 text-xs font-extrabold text-amber-900 dark:bg-amber-950 dark:text-amber-300"
                    >
                        Kalimat #{{ idx + 1 }}
                    </span>
                    <button
                        v-if="state.items.length > 1"
                        type="button"
                        class="cursor-pointer rounded-lg p-1 text-rose-600 hover:bg-rose-50"
                        @click="state.items.splice(idx, 1)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>

                <div class="grid gap-1.5">
                    <Label>Kalimat Isian Rumpang</Label>
                    <textarea
                        v-model="it.text"
                        rows="2"
                        placeholder="Contoh: Ibu kota Indonesia adalah *Jakarta* yang terletak di Pulau *Jawa*."
                        class="w-full rounded-xl border-2 border-input bg-background p-2.5 text-sm focus:border-amber-500 focus:outline-none"
                        :data-test="`blank-text-${idx}`"
                    />
                    <div
                        v-if="detectBlanks(it.text).length > 0"
                        class="flex flex-wrap items-center gap-1.5 text-[11px]"
                    >
                        <span class="font-bold text-muted-foreground"
                            >Isian terdeteksi:</span
                        >
                        <span
                            v-for="(b, bIdx) in detectBlanks(it.text)"
                            :key="bIdx"
                            class="rounded-lg bg-amber-100 px-2 py-0.5 font-extrabold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                        >
                            {{ b }}
                        </span>
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label>Petunjuk / Hint (opsional)</Label>
                    <Input
                        v-model="it.hint"
                        placeholder="Petunjuk kecil jika siswa kesulitan..."
                    />
                </div>
            </article>

            <button
                type="button"
                class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-amber-600 bg-amber-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-amber-400 active:translate-y-0.5 active:border-b-2"
                @click="addBlankItem"
            >
                <Plus class="size-4" />
                Tambah Kalimat Rumpang
            </button>
        </div>

        <!-- 4. DIALOG CARDS -->
        <div v-else-if="state.type === 'dialog_cards'" class="grid gap-3">
            <article
                v-for="(card, idx) in state.cards"
                :key="idx"
                class="grid gap-3 rounded-2xl border-2 border-border bg-background p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="rounded-xl bg-violet-100 px-2.5 py-1 text-xs font-extrabold text-violet-800 dark:bg-violet-950 dark:text-violet-300"
                    >
                        Kartu #{{ idx + 1 }}
                    </span>
                    <button
                        v-if="state.cards.length > 1"
                        type="button"
                        class="cursor-pointer rounded-lg p-1 text-rose-600 hover:bg-rose-50"
                        @click="state.cards.splice(idx, 1)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label>Sisi Depan (Istilah / Pertanyaan)</Label>
                        <Input
                            v-model="card.front"
                            placeholder="Contoh: Fotosintesis"
                            :data-test="`card-front-${idx}`"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label>Sisi Belakang (Definisi / Jawaban)</Label>
                        <Input
                            v-model="card.back"
                            placeholder="Contoh: Proses tumbuhan membuat makanan dengan cahaya matahari"
                            :data-test="`card-back-${idx}`"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label>Petunjuk / Tip (opsional)</Label>
                    <Input
                        v-model="card.tip"
                        placeholder="Petunjuk kecil sebelum kartu dibalik..."
                    />
                </div>
            </article>

            <button
                type="button"
                class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-violet-600 bg-violet-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-violet-400 active:translate-y-0.5 active:border-b-2"
                @click="addCard"
            >
                <Plus class="size-4" />
                Tambah Kartu Dialog
            </button>
        </div>

        <!-- 5. ACCORDION -->
        <div v-else-if="state.type === 'accordion'" class="grid gap-3">
            <article
                v-for="(panel, idx) in state.panels"
                :key="idx"
                class="grid gap-3 rounded-2xl border-2 border-border bg-background p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="rounded-xl bg-rose-100 px-2.5 py-1 text-xs font-extrabold text-rose-800 dark:bg-rose-950 dark:text-rose-300"
                    >
                        Bagian #{{ idx + 1 }}
                    </span>
                    <button
                        v-if="state.panels.length > 1"
                        type="button"
                        class="cursor-pointer rounded-lg p-1 text-rose-600 hover:bg-rose-50"
                        @click="state.panels.splice(idx, 1)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>

                <div class="grid gap-1.5">
                    <Label>Judul Bagian</Label>
                    <Input
                        v-model="panel.title"
                        placeholder="Contoh: 1. Pengertian Ekosistem"
                        :data-test="`accordion-title-${idx}`"
                    />
                </div>

                <div class="grid gap-1.5">
                    <Label>Isi Penjelasan</Label>
                    <textarea
                        v-model="panel.content"
                        rows="3"
                        placeholder="Tulis penjelasan lengkap bagian ini..."
                        class="w-full rounded-xl border-2 border-input bg-background p-2.5 text-sm focus:border-rose-500 focus:outline-none"
                        :data-test="`accordion-content-${idx}`"
                    />
                </div>
            </article>

            <button
                type="button"
                class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-2xl border-2 border-b-4 border-rose-600 bg-rose-500 px-4 py-2 text-xs font-extrabold text-white transition-all hover:bg-rose-400 active:translate-y-0.5 active:border-b-2"
                @click="addPanel"
            >
                <Plus class="size-4" />
                Tambah Bagian Accordion
            </button>
        </div>
    </div>
</template>
