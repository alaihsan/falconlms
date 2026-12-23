<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import AddressFields from '@/components/settings/AddressFields.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { database as testDatabase, store } from '@/routes/install';

const props = defineProps<{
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

type StepKey = 'check' | 'database' | 'school' | 'address' | 'confirm';

const steps: { key: StepKey; title: string }[] = [
    { key: 'check', title: 'Pemeriksaan' },
    ...(props.databaseManaged
        ? []
        : [{ key: 'database' as const, title: 'Basis data' }]),
    { key: 'school', title: 'Sekolah & admin' },
    { key: 'address', title: 'Alamat' },
    { key: 'confirm', title: 'Pasang' },
];

const position = ref(0);
const step = computed(() => steps[position.value].key);
const ready = computed(() => props.requirements.every((item) => item.ok));

const form = useForm({
    school_name: '',
    admin_name: '',
    admin_username: 'admin',
    admin_password: '',
    admin_password_confirmation: '',
    primary_domain: '',
    custom_domains: [] as string[],
    force_https: true,
    db: {
        host: props.database?.host ?? '127.0.0.1',
        port: String(props.database?.port ?? 5432),
        database: props.database?.database ?? 'falcon',
        username: props.database?.username ?? 'falcon',
        password: '',
    },
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const canContinue = computed(() => {
    switch (step.value) {
        case 'check':
            return ready.value;
        case 'database':
            return form.db.host !== '' && form.db.database !== '';
        case 'school':
            return (
                form.school_name !== '' &&
                form.admin_name !== '' &&
                form.admin_username !== '' &&
                form.admin_password.length >= 10 &&
                form.admin_password === form.admin_password_confirmation
            );
        default:
            return true;
    }
});

const domains = computed(() =>
    [form.primary_domain, ...form.custom_domains].filter(
        (domain) => domain.trim() !== '',
    ),
);

function stepFor(field: string): StepKey {
    if (field.startsWith('db')) {
        return 'database';
    }

    if (field.startsWith('admin') || field === 'school_name') {
        return 'school';
    }

    return field === 'install' ? 'confirm' : 'address';
}

function payload(data: ReturnType<typeof form.data>) {
    const { db, ...rest } = data;

    return props.databaseManaged ? rest : { ...rest, db };
}

function checkDatabase(): void {
    form.transform((data) => ({ db: data.db })).post(testDatabase.url(), {
        preserveScroll: true,
        preserveState: true,
    });
}

function install(): void {
    form.transform(payload).post(store.url(), {
        preserveState: 'errors',
        onError: (failed) => {
            const first = Object.keys(failed)[0];
            const target = steps.findIndex(
                (item) => item.key === stepFor(first),
            );

            if (target >= 0) {
                position.value = target;
            }
        },
    });
}

function next(): void {
    if (step.value === 'confirm') {
        install();
    } else if (canContinue.value) {
        position.value += 1;
    }
}
</script>

<template>
    <form class="grid gap-6" @submit.prevent="next">
        <ol class="flex flex-wrap gap-2 text-xs">
            <li
                v-for="(item, index) in steps"
                :key="item.key"
                :class="[
                    'rounded-full border px-3 py-1',
                    index === position
                        ? 'border-primary bg-primary text-primary-foreground'
                        : index < position
                          ? 'bg-accent'
                          : 'text-muted-foreground',
                ]"
            >
                {{ index + 1 }}. {{ item.title }}
            </li>
        </ol>

        <section v-if="step === 'check'" class="grid gap-3">
            <h1 class="text-xl font-medium">Pemeriksaan server</h1>
            <ul class="grid gap-1 text-sm">
                <li
                    v-for="item in requirements"
                    :key="item.label"
                    class="flex items-center gap-2"
                >
                    <Check v-if="item.ok" class="size-4 text-green-600" />
                    <X v-else class="size-4 text-destructive" />
                    {{ item.label }}
                </li>
            </ul>
            <p v-if="!ready" class="text-sm text-destructive">
                Perbaiki yang bertanda silang, lalu muat ulang halaman.
            </p>
            <p v-if="databaseManaged" class="text-sm text-muted-foreground">
                Basis data PostgreSQL sudah disiapkan otomatis.
            </p>
        </section>

        <section v-else-if="step === 'database'" class="grid gap-4">
            <h1 class="text-xl font-medium">Basis data PostgreSQL</h1>
            <p class="text-sm text-muted-foreground">
                Buat dulu basis data kosong beserta penggunanya.
            </p>
            <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <div class="grid gap-2">
                    <Label for="db_host">Alamat server</Label>
                    <Input id="db_host" v-model="form.db.host" />
                    <InputError :message="errors['db.host']" />
                </div>
                <div class="grid gap-2">
                    <Label for="db_port">Port</Label>
                    <Input id="db_port" v-model="form.db.port" />
                    <InputError :message="errors['db.port']" />
                </div>
            </div>
            <div class="grid gap-2">
                <Label for="db_database">Nama basis data</Label>
                <Input id="db_database" v-model="form.db.database" />
                <InputError :message="errors['db.database']" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="db_username">Pengguna</Label>
                    <Input id="db_username" v-model="form.db.username" />
                    <InputError :message="errors['db.username']" />
                </div>
                <div class="grid gap-2">
                    <Label for="db_password">Password</Label>
                    <PasswordInput
                        id="db_password"
                        v-model="form.db.password"
                        autocomplete="off"
                    />
                    <InputError :message="errors['db.password']" />
                </div>
            </div>
            <div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="checkDatabase"
                >
                    Tes koneksi
                </Button>
            </div>
        </section>

        <section v-else-if="step === 'school'" class="grid gap-4">
            <h1 class="text-xl font-medium">Sekolah dan akun admin</h1>
            <div class="grid gap-2">
                <Label for="school_name">Nama sekolah</Label>
                <Input
                    id="school_name"
                    v-model="form.school_name"
                    v-focus
                    placeholder="SMA Negeri 1"
                />
                <InputError :message="errors.school_name" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="admin_name">Nama admin</Label>
                    <Input id="admin_name" v-model="form.admin_name" />
                    <InputError :message="errors.admin_name" />
                </div>
                <div class="grid gap-2">
                    <Label for="admin_username">Username admin</Label>
                    <Input
                        id="admin_username"
                        v-model="form.admin_username"
                        autocapitalize="none"
                        autocomplete="username"
                    />
                    <InputError :message="errors.admin_username" />
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="admin_password">Password admin</Label>
                    <PasswordInput
                        id="admin_password"
                        v-model="form.admin_password"
                        autocomplete="new-password"
                    />
                    <InputError :message="errors.admin_password" />
                </div>
                <div class="grid gap-2">
                    <Label for="admin_password_confirmation"
                        >Ulangi password</Label
                    >
                    <PasswordInput
                        id="admin_password_confirmation"
                        v-model="form.admin_password_confirmation"
                        autocomplete="new-password"
                    />
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Minimal 10 karakter berisi huruf dan angka. Akun ini bisa
                mengubah apa saja, jadi jangan pakai password yang mudah
                ditebak.
            </p>
        </section>

        <section v-else-if="step === 'address'" class="grid gap-4">
            <h1 class="text-xl font-medium">Alamat akses</h1>
            <AddressFields
                v-model:primary-domain="form.primary_domain"
                v-model:custom-domains="form.custom_domains"
                v-model:force-https="form.force_https"
                :current-host="currentHost"
                :errors="errors"
            />
        </section>

        <section v-else class="grid gap-4">
            <h1 class="text-xl font-medium">Siap dipasang</h1>
            <dl class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-muted-foreground">Sekolah</dt>
                <dd>{{ form.school_name }}</dd>
                <dt class="text-muted-foreground">Admin</dt>
                <dd>{{ form.admin_name }} ({{ form.admin_username }})</dd>
                <dt class="text-muted-foreground">Alamat lokal</dt>
                <dd>Aktif</dd>
                <dt class="text-muted-foreground">Domain</dt>
                <dd>
                    {{
                        domains.length > 0
                            ? domains.join(', ')
                            : 'Tidak dipakai'
                    }}
                </dd>
            </dl>
            <InputError :message="errors.install" />
        </section>

        <div class="flex justify-between gap-2">
            <Button
                type="button"
                variant="ghost"
                :disabled="position === 0 || form.processing"
                @click="position -= 1"
            >
                Kembali
            </Button>
            <Button
                type="submit"
                :disabled="!canContinue || form.processing"
                data-test="install-next"
            >
                <Spinner v-if="form.processing" />
                {{ step === 'confirm' ? 'Pasang Falcon' : 'Lanjut' }}
            </Button>
        </div>
    </form>
</template>
