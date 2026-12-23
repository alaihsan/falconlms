<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Paperclip, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ItemController from '@/actions/App/Http/Controllers/Content/ItemController';
import AttachmentList from '@/components/content/AttachmentList.vue';
import RichEditor from '@/components/content/RichEditor.vue';
import InputError from '@/components/InputError.vue';
import DestinationPicker from '@/components/new/DestinationPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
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

function submit(publish: boolean): void {
    form.publish = publish;

    if (props.mode === 'create') {
        const target = destination.value;
        const inCourse = target.space.kind === 'course';

        form.transform((data) => ({
            ...data,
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
            <div
                v-if="type === 'h5p'"
                class="grid gap-2 rounded-xl border bg-muted/30 p-4"
            >
                <Label for="h5p_file">Paket H5P (.h5p)</Label>
                <p v-if="item?.h5pName" class="text-xs text-muted-foreground">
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
                    :required="mode === 'create'"
                    data-test="h5p-file"
                    @change="setH5pFile"
                />
                <p class="text-xs text-muted-foreground">
                    Unggah file <code>.h5p</code> hasil ekspor dari Lumi Desktop
                    atau H5P. Skor siswa dari aktivitas H5P akan otomatis masuk
                    ke Tab Nilai bila poin maksimal diisi.
                </p>
                <InputError :message="form.errors.h5p_file" />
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
                class="grid gap-4 sm:grid-cols-2"
            >
                <div class="grid gap-2">
                    <Label for="due_at">Tenggat</Label>
                    <Input
                        id="due_at"
                        v-model="form.due_at"
                        type="datetime-local"
                    />
                    <InputError :message="form.errors.due_at" />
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
                    :disabled="form.processing"
                    data-test="save-draft"
                    @click="submit(false)"
                >
                    {{ form.scheduled_at ? 'Jadwalkan' : 'Simpan draf' }}
                </Button>
                <Button
                    type="button"
                    :disabled="form.processing"
                    data-test="publish"
                    @click="submit(true)"
                >
                    <Spinner v-if="form.processing" /> Posting sekarang
                </Button>
            </template>
            <Button
                v-else
                type="submit"
                :disabled="form.processing"
                data-test="save"
            >
                <Spinner v-if="form.processing" /> Simpan
            </Button>
        </div>
    </form>
</template>
