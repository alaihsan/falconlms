<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Download, Puzzle, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import AddonController from '@/actions/App/Http/Controllers/Admin/AddonController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';

type AddonItem = {
    id: string;
    name: string;
    description: string;
    version: string;
    category: string;
    author: string;
    features: string[];
    installed: boolean;
    installedAt: string | null;
};

defineProps<{
    addons: AddonItem[];
}>();

const busyId = ref<string | null>(null);

function install(addon: AddonItem): void {
    busyId.value = addon.id;
    router.post(
        AddonController.install.url(addon.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busyId.value = null;
            },
        },
    );
}

function uninstall(addon: AddonItem): void {
    if (
        !confirm(
            `Copot pengaya "${addon.name}"? Fitur ini akan disembunyikan, namun konten yang sudah dibuat tetap tersimpan aman jika nanti dipasang kembali.`,
        )
    ) {
        return;
    }

    busyId.value = addon.id;
    router.delete(AddonController.uninstall.url(addon.id), {
        preserveScroll: true,
        onFinish: () => {
            busyId.value = null;
        },
    });
}
</script>

<template>
    <Head title="Pengaya" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold">Pengaya</h1>
            <p class="text-sm text-muted-foreground">
                Pasang atau copot fitur tambahan sesuai kebutuhan sekolah. Semua
                pengaya berjalan lokal di server sekolah tanpa koneksi internet.
            </p>
        </div>

        <div class="grid gap-4">
            <article
                v-for="addon in addons"
                :key="addon.id"
                class="grid gap-4 rounded-2xl border p-5"
                :data-test="`addon-card-${addon.id}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex min-w-0 items-start gap-3.5">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300"
                        >
                            <Puzzle class="size-5" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-semibold">
                                    {{ addon.name }}
                                </h2>
                                <Badge variant="secondary">{{
                                    addon.category
                                }}</Badge>
                                <Badge
                                    v-if="addon.installed"
                                    class="bg-emerald-600 text-white hover:bg-emerald-600"
                                >
                                    Terpasang
                                </Badge>
                                <Badge v-else variant="outline">
                                    Belum dipasang
                                </Badge>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Versi {{ addon.version }} · {{ addon.author }}
                                <template v-if="addon.installedAt">
                                    · Dipasang
                                    {{ formatDateTime(addon.installedAt) }}
                                </template>
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0">
                        <Button
                            v-if="!addon.installed"
                            type="button"
                            size="sm"
                            :disabled="busyId === addon.id"
                            :data-test="`install-addon-${addon.id}`"
                            @click="install(addon)"
                        >
                            <Download class="mr-1.5 size-4" />
                            Pasang
                        </Button>
                        <Button
                            v-else
                            type="button"
                            variant="outline"
                            size="sm"
                            class="text-destructive hover:text-destructive"
                            :disabled="busyId === addon.id"
                            :data-test="`uninstall-addon-${addon.id}`"
                            @click="uninstall(addon)"
                        >
                            <Trash2 class="mr-1.5 size-4" />
                            Copot
                        </Button>
                    </div>
                </div>

                <p class="text-sm text-muted-foreground">
                    {{ addon.description }}
                </p>

                <ul
                    v-if="addon.features.length > 0"
                    class="grid gap-1.5 rounded-xl bg-muted/40 p-3.5 text-sm"
                >
                    <li
                        v-for="(feature, idx) in addon.features"
                        :key="idx"
                        class="flex items-start gap-2"
                    >
                        <Check
                            class="mt-0.5 size-4 shrink-0 text-emerald-600"
                        />
                        <span>{{ feature }}</span>
                    </li>
                </ul>
            </article>
        </div>
    </div>
</template>
