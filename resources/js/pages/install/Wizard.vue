<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { code } from '@/routes/install';
import InstallSteps from './InstallSteps.vue';

defineProps<{
    codeAccepted: boolean;
    codeFile: string;
    requirements: { label: string; ok: boolean }[];
    databaseManaged: boolean;
    database: {
        host: string;
        port: number;
        database: string;
        username: string;
    } | null;
    currentHost: string;
}>();

const codeForm = useForm({ code: '' });
</script>

<template>
    <Head title="Pemasangan" />

    <form
        v-if="!codeAccepted"
        class="grid gap-4"
        @submit.prevent="codeForm.post(code.url())"
    >
        <div class="grid gap-1">
            <h1 class="text-xl font-medium">Masukkan kode pemasangan</h1>
            <p class="text-sm text-muted-foreground">
                Kode ini tampil di jendela installer (terminal) komputer server,
                dan tersimpan di <code>{{ codeFile }}</code
                >. Tanpa kode, orang lain tidak bisa mengambil alih server baru
                Anda.
            </p>
        </div>
        <div class="grid gap-2">
            <Label for="code">Kode pemasangan</Label>
            <Input
                id="code"
                v-model="codeForm.code"
                v-focus
                required
                autocomplete="off"
                placeholder="XXXX-XXXX-XXXX"
                class="font-mono text-lg uppercase"
            />
            <InputError :message="codeForm.errors.code" />
        </div>
        <Button type="submit" :disabled="codeForm.processing">
            <Spinner v-if="codeForm.processing" /> Lanjut
        </Button>
    </form>

    <InstallSteps
        v-else
        :requirements="requirements"
        :database-managed="databaseManaged"
        :database="database"
        :current-host="currentHost"
    />
</template>
