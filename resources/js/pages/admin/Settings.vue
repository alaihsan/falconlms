<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import AddressFields from '@/components/settings/AddressFields.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { check, update } from '@/routes/admin/settings';

const props = defineProps<{
    settings: {
        schoolName: string;
        primaryDomain: string;
        customDomains: string[];
        forceHttps: boolean;
    };
    current: { host: string; isLocal: boolean; isSecure: boolean };
}>();

const form = useForm({
    school_name: props.settings.schoolName,
    primary_domain: props.settings.primaryDomain,
    custom_domains: [...props.settings.customDomains],
    force_https: props.settings.forceHttps || !props.settings.primaryDomain,
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const domains = computed(() =>
    [form.primary_domain, ...form.custom_domains]
        .map((domain) => domain.trim())
        .filter((domain) => domain !== ''),
);

const results = ref<Record<string, string>>({});
const checking = ref(false);

async function checkDomains(): Promise<void> {
    checking.value = true;
    results.value = {};

    for (const domain of domains.value) {
        const response = await fetch(check.url({ query: { domain } }), {
            headers: { Accept: 'application/json' },
        });

        if (response.ok) {
            const data = (await response.json()) as {
                domain: string;
                addresses: string[];
            };
            results.value[data.domain] =
                data.addresses.length > 0
                    ? `mengarah ke ${data.addresses.join(', ')}`
                    : 'belum punya DNS record';
        } else {
            results.value[domain] =
                response.status === 422
                    ? 'nama domain tidak sah'
                    : 'muat ulang halaman lalu coba lagi';
        }
    }

    checking.value = false;
}
</script>

<template>
    <Head title="Pengaturan" />

    <form
        class="mx-auto grid w-full max-w-2xl gap-6 p-4 md:p-6"
        @submit.prevent="form.put(update.url(), { preserveScroll: true })"
    >
        <h1 class="text-2xl font-medium">Pengaturan</h1>

        <div class="grid gap-2">
            <Label for="school_name">Nama sekolah</Label>
            <Input id="school_name" v-model="form.school_name" required />
            <InputError :message="errors.school_name" />
        </div>

        <div class="grid gap-3">
            <h2 class="font-medium">Alamat akses</h2>
            <AddressFields
                v-model:primary-domain="form.primary_domain"
                v-model:custom-domains="form.custom_domains"
                v-model:force-https="form.force_https"
                :current-host="current.host"
                :errors="errors"
            />
        </div>

        <div v-if="domains.length > 0" class="grid gap-2">
            <div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="checking"
                    @click="checkDomains"
                >
                    <Spinner v-if="checking" /> Periksa domain
                </Button>
            </div>
            <ul class="grid gap-1 text-sm" data-test="domain-check">
                <li v-for="(result, domain) in results" :key="domain">
                    <code>{{ domain }}</code> {{ result }}
                </li>
            </ul>
        </div>

        <div>
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" /> Simpan
            </Button>
        </div>
    </form>
</template>
