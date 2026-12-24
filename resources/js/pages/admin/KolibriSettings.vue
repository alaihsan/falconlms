<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import KolibriSettingsController from '@/actions/App/Http/Controllers/Admin/KolibriSettingsController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatBytes } from '@/lib/format';

const props = defineProps<{
    settings: {
        server: string | null;
        link: string | null;
        indonesian_only: boolean;
        channels: string[] | null;
    };
    connection: { version: string | null; error: string | null };
    channels: {
        id: string;
        name: string;
        language: string | null;
        languageName: string | null;
        resources: number;
        size: number;
    }[];
    suggested: { id: string; name: string; summary: string; size: string }[];
    used: number;
}>();

const form = useForm({
    server: props.settings.server ?? '',
    link: props.settings.link ?? '',
    indonesian_only: props.settings.indonesian_only,
    channels: [] as string[],
});

// Until an administrator chooses, every Indonesian channel is on.
const automatic = computed(() =>
    props.channels.filter((c) => c.language === 'id').map((c) => c.id),
);
form.channels = props.settings.channels ?? automatic.value;
form.defaults();

const installed = computed(() => new Set(props.channels.map((c) => c.id)));

function submit(): void {
    form.transform((data) => {
        const unchanged =
            props.settings.channels === null &&
            [...data.channels].sort().join() ===
                [...automatic.value].sort().join();

        return { ...data, channels: unchanged ? null : data.channels };
    }).put(KolibriSettingsController.update.url(), {
        preserveScroll: true,
        // The channels are only known after the first connection.
        onSuccess: () => {
            form.channels = props.settings.channels ?? automatic.value;
            form.defaults();
        },
    });
}
</script>

<template>
    <Head title="Kolibri" />

    <div class="mx-auto grid w-full max-w-3xl gap-8 p-6">
        <header class="grid gap-1">
            <h1 class="text-2xl font-semibold">Kolibri</h1>
            <p class="text-sm text-muted-foreground">
                Sambungkan Falcon ke server Kolibri di jaringan sekolah.
                {{ used }} konten Kolibri dipakai di Falcon.
            </p>
        </header>

        <form class="grid gap-6" @submit.prevent="submit">
            <section class="grid gap-4 rounded-xl border p-5">
                <h2 class="font-semibold">Alamat server</h2>
                <p
                    v-if="connection.version"
                    class="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-400"
                    data-test="kolibri-connected"
                >
                    <CheckCircle2 class="size-4" /> Terhubung ke Kolibri
                    {{ connection.version }}
                </p>
                <p
                    v-else-if="connection.error"
                    role="alert"
                    class="flex items-center gap-2 text-sm text-destructive"
                >
                    <TriangleAlert class="size-4 shrink-0" />
                    {{ connection.error }}
                </p>
                <div class="grid gap-2">
                    <Label for="server">Alamat Kolibri</Label>
                    <Input
                        id="server"
                        v-model="form.server"
                        type="url"
                        required
                        placeholder="http://192.168.1.10:8080"
                    />
                    <p class="text-xs text-muted-foreground">
                        Kalau Kolibri berjalan di komputer yang sama dengan
                        Falcon versi Docker, isi
                        <code>http://host.docker.internal:8080</code>.
                    </p>
                    <InputError :message="form.errors.server" />
                </div>
                <div class="grid gap-2">
                    <Label for="link">Alamat untuk siswa (opsional)</Label>
                    <Input
                        id="link"
                        v-model="form.link"
                        type="url"
                        placeholder="Sama dengan alamat di atas"
                    />
                    <p class="text-xs text-muted-foreground">
                        Isi kalau perangkat siswa membuka Kolibri lewat alamat
                        lain, misalnya alamat IP komputer ini. Wajib diisi kalau
                        alamat di atas localhost atau host.docker.internal.
                    </p>
                    <InputError :message="form.errors.link" />
                </div>
            </section>

            <section
                v-if="channels.length > 0"
                class="grid gap-4 rounded-xl border p-5"
            >
                <div>
                    <h2 class="font-semibold">Channel untuk guru</h2>
                    <p class="text-sm text-muted-foreground">
                        Guru hanya bisa mengambil konten dari channel yang
                        dicentang.
                    </p>
                </div>
                <label
                    v-for="channel in channels"
                    :key="channel.id"
                    class="flex items-start gap-3 text-sm"
                    data-test="kolibri-channel-option"
                >
                    <input
                        v-model="form.channels"
                        type="checkbox"
                        :value="channel.id"
                        class="mt-0.5 size-4 accent-primary"
                    />
                    <span>
                        <span class="block font-medium">{{
                            channel.name
                        }}</span>
                        <span class="text-xs text-muted-foreground">
                            {{
                                [
                                    channel.languageName,
                                    `${channel.resources} konten terpasang`,
                                    formatBytes(channel.size),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </span>
                    </span>
                </label>
                <label class="flex items-start gap-3 border-t pt-4 text-sm">
                    <input
                        v-model="form.indonesian_only"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-primary"
                    />
                    <span>
                        Tampilkan hanya konten berbahasa Indonesia
                        <span class="block text-xs text-muted-foreground">
                            Matikan untuk memakai channel bahasa lain, misalnya
                            untuk pelajaran Bahasa Inggris.
                        </span>
                    </span>
                </label>
                <InputError :message="form.errors.channels" />
            </section>

            <div>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ settings.server ? 'Simpan' : 'Sambungkan ke Kolibri' }}
                </Button>
            </div>
        </form>

        <section class="grid gap-3 rounded-xl border p-5">
            <div>
                <h2 class="font-semibold">Channel berbahasa Indonesia</h2>
                <p class="text-sm text-muted-foreground">
                    Pasang di server Kolibri lewat menu Perangkat › Channel ›
                    Impor. Internet hanya dibutuhkan saat memasang.
                </p>
            </div>
            <div
                v-for="channel in suggested"
                :key="channel.id"
                class="grid gap-1 border-t pt-3 text-sm"
            >
                <p class="flex flex-wrap items-center gap-2 font-medium">
                    {{ channel.name }}
                    <span
                        v-if="installed.has(channel.id)"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800"
                        >Terpasang</span
                    >
                </p>
                <p class="text-muted-foreground">
                    {{ channel.summary }} Sekitar {{ channel.size }}.
                </p>
                <p class="text-xs text-muted-foreground">
                    ID channel:
                    <code class="break-all select-all">{{ channel.id }}</code>
                </p>
            </div>
        </section>
    </div>
</template>
