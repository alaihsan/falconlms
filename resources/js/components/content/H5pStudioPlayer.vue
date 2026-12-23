<script setup lang="ts">
import {
    ArrowRight,
    BookOpen,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    HelpCircle,
    Lightbulb,
    RotateCcw,
    Sparkles,
    Trophy,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type {
    AccordionPanelItem,
    DialogCardItem,
    FillBlankItem,
    QuizQuestion,
    StudioType,
    TrueFalseStatement,
} from './H5pStudioEditor.vue';

export type StudioCompleteAnswer = {
    sub_content_id: string | null;
    question: string | null;
    response: string | null;
    correct_pattern: string | null;
    raw_score: number | null;
    max_score: number | null;
    is_correct: boolean | null;
};

export type StudioCompleteEvent = {
    raw: number;
    max: number;
    answers: StudioCompleteAnswer[];
};

const props = defineProps<{
    studio: {
        type: StudioType;
        data: Record<string, unknown>;
    };
    initialState?: string | null;
}>();

const emit = defineEmits<{
    complete: [event: StudioCompleteEvent];
    stateChange: [serialized: string];
}>();

// Typed views of studio.data
const questions = computed<QuizQuestion[]>(() =>
    props.studio.type === 'quiz' && Array.isArray(props.studio.data.questions)
        ? (props.studio.data.questions as QuizQuestion[])
        : [],
);

const statements = computed<TrueFalseStatement[]>(() =>
    props.studio.type === 'true_false' &&
    Array.isArray(props.studio.data.statements)
        ? (props.studio.data.statements as TrueFalseStatement[])
        : [],
);

const blankItems = computed<FillBlankItem[]>(() =>
    props.studio.type === 'fill_blanks' &&
    Array.isArray(props.studio.data.items)
        ? (props.studio.data.items as FillBlankItem[])
        : [],
);

const cards = computed<DialogCardItem[]>(() =>
    props.studio.type === 'dialog_cards' &&
    Array.isArray(props.studio.data.cards)
        ? (props.studio.data.cards as DialogCardItem[])
        : [],
);

const panels = computed<AccordionPanelItem[]>(() =>
    props.studio.type === 'accordion' && Array.isArray(props.studio.data.panels)
        ? (props.studio.data.panels as AccordionPanelItem[])
        : [],
);

// Shared interactive state
const currentIndex = ref(0);
const finished = ref(false);
const finalScore = ref<{ raw: number; max: number } | null>(null);

// Quiz & True/False state
const selectedOption = ref<number | null>(null);
const selectedBool = ref<boolean | null>(null);
const checked = ref(false);
const stepCorrect = ref(false);
const collectedAnswers = ref<StudioCompleteAnswer[]>([]);
const correctCount = ref(0);

// Fill-in-the-blanks state
type BlankSegment =
    | { kind: 'text'; value: string }
    | { kind: 'blank'; index: number; accepted: string[] };

const parsedBlankItems = computed(() =>
    blankItems.value.map((item) => {
        const segments: BlankSegment[] = [];
        const regex = /\*([^*]+)\*/g;
        let lastIndex = 0;
        let blankIdx = 0;
        let match: RegExpExecArray | null;

        while ((match = regex.exec(item.text)) !== null) {
            if (match.index > lastIndex) {
                segments.push({
                    kind: 'text',
                    value: item.text.slice(lastIndex, match.index),
                });
            }

            const accepted = match[1]
                .split('/')
                .map((s) => s.trim())
                .filter((s) => s !== '');

            segments.push({
                kind: 'blank',
                index: blankIdx++,
                accepted,
            });
            lastIndex = regex.lastIndex;
        }

        if (lastIndex < item.text.length) {
            segments.push({
                kind: 'text',
                value: item.text.slice(lastIndex),
            });
        }

        return {
            text: item.text,
            hint: item.hint,
            segments,
            blankCount: blankIdx,
        };
    }),
);

const blankInputs = ref<Record<string, string>>({});
const blanksChecked = ref(false);
const showHintIndex = ref<number | null>(null);

// Dialog Cards state
const cardFlipped = ref(false);
const showCardTip = ref(false);
const masteredCards = ref<number[]>([]);

// Accordion state
const openPanels = ref<number[]>([0]);
const readPanels = ref<number[]>([0]);

// Restore saved Content Resume state if present
function hydrateInitialState(): void {
    if (!props.initialState) {
        return;
    }

    try {
        const parsed = JSON.parse(props.initialState) as Record<
            string,
            unknown
        >;

        if (typeof parsed.currentIndex === 'number') {
            const maxIdx = Math.max(
                0,
                (props.studio.type === 'quiz'
                    ? questions.value.length
                    : props.studio.type === 'true_false'
                      ? statements.value.length
                      : cards.value.length) - 1,
            );
            currentIndex.value = Math.min(
                maxIdx,
                Math.max(0, parsed.currentIndex),
            );
        }

        if (typeof parsed.correctCount === 'number') {
            correctCount.value = Math.max(0, parsed.correctCount);
        }

        if (Array.isArray(parsed.collectedAnswers)) {
            collectedAnswers.value =
                parsed.collectedAnswers as StudioCompleteAnswer[];
        }

        if (
            parsed.blankInputs &&
            typeof parsed.blankInputs === 'object' &&
            !Array.isArray(parsed.blankInputs)
        ) {
            blankInputs.value = parsed.blankInputs as Record<string, string>;
        }

        if (Array.isArray(parsed.masteredCards)) {
            masteredCards.value = parsed.masteredCards as number[];
        }

        if (Array.isArray(parsed.readPanels)) {
            readPanels.value = parsed.readPanels as number[];
        }
    } catch {
        // Ignore invalid saved state.
    }
}

hydrateInitialState();

function persistState(): void {
    emit(
        'stateChange',
        JSON.stringify({
            currentIndex: currentIndex.value,
            correctCount: correctCount.value,
            collectedAnswers: collectedAnswers.value,
            blankInputs: blankInputs.value,
            masteredCards: masteredCards.value,
            readPanels: readPanels.value,
        }),
    );
}

watch(
    () => props.initialState,
    () => {
        hydrateInitialState();
    },
);

const totalSteps = computed(() => {
    switch (props.studio.type) {
        case 'quiz':
            return questions.value.length;
        case 'true_false':
            return statements.value.length;
        case 'fill_blanks':
            return parsedBlankItems.value.reduce(
                (acc, it) => acc + it.blankCount,
                0,
            );
        case 'dialog_cards':
            return cards.value.length;
        case 'accordion':
            return panels.value.length;
        default:
            return 1;
    }
});

const progressPercent = computed(() => {
    if (finished.value) {
        return 100;
    }

    if (props.studio.type === 'accordion') {
        return panels.value.length > 0
            ? Math.round((readPanels.value.length / panels.value.length) * 100)
            : 0;
    }

    if (props.studio.type === 'fill_blanks') {
        const total = totalSteps.value;

        if (total === 0) {
            return 0;
        }

        const filled = Object.values(blankInputs.value).filter(
            (v) => v.trim() !== '',
        ).length;

        return Math.min(100, Math.round((filled / total) * 100));
    }

    const total = Math.max(1, totalSteps.value);

    return Math.min(100, Math.round((currentIndex.value / total) * 100));
});

// Quiz handlers
const currentQuiz = computed(() => questions.value[currentIndex.value] ?? null);

function checkQuiz(): void {
    const q = currentQuiz.value;

    if (!q || selectedOption.value === null) {
        return;
    }

    const isRight = selectedOption.value === q.correctIndex;
    checked.value = true;
    stepCorrect.value = isRight;

    if (isRight) {
        correctCount.value += 1;
    }

    collectedAnswers.value.push({
        sub_content_id: `quiz-${currentIndex.value}`,
        question: q.question,
        response: q.options[selectedOption.value] ?? '',
        correct_pattern: q.options[q.correctIndex] ?? '',
        raw_score: isRight ? 1 : 0,
        max_score: 1,
        is_correct: isRight,
    });

    persistState();
}

function nextQuiz(): void {
    if (currentIndex.value + 1 < questions.value.length) {
        currentIndex.value += 1;
        selectedOption.value = null;
        checked.value = false;
        stepCorrect.value = false;
        persistState();

        return;
    }

    finishActivity(correctCount.value, questions.value.length);
}

// True/False handlers
const currentStatement = computed(
    () => statements.value[currentIndex.value] ?? null,
);

function checkTrueFalse(): void {
    const s = currentStatement.value;

    if (!s || selectedBool.value === null) {
        return;
    }

    const isRight = selectedBool.value === s.isTrue;
    checked.value = true;
    stepCorrect.value = isRight;

    if (isRight) {
        correctCount.value += 1;
    }

    collectedAnswers.value.push({
        sub_content_id: `tf-${currentIndex.value}`,
        question: s.statement,
        response: selectedBool.value ? 'Benar' : 'Salah',
        correct_pattern: s.isTrue ? 'Benar' : 'Salah',
        raw_score: isRight ? 1 : 0,
        max_score: 1,
        is_correct: isRight,
    });

    persistState();
}

function nextTrueFalse(): void {
    if (currentIndex.value + 1 < statements.value.length) {
        currentIndex.value += 1;
        selectedBool.value = null;
        checked.value = false;
        stepCorrect.value = false;
        persistState();

        return;
    }

    finishActivity(correctCount.value, statements.value.length);
}

// Fill-in-the-blanks handlers
function blankKey(itemIdx: number, blankIdx: number): string {
    return `${itemIdx}:${blankIdx}`;
}

function isBlankRight(
    itemIdx: number,
    blankIdx: number,
    accepted: string[],
): boolean {
    const given = (blankInputs.value[blankKey(itemIdx, blankIdx)] ?? '')
        .trim()
        .toLowerCase();

    return accepted.some((a) => a.toLowerCase() === given);
}

function checkBlanks(): void {
    blanksChecked.value = true;
    const answers: StudioCompleteAnswer[] = [];
    let raw = 0;
    let max = 0;

    parsedBlankItems.value.forEach((item, itemIdx) => {
        item.segments.forEach((seg) => {
            if (seg.kind !== 'blank') {
                return;
            }

            max += 1;
            const given = (
                blankInputs.value[blankKey(itemIdx, seg.index)] ?? ''
            ).trim();
            const ok = isBlankRight(itemIdx, seg.index, seg.accepted);

            if (ok) {
                raw += 1;
            }

            answers.push({
                sub_content_id: `blank-${itemIdx}-${seg.index}`,
                question: item.text.replace(/\*[^*]+\*/g, '_____'),
                response: given || '(kosong)',
                correct_pattern: seg.accepted.join(' / '),
                raw_score: ok ? 1 : 0,
                max_score: 1,
                is_correct: ok,
            });
        });
    });

    collectedAnswers.value = answers;
    finishActivity(raw, Math.max(1, max));
}

// Dialog Cards handlers
const currentCard = computed(() => cards.value[currentIndex.value] ?? null);

function rateCard(mastered: boolean): void {
    const card = currentCard.value;

    if (!card) {
        return;
    }

    if (mastered && !masteredCards.value.includes(currentIndex.value)) {
        masteredCards.value.push(currentIndex.value);
    }

    collectedAnswers.value.push({
        sub_content_id: `card-${currentIndex.value}`,
        question: card.front,
        response: mastered ? 'Sudah paham' : 'Perlu diulang',
        correct_pattern: card.back,
        raw_score: mastered ? 1 : 0,
        max_score: 1,
        is_correct: mastered,
    });

    if (currentIndex.value + 1 < cards.value.length) {
        currentIndex.value += 1;
        cardFlipped.value = false;
        showCardTip.value = false;
        persistState();

        return;
    }

    finishActivity(masteredCards.value.length, Math.max(1, cards.value.length));
}

// Accordion handlers
function togglePanel(idx: number): void {
    if (openPanels.value.includes(idx)) {
        openPanels.value = openPanels.value.filter((i) => i !== idx);
    } else {
        openPanels.value.push(idx);
    }

    if (!readPanels.value.includes(idx)) {
        readPanels.value.push(idx);
    }

    persistState();
}

function finishAccordion(): void {
    const total = Math.max(1, panels.value.length);
    const read = readPanels.value.length;

    collectedAnswers.value = panels.value.map((p, idx) => ({
        sub_content_id: `accordion-${idx}`,
        question: p.title,
        response: readPanels.value.includes(idx) ? 'Dibaca' : 'Belum dibuka',
        correct_pattern: 'Dibaca',
        raw_score: readPanels.value.includes(idx) ? 1 : 0,
        max_score: 1,
        is_correct: readPanels.value.includes(idx),
    }));

    finishActivity(read, total);
}

function finishActivity(raw: number, max: number): void {
    finished.value = true;
    finalScore.value = { raw, max };
    emit('stateChange', '');
    emit('complete', {
        raw,
        max,
        answers: [...collectedAnswers.value],
    });
}

function restart(): void {
    currentIndex.value = 0;
    finished.value = false;
    finalScore.value = null;
    selectedOption.value = null;
    selectedBool.value = null;
    checked.value = false;
    stepCorrect.value = false;
    collectedAnswers.value = [];
    correctCount.value = 0;
    blankInputs.value = {};
    blanksChecked.value = false;
    cardFlipped.value = false;
    showCardTip.value = false;
    masteredCards.value = [];
    openPanels.value = [0];
    readPanels.value = [0];
    persistState();
}
</script>

<template>
    <div class="grid gap-5 p-2 sm:p-4" data-test="h5p-studio-player">
        <!-- Duolingo-style Top Progress Bar -->
        <div class="flex items-center gap-3">
            <div class="h-4 flex-1 overflow-hidden rounded-full bg-muted p-0.5">
                <div
                    class="relative h-full rounded-full bg-emerald-500 transition-all duration-500"
                    :style="{ width: `${Math.max(6, progressPercent)}%` }"
                >
                    <div class="mx-2 mt-0.5 h-1 rounded-full bg-white/40" />
                </div>
            </div>
            <span
                class="shrink-0 rounded-xl bg-emerald-100 px-2.5 py-0.5 text-xs font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
            >
                {{ progressPercent }}%
            </span>
        </div>

        <!-- FINISHED CELEBRATION SCREEN -->
        <div
            v-if="finished && finalScore"
            class="grid justify-items-center gap-4 rounded-3xl border-2 border-b-4 border-emerald-400 bg-gradient-to-b from-emerald-50 to-background p-8 text-center dark:border-emerald-800 dark:from-emerald-950/40"
            data-test="studio-finished"
        >
            <span
                class="flex size-16 items-center justify-center rounded-3xl border-2 border-b-4 border-amber-500 bg-amber-400 text-amber-950 shadow-sm"
            >
                <Trophy class="size-8" />
            </span>
            <div>
                <h3 class="text-xl font-extrabold tracking-tight">
                    Aktivitas Selesai!
                </h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    Kamu berhasil memperoleh skor
                    <strong class="text-emerald-600 dark:text-emerald-400"
                        >{{ finalScore.raw }}/{{ finalScore.max }}</strong
                    >
                    ({{
                        Math.round(
                            (finalScore.raw / Math.max(1, finalScore.max)) *
                                100,
                        )
                    }}%).
                </p>
            </div>
            <button
                type="button"
                class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-5 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                data-test="studio-restart"
                @click="restart"
            >
                <RotateCcw class="size-4" />
                Ulangi Aktivitas
            </button>
        </div>

        <!-- 1. QUIZ MODE -->
        <div
            v-else-if="studio.type === 'quiz' && currentQuiz"
            class="grid gap-4"
        >
            <div class="flex items-center justify-between text-xs">
                <span
                    class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-100 px-2.5 py-1 font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                >
                    <HelpCircle class="size-3.5" />
                    Soal {{ currentIndex + 1 }} dari {{ questions.length }}
                </span>
            </div>

            <h3
                class="text-lg font-extrabold tracking-tight text-foreground sm:text-xl"
            >
                {{ currentQuiz.question }}
            </h3>

            <div class="grid gap-2.5">
                <button
                    v-for="(opt, idx) in currentQuiz.options"
                    :key="idx"
                    type="button"
                    :disabled="checked"
                    class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-b-4 px-4 py-3.5 text-left text-sm font-bold transition-all active:translate-y-0.5 active:border-b-2 disabled:cursor-default disabled:active:translate-y-0"
                    :class="
                        checked && idx === currentQuiz.correctIndex
                            ? 'border-emerald-500 bg-emerald-50 text-emerald-900 dark:border-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-200'
                            : checked &&
                                selectedOption === idx &&
                                idx !== currentQuiz.correctIndex
                              ? 'border-rose-500 bg-rose-50 text-rose-900 dark:border-rose-600 dark:bg-rose-950/50 dark:text-rose-200'
                              : selectedOption === idx
                                ? 'border-sky-500 bg-sky-50 text-sky-900 dark:border-sky-600 dark:bg-sky-950/50 dark:text-sky-200'
                                : 'border-border bg-background hover:bg-muted/40'
                    "
                    :data-test="`studio-option-${idx}`"
                    @click="selectedOption = idx"
                >
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-xl border-2 text-xs font-extrabold"
                        :class="
                            checked && idx === currentQuiz.correctIndex
                                ? 'border-emerald-500 bg-emerald-500 text-white'
                                : checked &&
                                    selectedOption === idx &&
                                    idx !== currentQuiz.correctIndex
                                  ? 'border-rose-500 bg-rose-500 text-white'
                                  : selectedOption === idx
                                    ? 'border-sky-500 bg-sky-500 text-white'
                                    : 'border-border bg-muted/40 text-muted-foreground'
                        "
                    >
                        {{ String.fromCharCode(65 + idx) }}
                    </span>
                    <span class="flex-1">{{ opt }}</span>
                    <CheckCircle2
                        v-if="checked && idx === currentQuiz.correctIndex"
                        class="size-5 shrink-0 text-emerald-500"
                    />
                    <XCircle
                        v-else-if="
                            checked &&
                            selectedOption === idx &&
                            idx !== currentQuiz.correctIndex
                        "
                        class="size-5 shrink-0 text-rose-500"
                    />
                </button>
            </div>

            <!-- Feedback Banner -->
            <div
                v-if="checked"
                class="flex items-start gap-3 rounded-2xl border-2 p-4 text-sm"
                :class="
                    stepCorrect
                        ? 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
                        : 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200'
                "
            >
                <CheckCircle2
                    v-if="stepCorrect"
                    class="mt-0.5 size-5 shrink-0 text-emerald-600"
                />
                <XCircle v-else class="mt-0.5 size-5 shrink-0 text-rose-600" />
                <div>
                    <p class="font-extrabold">
                        {{
                            stepCorrect
                                ? 'Hebat! Jawaban benar!'
                                : 'Belum tepat!'
                        }}
                    </p>
                    <p v-if="!stepCorrect" class="mt-0.5 text-xs">
                        Jawaban benar:
                        <strong>{{
                            currentQuiz.options[currentQuiz.correctIndex]
                        }}</strong>
                    </p>
                    <p
                        v-if="currentQuiz.explanation"
                        class="mt-1 text-xs opacity-90"
                    >
                        {{ currentQuiz.explanation }}
                    </p>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    v-if="!checked"
                    type="button"
                    :disabled="selectedOption === null"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2 disabled:cursor-not-allowed disabled:opacity-40"
                    data-test="studio-check"
                    @click="checkQuiz"
                >
                    <Check class="size-4" />
                    Periksa Jawaban
                </button>
                <button
                    v-else
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                    data-test="studio-next"
                    @click="nextQuiz"
                >
                    {{
                        currentIndex + 1 < questions.length
                            ? 'Soal Berikutnya'
                            : 'Selesai & Simpan Skor'
                    }}
                    <ArrowRight class="size-4" />
                </button>
            </div>
        </div>

        <!-- 2. TRUE / FALSE MODE -->
        <div
            v-else-if="studio.type === 'true_false' && currentStatement"
            class="grid gap-4"
        >
            <span
                class="w-fit rounded-xl bg-sky-100 px-2.5 py-1 text-xs font-extrabold text-sky-800 dark:bg-sky-950 dark:text-sky-300"
            >
                Pernyataan {{ currentIndex + 1 }} dari {{ statements.length }}
            </span>

            <div
                class="rounded-2xl border-2 border-border bg-muted/20 p-5 text-lg font-extrabold text-foreground"
            >
                {{ currentStatement.statement }}
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <button
                    type="button"
                    :disabled="checked"
                    class="flex cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-b-4 py-4 text-base font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                    :class="
                        selectedBool === true
                            ? 'border-emerald-600 bg-emerald-500 text-white'
                            : 'border-border bg-background text-foreground hover:bg-emerald-50 dark:hover:bg-emerald-950/30'
                    "
                    data-test="studio-tf-true"
                    @click="selectedBool = true"
                >
                    <Check class="size-5" />
                    Benar
                </button>
                <button
                    type="button"
                    :disabled="checked"
                    class="flex cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-b-4 py-4 text-base font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                    :class="
                        selectedBool === false
                            ? 'border-rose-600 bg-rose-500 text-white'
                            : 'border-border bg-background text-foreground hover:bg-rose-50 dark:hover:bg-rose-950/30'
                    "
                    data-test="studio-tf-false"
                    @click="selectedBool = false"
                >
                    <X class="size-5" />
                    Salah
                </button>
            </div>

            <div
                v-if="checked"
                class="rounded-2xl border-2 p-4 text-sm"
                :class="
                    stepCorrect
                        ? 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
                        : 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200'
                "
            >
                <p class="font-extrabold">
                    {{
                        stepCorrect
                            ? 'Tepat sekali!'
                            : `Kurang tepat! Pernyataan ini ${currentStatement.isTrue ? 'Benar' : 'Salah'}.`
                    }}
                </p>
                <p
                    v-if="currentStatement.explanation"
                    class="mt-1 text-xs opacity-90"
                >
                    {{ currentStatement.explanation }}
                </p>
            </div>

            <div class="flex justify-end">
                <button
                    v-if="!checked"
                    type="button"
                    :disabled="selectedBool === null"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2 disabled:opacity-40"
                    data-test="studio-check"
                    @click="checkTrueFalse"
                >
                    <Check class="size-4" />
                    Periksa Jawaban
                </button>
                <button
                    v-else
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-sky-600 bg-sky-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-sky-400 active:translate-y-0.5 active:border-b-2"
                    data-test="studio-next"
                    @click="nextTrueFalse"
                >
                    {{
                        currentIndex + 1 < statements.length
                            ? 'Lanjut'
                            : 'Selesai & Simpan Skor'
                    }}
                    <ArrowRight class="size-4" />
                </button>
            </div>
        </div>

        <!-- 3. FILL IN THE BLANKS MODE -->
        <div v-else-if="studio.type === 'fill_blanks'" class="grid gap-4">
            <article
                v-for="(item, itemIdx) in parsedBlankItems"
                :key="itemIdx"
                class="grid gap-2.5 rounded-2xl border-2 border-border bg-background p-4"
            >
                <div class="flex flex-wrap items-center gap-1.5 leading-loose">
                    <template v-for="(seg, sIdx) in item.segments" :key="sIdx">
                        <span
                            v-if="seg.kind === 'text'"
                            class="text-sm font-semibold text-foreground"
                            >{{ seg.value }}</span
                        >
                        <input
                            v-else
                            v-model="blankInputs[blankKey(itemIdx, seg.index)]"
                            type="text"
                            placeholder="..."
                            class="h-8 w-36 rounded-xl border-2 px-2.5 text-center text-sm font-extrabold focus:border-amber-500 focus:outline-none"
                            :class="
                                blanksChecked
                                    ? isBlankRight(
                                          itemIdx,
                                          seg.index,
                                          seg.accepted,
                                      )
                                        ? 'border-emerald-500 bg-emerald-50 text-emerald-800'
                                        : 'border-rose-500 bg-rose-50 text-rose-800'
                                    : 'border-amber-300 bg-amber-50/40 dark:border-amber-800 dark:bg-amber-950/30'
                            "
                            @input="persistState"
                        />
                    </template>
                </div>

                <div v-if="item.hint" class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1 text-xs font-bold text-amber-700 hover:underline dark:text-amber-300"
                        @click="
                            showHintIndex =
                                showHintIndex === itemIdx ? null : itemIdx
                        "
                    >
                        <Lightbulb class="size-3.5" />
                        {{
                            showHintIndex === itemIdx
                                ? 'Sembunyikan petunjuk'
                                : 'Lihat petunjuk'
                        }}
                    </button>
                    <span
                        v-if="showHintIndex === itemIdx"
                        class="text-xs text-muted-foreground"
                        >— {{ item.hint }}</span
                    >
                </div>
            </article>

            <div class="flex justify-end">
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="studio-check-blanks"
                    @click="checkBlanks"
                >
                    <Check class="size-4" />
                    Periksa Semua Isian
                </button>
            </div>
        </div>

        <!-- 4. DIALOG CARDS (FLASHCARDS) MODE -->
        <div
            v-else-if="studio.type === 'dialog_cards' && currentCard"
            class="grid gap-4"
        >
            <div class="flex items-center justify-between text-xs">
                <span
                    class="rounded-xl bg-violet-100 px-2.5 py-1 font-extrabold text-violet-800 dark:bg-violet-950 dark:text-violet-300"
                >
                    Kartu {{ currentIndex + 1 }} dari {{ cards.length }}
                </span>
                <span class="font-bold text-emerald-600">
                    Dikuasai: {{ masteredCards.length }}/{{ cards.length }}
                </span>
            </div>

            <button
                type="button"
                class="grid min-h-48 cursor-pointer place-items-center rounded-3xl border-2 border-b-4 p-8 text-center transition-all active:translate-y-0.5 active:border-b-2"
                :class="
                    cardFlipped
                        ? 'border-emerald-400 bg-emerald-50/70 dark:border-emerald-800 dark:bg-emerald-950/30'
                        : 'border-violet-400 bg-violet-50/70 dark:border-violet-800 dark:bg-violet-950/30'
                "
                data-test="studio-flip-card"
                @click="cardFlipped = !cardFlipped"
            >
                <div class="grid gap-2">
                    <span
                        class="mx-auto rounded-full px-3 py-0.5 text-[11px] font-extrabold uppercase"
                        :class="
                            cardFlipped
                                ? 'bg-emerald-500 text-white'
                                : 'bg-violet-500 text-white'
                        "
                    >
                        {{
                            cardFlipped
                                ? 'Jawaban / Definisi'
                                : 'Ketuk untuk membalik kartu'
                        }}
                    </span>
                    <p
                        class="text-xl font-extrabold tracking-tight text-foreground"
                    >
                        {{ cardFlipped ? currentCard.back : currentCard.front }}
                    </p>
                </div>
            </button>

            <div v-if="currentCard.tip && !cardFlipped" class="text-center">
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1 text-xs font-bold text-violet-700 hover:underline dark:text-violet-300"
                    @click="showCardTip = !showCardTip"
                >
                    <Lightbulb class="size-3.5" />
                    {{ showCardTip ? currentCard.tip : 'Lihat petunjuk' }}
                </button>
            </div>

            <div v-if="cardFlipped" class="grid gap-2.5 sm:grid-cols-2">
                <button
                    type="button"
                    class="cursor-pointer rounded-2xl border-2 border-b-4 border-amber-500 bg-amber-400 py-3 text-sm font-extrabold text-amber-950 transition-all hover:bg-amber-300 active:translate-y-0.5 active:border-b-2"
                    @click="rateCard(false)"
                >
                    Perlu Diulang
                </button>
                <button
                    type="button"
                    class="cursor-pointer rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 py-3 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="studio-card-mastered"
                    @click="rateCard(true)"
                >
                    Sudah Paham!
                </button>
            </div>
        </div>

        <!-- 5. ACCORDION MODE -->
        <div v-else-if="studio.type === 'accordion'" class="grid gap-3">
            <article
                v-for="(panel, idx) in panels"
                :key="idx"
                class="overflow-hidden rounded-2xl border-2 border-b-4 border-border bg-background"
            >
                <button
                    type="button"
                    class="flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3.5 text-left font-extrabold transition hover:bg-muted/30"
                    @click="togglePanel(idx)"
                >
                    <span class="flex items-center gap-2.5">
                        <span
                            class="flex size-7 shrink-0 items-center justify-center rounded-xl text-xs"
                            :class="
                                readPanels.includes(idx)
                                    ? 'bg-emerald-500 text-white'
                                    : 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300'
                            "
                        >
                            <Check
                                v-if="readPanels.includes(idx)"
                                class="size-3.5"
                            />
                            <BookOpen v-else class="size-3.5" />
                        </span>
                        <span class="text-sm">{{ panel.title }}</span>
                    </span>
                    <ChevronUp
                        v-if="openPanels.includes(idx)"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <ChevronDown
                        v-else
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </button>
                <div
                    v-if="openPanels.includes(idx)"
                    class="border-t-2 border-border bg-muted/20 px-4 py-3.5 text-sm whitespace-pre-line text-foreground"
                >
                    {{ panel.content }}
                </div>
            </article>

            <div class="flex justify-end">
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-6 py-2.5 text-sm font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="studio-finish-accordion"
                    @click="finishAccordion"
                >
                    <Sparkles class="size-4" />
                    Tandai Selesai Membaca ({{ readPanels.length }}/{{
                        panels.length
                    }})
                </button>
            </div>
        </div>
    </div>
</template>
