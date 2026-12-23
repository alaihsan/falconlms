<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Folder, RotateCcw, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import TrashController from '@/actions/App/Http/Controllers/Content/TrashController';
import ItemIcon from '@/components/content/ItemIcon.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import type { ItemSummary } from '@/types';

type TrashedFolder = {
    id: number;
    name: string;
    place: string;
    deletedAt: string | null;
};

type TrashedItem = ItemSummary & {
    place: string;
    deletedAt: string | null;
};

const props = defineProps<{
    folders: TrashedFolder[];
    items: TrashedItem[];
}>();

const isEmpty = computed(
    () => props.folders.length === 0 && props.items.length === 0,
);

function restoreFolder(id: number): void {
    router.post(
        TrashController.restoreFolder.url(id),
        {},
        { preserveScroll: true },
    );
}

function destroyFolder(folder: TrashedFolder): void {
    if (
        !confirm(
            `Hapus permanen folder "${folder.name}" beserta seluruh isinya? Tindakan ini tidak bisa dibatalkan.`,
        )
    ) {
        return;
    }

    router.delete(TrashController.destroyFolder.url(folder.id), {
        preserveScroll: true,
    });
}

function restoreItem(id: number): void {
    router.post(
        TrashController.restoreItem.url(id),
        {},
        { preserveScroll: true },
    );
}

function destroyItem(item: TrashedItem): void {
    if (
        !confirm(
            `Hapus permanen "${item.title}"? Tindakan ini tidak bisa dibatalkan.`,
        )
    ) {
        return;
    }

    router.delete(TrashController.destroyItem.url(item.id), {
        preserveScroll: true,
    });
}

function emptyTrash(): void {
    if (
        !confirm(
            'Kosongkan seluruh sampah? Semua folder dan materi di halaman ini akan dihapus permanen.',
        )
    ) {
        return;
    }

    router.delete(TrashController.empty.url(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Sampah" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Sampah</h1>
                <p class="text-sm text-muted-foreground">
                    Pulihkan folder atau konten yang terhapus, atau hapus
                    permanen untuk mengosongkan ruang penyimpanan.
                </p>
            </div>
            <Button
                v-if="!isEmpty"
                type="button"
                variant="destructive"
                size="sm"
                data-test="empty-trash"
                @click="emptyTrash"
            >
                <Trash2 class="mr-1.5 size-4" />
                Kosongkan sampah
            </Button>
        </div>

        <div
            v-if="isEmpty"
            class="flex flex-col items-center gap-2 rounded-2xl border border-dashed p-12 text-center"
        >
            <Trash2 class="size-10 text-muted-foreground/60" />
            <p class="text-sm text-muted-foreground">Sampah kosong.</p>
        </div>

        <div v-else class="grid gap-6">
            <!-- Trashed folders -->
            <section
                v-if="folders.length > 0"
                class="grid gap-2.5"
                data-test="trashed-folders"
            >
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Folder ({{ folders.length }})
                </h2>
                <div class="divide-y rounded-xl border">
                    <div
                        v-for="folder in folders"
                        :key="folder.id"
                        class="flex flex-wrap items-center justify-between gap-3 p-3.5"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <Folder class="size-5 shrink-0 text-amber-500" />
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{ folder.name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ folder.place }}
                                    <template v-if="folder.deletedAt">
                                        · Dihapus
                                        {{ formatDateTime(folder.deletedAt) }}
                                    </template>
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="restoreFolder(folder.id)"
                            >
                                <RotateCcw class="mr-1.5 size-3.5" />
                                Pulihkan
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-destructive hover:text-destructive"
                                @click="destroyFolder(folder)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Trashed items -->
            <section
                v-if="items.length > 0"
                class="grid gap-2.5"
                data-test="trashed-items"
            >
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Konten ({{ items.length }})
                </h2>
                <div class="divide-y rounded-xl border">
                    <div
                        v-for="item in items"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-3 p-3.5"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <ItemIcon
                                :type="item.type"
                                :preview="item.file?.preview"
                            />
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{ item.title }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ item.place }}
                                    <template v-if="item.deletedAt">
                                        · Dihapus
                                        {{ formatDateTime(item.deletedAt) }}
                                    </template>
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="restoreItem(item.id)"
                            >
                                <RotateCcw class="mr-1.5 size-3.5" />
                                Pulihkan
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-destructive hover:text-destructive"
                                @click="destroyItem(item)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
