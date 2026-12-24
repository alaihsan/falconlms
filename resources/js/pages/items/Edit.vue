<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { LayoutGrid, Paperclip, Plus, Sparkles, Upload, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import H5pEditorController from '@/actions/App/Http/Controllers/Addons/H5pEditorController';
import ItemController from '@/actions/App/Http/Controllers/Content/ItemController';
import AttachmentList from '@/components/content/AttachmentList.vue';
import H5pEditorFrame from '@/components/content/H5pEditorFrame.vue';
import type { H5pContent } from '@/components/content/H5pEditorFrame.vue';
import type { H5pEffectiveSettings } from '@/components/content/H5pPlayer.vue';
import H5pStudioEditor from '@/components/content/H5pStudioEditor.vue';
import type {
    StudioPayload,
    StudioType,
} from '@/components/content/H5pStudioEditor.vue';
import H5pTypePicker from '@/components/content/H5pTypePicker.vue';
import type { H5pType } from '@/components/content/H5pTypePicker.vue';
import RichEditor from '@/components/content/RichEditor.vue';
import DueDateHints from '@/components/content/DueDateHints.vue';
import InputError from '@/components/InputError.vue';
import DestinationPicker from '@/components/new/DestinationPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { UnfinishedError } from '@/lib/h5p';
import type {
    Attachment,
    Destination,
    ItemType,
    SpaceRef,
    Topic,
} from '@/types';

const props = defineProps<{
    mode: 'create' | 'edit';
    type: ItemType;
    space: SpaceRef;
    /** Where new content starts out (create mode only). */
    folder?: { id: number; name: string } | null;
    topic?: { id: number; name: string } | null;
    folderId: number | null;
    topicId: number | null;
    topics: Topic[];
    h5pDefaults?: H5pEffectiveSettings | null;
    h5pStudio?: { type: StudioType; data: Record<string, unknown> } | null;
    h5pTypes?: H5pType[];
    /** The activity can be opened in the full editor. */
    h5pEditable?: boolean;
    item: {
        id: number;
        title: string;
        body: string | null;
        url: string | null;
        dueAt: string | null;
        scheduledAt?: string | null;
        maxPoints: number | null;
        isPublished: boolean;
        isScheduled?: boolean;
        attachments: Attachment[];
        h5pName?: string | null;
        h5pLibrary?: string | null;
    } | null;
    cancelUrl: string;
}>();

// New content can be saved somewhere else than where "+ Baru" was pressed.
const destination = ref<Destination>({
    space: props.space,
    folder: props.folder ?? null,
    topic: props.topic ?? null,
});
const isCourse = computed(
    () =>
        (props.mode === 'create' ? destination.value.space : props.space)
            .kind === 'course',
);
const isTeacher = usePage().props.auth.user?.role === 'teacher';
const typeLabel = {
    material: 'Materi',
    assignment: 'Tugas',
    h5p: 'Konten H5P',
    link: 'Tautan',
    file: 'File',
}[props.type];

const resumeLocked = computed(
    () =>
        props.h5pDefaults?.resume_mode === 'always' ||
        props.h5pDefaults?.resume_mode === 'never',
);

const hasH5pTypes = computed(() =>
    (props.h5pTypes ?? []).some((type) => type.library !== null),
);
const h5pSource = ref<'editor' | 'studio' | 'upload'>(
    props.h5pStudio
        ? 'studio'
        : props.h5pEditable || (props.mode === 'create' && hasH5pTypes.value)
          ? 'editor'
          : props.mode === 'create'
            ? 'studio'
            : 'upload',
);
const h5pSources = [
    {
        id: 'editor',
        label: 'Semua Jenis',
        icon: LayoutGrid,
        active: 'border-violet-600 bg-violet-500 text-white',
    },
    {
        id: 'studio',
        label: 'Buat Cepat',
        icon: Sparkles,
        active: 'border-emerald-600 bg-emerald-500 text-white',
    },
    {
        id: 'upload',
        label: 'Unggah .h5p',
        icon: Upload,
        active: 'border-sky-600 bg-sky-500 text-white',
    },
] as const;

const h5pType = ref<H5pType | null>(null);
const editExisting = ref(props.h5pEditable === true && !props.h5pStudio);
const h5pEditorUrl = computed(() => {
    if (h5pType.value?.library) {
        return H5pEditorController.show.url({
            query: { library: h5pType.value.library },
        });
    }

    return editExisting.value && props.item
        ? H5pEditorController.show.url({ query: { item: props.item.id } })
        : null;
});
const h5pEditor = ref<InstanceType<typeof H5pEditorFrame> | null>(null);
const h5pError = ref('');
const collecting = ref(false);

function changeH5pType(): void {
    if (window.confirm('Ganti jenis? Isi yang belum disimpan akan hilang.')) {
        h5pType.value = null;
        editExisting.value = false;
        h5pError.value = '';
    }
}

const studioPayload = ref<StudioPayload | null>(null);

const form = useForm({
    type: props.mode === 'create' ? props.type : undefined,
    title: props.item?.title ?? '',
    body: props.item?.body ?? '',
    url: props.item?.url ?? '',
    due_at: props.item?.dueAt ?? '',
    scheduled_at: props.item?.scheduledAt ?? '',
    max_points:
        props.item?.maxPoints?.toString() ??
        (props.type === 'assignment' || props.type === 'h5p' ? '100' : ''),
    topic_id: props.space.kind === 'course' ? props.topicId : undefined,
    h5p_file: null as File | null,
    h5p_studio: '' as string,
    h5p_settings: {
        scoring_mode: props.h5pDefaults?.scoring_mode ?? 'best',
        max_attempts:
            props.h5pDefaults?.max_attempts !== null &&
            props.h5pDefaults?.max_attempts !== undefined
                ? String(props.h5pDefaults.max_attempts)
                : '',
        resume_enabled: props.h5pDefaults?.resume_enabled ?? true,
        allow_download: props.h5pDefaults?.allow_download ?? true,
        show_copyright: props.h5pDefaults?.show_copyright ?? true,
        show_attempts: props.h5pDefaults?.show_attempts ?? true,
        show_learner_report: props.h5pDefaults?.show_learner_report ?? true,
    },
    files: [] as File[],
    links: [] as string[],
    remove_attachments: [] as number[],
    also_save_to_library: false,
    publish: false,
});

const existing = computed(() =>
    (props.item?.attachments ?? []).filter(
        (a) => !form.remove_attachments.includes(a.id),
    ),
);
const newLink = ref('');
const fileInput = ref<HTMLInputElement | null>(null);

function setH5pFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.h5p_file = input.files?.[0] ?? null;
}

function addFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.files.push(...Array.from(input.files ?? []));
    input.value = '';
}

function addLink(): void {
    const url = newLink.value.trim();

    if (url !== '') {
        form.links.push(url);
        newLink.value = '';
    }
}

function normalizedH5pSettings(
    raw: typeof form.h5p_settings,
): Record<string, unknown> | undefined {
    if (props.type !== 'h5p') {
        return undefined;
    }

    return {
        scoring_mode: raw.scoring_mode,
        max_attempts:
            raw.max_attempts.trim() === '' ? null : Number(raw.max_attempts),
        resume_enabled: raw.resume_enabled,
        allow_download: raw.allow_download,
        show_copyright: raw.show_copyright,
        show_attempts: raw.show_attempts,
        show_learner_report: raw.show_learner_report,
    };
}

function serializedStudioPayload(): string | undefined {
    if (
        props.type !== 'h5p' ||
        h5pSource.value !== 'studio' ||
        !studioPayload.value
    ) {
        return undefined;
    }

    return JSON.stringify(studioPayload.value);
}

async function submit(publish: boolean): Promise<void> {
    if (collecting.value || form.processing) {
        return;
    }

    let content: H5pContent | undefined;
    h5pError.value = '';

    if (props.type === 'h5p' && h5pSource.value === 'editor') {
        if (h5pEditor.value) {
            collecting.value = true;

            try {
                // A draft may be unfinished, what students see may not.
                content = await h5pEditor.value.collect(
                    isCourse.value && !publish,
                );
            } catch (error) {
                h5pError.value =
                    error instanceof UnfinishedError
                        ? 'Lengkapi kolom yang bertanda merah.'
                        : error instanceof Error
                          ? error.message
                          : String(error);

                if (
                    !(error instanceof UnfinishedError) ||
                    !window.confirm(
                        'Masih ada kolom wajib yang kosong (bertanda merah). Tetap simpan?',
                    )
                ) {
                    return;
                }

                try {
                    content = await h5pEditor.value.collect(true);
                    h5pError.value = '';
                } catch (retryError) {
                    h5pError.value = String(retryError);

                    return;
                }
            } finally {
                collecting.value = false;
            }
        } else if (props.mode === 'create' || !props.h5pStudio) {
            h5pError.value = 'Pilih jenis aktivitasnya dulu.';

            return;
        }
    }

    form.publish = publish;

    if (props.mode === 'create') {
        const target = destination.value;
        const inCourse = target.space.kind === 'course';

        form.transform((data) => ({
            ...data,
            h5p_file:
                props.type === 'h5p' && h5pSource.value === 'upload'
                    ? data.h5p_file
                    : undefined,
            h5p_studio: serializedStudioPayload(),
            h5p_content: content,
            h5p_settings: normalizedH5pSettings(data.h5p_settings),
            folder_id: inCourse ? undefined : (target.folder?.id ?? null),
            topic_id: inCourse ? (target.topic?.id ?? null) : undefined,
            scheduled_at:
                inCourse && !publish && data.scheduled_at
                    ? data.scheduled_at
                    : undefined,
            also_save_to_library: inCourse && data.also_save_to_library,
        })).post(ItemController.store.url(target.space.id), {
            forceFormData: true,
        });
    } else if (props.item) {
        form.transform((data) => ({
            ...data,
            h5p_file:
                props.type === 'h5p' && h5pSource.value === 'upload'
                    ? data.h5p_file
                    : undefined,
            h5p_studio: serializedStudioPayload(),
            h5p_content: content,
            h5p_settings: normalizedH5pSettings(data.h5p_settings),
            scheduled_at:
                isCourse.value && !publish
                    ? data.scheduled_at || null
                    : undefined,
            _method: 'put',
        })).post(ItemController.update.url(props.item.id), {
            forceFormData: true,
        });
    }
}
</script>

<template>
    <Head
        :title="
            mode === 'create'
                ? `${typeLabel} baru`
                : `Ubah ${typeLabel.toLowerCase()}`
        "
    />

    <form
        class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6"
        @submit.prevent="submit(!isCourse || item?.isPublished === true)"
    >
        <div>
            <h1 class="text-2xl font-semibold">
                {{
                    mode === 'create'
                        ? `${typeLabel} baru`
                        : `Ubah ${typeLabel.toLowerCase()}`
                }}
            </h1>
            <p v-if="mode === 'edit'" class="text-sm text-muted-foreground">
                Disimpan di {{ space.name }}
            </p>
        </div>

        <DestinationPicker
            v-if="mode === 'create'"
            v-model="destination"
            :accepts="type === 'link' ? 'library' : 'any'"
        />

        <div class="grid gap-2">
            <Label for="title">Judul</Label>
            <Input
                id="title"
                v-model="form.title"
                required
                maxlength="200"
                v-focus
            />
            <InputError :message="form.errors.title" />
        </div>

        <div v-if="type === 'link'" class="grid gap-2">
            <Label for="url">Alamat</Label>
            <Input
                id="url"
                v-model="form.url"
                type="url"
                placeholder="http://"
                required
            />
            <InputError :message="form.errors.url" />
        </div>

        <template v-else>
            <div v-if="type === 'h5p'" class="grid gap-3">
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="source in h5pSources"
                        :key="source.id"
                        type="button"
                        class="flex cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-b-4 px-2 py-2.5 text-xs font-extrabold transition-all active:translate-y-0.5 active:border-b-2"
                        :class="
                            h5pSource === source.id
                                ? source.active
                                : 'border-border bg-background text-muted-foreground hover:bg-muted/40'
                        "
                        :data-test="`h5p-source-${source.id}`"
                        @click="h5pSource = source.id"
                    >
                        <component :is="source.icon" class="size-4 shrink-0" />
                        {{ source.label }}
                    </button>
                </div>

                <!-- Kept alive, so switching tabs never loses work. -->
                <div v-show="h5pSource === 'editor'" class="grid gap-3">
                    <template v-if="h5pEditorUrl">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-bold">
                                {{ h5pType?.title ?? item?.h5pLibrary }}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="h5p-change-type"
                                @click="changeH5pType"
                            >
                                Ganti jenis
                            </Button>
                        </div>
                        <H5pEditorFrame
                            ref="h5pEditor"
                            :key="h5pEditorUrl"
                            :src="h5pEditorUrl"
                            :title="form.title"
                        />
                    </template>
                    <H5pTypePicker
                        v-else-if="hasH5pTypes"
                        :types="h5pTypes ?? []"
                        @select="(type) => (h5pType = type)"
                    />
                    <p
                        v-else
                        class="rounded-2xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground"
                    >
                        Pustaka jenis H5P belum terpasang di server ini. Minta
                        admin memasangnya di Pengaya → H5P. Sementara itu,
                        gunakan Buat Cepat.
                    </p>
                    <InputError
                        :message="
                            h5pError ||
                            Object.entries(form.errors).find(([key]) =>
                                key.startsWith('h5p_content'),
                            )?.[1]
                        "
                        data-test="h5p-error"
                    />
                </div>

                <div v-if="h5pSource === 'studio'" class="grid gap-2">
                    <H5pStudioEditor
                        :initial="h5pStudio ?? null"
                        @change="(payload) => (studioPayload = payload)"
                    />
                    <InputError :message="form.errors.h5p_studio" />
                </div>

                <div
                    v-if="h5pSource === 'upload'"
                    class="grid gap-2 rounded-2xl border-2 border-b-4 border-sky-200 bg-sky-50/40 p-4 dark:border-sky-900 dark:bg-sky-950/20"
                >
                    <Label for="h5p_file">Paket H5P (.h5p)</Label>
                    <p
                        v-if="item?.h5pName"
                        class="text-xs text-muted-foreground"
                    >
                        Paket terpasang:
                        <span class="font-medium text-foreground">{{
                            item.h5pName
                        }}</span>
                        <template v-if="item.h5pLibrary">
                            ({{ item.h5pLibrary }})
                        </template>
                        — pilih berkas baru jika ingin mengganti.
                    </p>
                    <Input
                        id="h5p_file"
                        type="file"
                        accept=".h5p,.zip"
                        :required="mode === 'create' && h5pSource === 'upload'"
                        data-test="h5p-file"
                        @change="setH5pFile"
                    />
                    <p class="text-xs text-muted-foreground">
                        Unggah file <code>.h5p</code> hasil ekspor dari Lumi
                        Desktop atau H5P. Skor siswa dari aktivitas H5P akan
                        otomatis masuk ke Tab Nilai bila poin maksimal diisi.
                    </p>
                    <InputError :message="form.errors.h5p_file" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label>{{
                    type === 'assignment'
                        ? 'Petunjuk'
                        : type === 'h5p'
                          ? 'Keterangan (opsional)'
                          : 'Isi materi'
                }}</Label>
                <RichEditor
                    v-model="form.body"
                    :placeholder="
                        type === 'assignment'
                            ? 'Petunjuk'
                            : type === 'h5p'
                              ? 'Keterangan atau petunjuk pengerjaan H5P'
                              : 'Isi materi'
                    "
                />
                <InputError :message="form.errors.body" />
            </div>

            <div
                v-if="type === 'assignment' || type === 'h5p'"
                class="grid items-start gap-4 sm:grid-cols-2"
            >
                <div class="grid gap-2">
                    <Label for="due_at">Tenggat</Label>
                    <Input
                        id="due_at"
                        v-model="form.due_at"
                        type="datetime-local"
                    />
                    <InputError :message="form.errors.due_at" />
                    <DueDateHints
                        v-if="
                            (mode === 'create' ? destination.space : space)
                                .kind === 'course'
                        "
                        :key="destination.space.id"
                        v-model="form.due_at"
                        :course-id="
                            mode === 'create' ? destination.space.id : space.id
                        "
                        :item-id="item?.id"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="max_points">Poin maksimal</Label>
                    <Input
                        id="max_points"
                        v-model="form.max_points"
                        type="number"
                        min="0"
                        max="1000"
                    />
                    <InputError :message="form.errors.max_points" />
                </div>
            </div>

            <div
                v-if="type === 'h5p'"
                class="grid gap-4 rounded-2xl border-2 border-b-4 border-violet-200 bg-violet-50/40 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                data-test="h5p-settings-panel"
            >
                <div>
                    <p class="text-sm font-extrabold text-foreground">
                        Pengaturan Aktivitas H5P
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Atur aturan penilaian, batas percobaan, Content Resume,
                        dan tampilan player khusus untuk aktivitas ini.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="h5p_scoring_mode">Aturan Nilai</Label>
                        <select
                            id="h5p_scoring_mode"
                            v-model="form.h5p_settings.scoring_mode"
                            class="h-9 rounded-xl border-2 border-input bg-background px-3 text-sm font-semibold"
                            data-test="h5p-scoring-mode"
                        >
                            <option value="best">
                                Skor Terbaik (Best Attempt)
                            </option>
                            <option value="first">
                                Percobaan Pertama (First Attempt)
                            </option>
                            <option value="last">
                                Percobaan Terakhir (Last Attempt)
                            </option>
                            <option value="none">
                                Mode Latihan (Tidak masuk Buku Nilai)
                            </option>
                        </select>
                    </div>

                    <div class="grid gap-1.5">
                        <Label for="h5p_max_attempts"
                            >Batas Percobaan (opsional)</Label
                        >
                        <Input
                            id="h5p_max_attempts"
                            v-model="form.h5p_settings.max_attempts"
                            type="number"
                            min="1"
                            max="100"
                            placeholder="Kosongkan untuk tanpa batas"
                            data-test="h5p-max-attempts"
                        />
                    </div>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        class="flex items-center gap-2 rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                        :class="resumeLocked ? 'opacity-60' : 'cursor-pointer'"
                    >
                        <input
                            v-model="form.h5p_settings.resume_enabled"
                            type="checkbox"
                            :disabled="resumeLocked"
                            class="size-4 accent-emerald-500"
                        />
                        <span>
                            Simpan progres otomatis (Content Resume)
                            <template v-if="resumeLocked">
                                — dikunci admin
                            </template>
                        </span>
                    </label>

                    <label
                        class="flex cursor-pointer items-center gap-2 rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                    >
                        <input
                            v-model="form.h5p_settings.allow_download"
                            type="checkbox"
                            class="size-4 accent-emerald-500"
                        />
                        Izinkan unduh paket .h5p (Reuse)
                    </label>

                    <label
                        class="flex cursor-pointer items-center gap-2 rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                    >
                        <input
                            v-model="form.h5p_settings.show_copyright"
                            type="checkbox"
                            class="size-4 accent-emerald-500"
                        />
                        Tampilkan informasi Hak Cipta
                    </label>

                    <label
                        class="flex cursor-pointer items-center gap-2 rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                    >
                        <input
                            v-model="form.h5p_settings.show_attempts"
                            type="checkbox"
                            class="size-4 accent-emerald-500"
                        />
                        Tampilkan penghitung percobaan
                    </label>

                    <label
                        class="flex cursor-pointer items-center gap-2 rounded-xl border bg-background px-3 py-2 text-xs font-semibold sm:col-span-2"
                    >
                        <input
                            v-model="form.h5p_settings.show_learner_report"
                            type="checkbox"
                            class="size-4 accent-emerald-500"
                        />
                        Tampilkan Riwayat Percobaan Saya (Learner Report) untuk
                        siswa
                    </label>
                </div>
            </div>

            <div v-if="isCourse && mode === 'edit'" class="grid gap-2">
                <Label for="topic">Topik</Label>
                <select
                    id="topic"
                    v-model="form.topic_id"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                >
                    <option :value="null">Tanpa topik</option>
                    <option
                        v-for="topic in topics"
                        :key="topic.id"
                        :value="topic.id"
                    >
                        {{ topic.name }}
                    </option>
                </select>
                <InputError :message="form.errors.topic_id" />
            </div>

            <div class="grid gap-3">
                <Label>Lampiran</Label>
                <AttachmentList
                    v-if="existing.length > 0"
                    :attachments="existing"
                    removable
                    @remove="
                        (attachment) =>
                            form.remove_attachments.push(attachment.id)
                    "
                />
                <ul
                    v-if="form.files.length > 0 || form.links.length > 0"
                    class="grid gap-2"
                >
                    <li
                        v-for="(file, index) in form.files"
                        :key="`f-${index}`"
                        class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                    >
                        <Paperclip class="size-4 text-muted-foreground" />
                        <span class="flex-1 truncate">{{ file.name }}</span>
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-destructive"
                            :aria-label="`Hapus ${file.name}`"
                            @click="form.files.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </button>
                    </li>
                    <li
                        v-for="(link, index) in form.links"
                        :key="`l-${index}`"
                        class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                    >
                        <Paperclip class="size-4 text-muted-foreground" />
                        <span class="flex-1 truncate">{{ link }}</span>
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-destructive"
                            aria-label="Hapus tautan"
                            @click="form.links.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </button>
                    </li>
                </ul>
                <InputError
                    :message="
                        Object.entries(form.errors).find(
                            ([key]) =>
                                key.startsWith('files') ||
                                key.startsWith('links'),
                        )?.[1]
                    "
                />
                <div class="flex flex-wrap gap-2">
                    <input
                        ref="fileInput"
                        type="file"
                        multiple
                        class="hidden"
                        @change="addFiles"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="fileInput?.click()"
                    >
                        <Paperclip /> Lampirkan file
                    </Button>
                    <div class="flex flex-1 gap-2">
                        <Input
                            v-model="newLink"
                            type="url"
                            placeholder="Tambah tautan http://"
                            class="h-8"
                            @keydown.enter.prevent="addLink"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="addLink"
                            ><Plus /> Tautan</Button
                        >
                    </div>
                </div>
            </div>

            <label
                v-if="mode === 'create' && isCourse && isTeacher"
                class="flex items-center gap-2 text-sm"
            >
                <input
                    v-model="form.also_save_to_library"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                Simpan juga ke Pustaka Saya
            </label>
            <div
                v-if="isCourse && !item?.isPublished"
                class="grid gap-1.5 rounded-xl border bg-muted/30 p-4"
            >
                <Label for="scheduled_at">Jadwal terbit (opsional)</Label>
                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        id="scheduled_at"
                        v-model="form.scheduled_at"
                        type="datetime-local"
                        class="max-w-xs"
                        data-test="scheduled-at"
                    />
                    <Button
                        v-if="form.scheduled_at"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="form.scheduled_at = ''"
                    >
                        Hapus jadwal
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    Biarkan kosong untuk menyimpan sebagai draf atau langsung
                    diposting. Konten terjadwal otomatis tampil ke siswa pada
                    waktu tersebut.
                </p>
                <InputError :message="form.errors.scheduled_at" />
            </div>
        </template>

        <div
            class="flex flex-wrap items-center justify-end gap-2 border-t pt-4"
        >
            <Button as-child variant="ghost">
                <Link :href="cancelUrl">Batal</Link>
            </Button>
            <template v-if="isCourse && !item?.isPublished">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing || collecting"
                    data-test="save-draft"
                    @click="submit(false)"
                >
                    {{ form.scheduled_at ? 'Jadwalkan' : 'Simpan draf' }}
                </Button>
                <Button
                    type="button"
                    :disabled="form.processing || collecting"
                    data-test="publish"
                    @click="submit(true)"
                >
                    <Spinner v-if="form.processing" /> Posting sekarang
                </Button>
            </template>
            <Button
                v-else
                type="submit"
                :disabled="form.processing || collecting"
                data-test="save"
            >
                <Spinner v-if="form.processing" /> Simpan
            </Button>
        </div>
    </form>
</template>
