<script setup lang="ts">
import { Globe, House, Plus, X } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const primary = defineModel<string>('primaryDomain', { required: true });
const custom = defineModel<string[]>('customDomains', { required: true });
const forceHttps = defineModel<boolean>('forceHttps', { required: true });

const props = defineProps<{
    currentHost: string;
    errors: Record<string, string | undefined>;
}>();

const useDomain = ref(primary.value !== '' || custom.value.length > 0);

function toggleDomain(enabled: boolean): void {
    useDomain.value = enabled;

    if (!enabled) {
        primary.value = '';
        custom.value = [];
    }
}

function setCustom(index: number, value: string | number): void {
    custom.value = custom.value.map((domain, position) =>
        position === index ? String(value) : domain,
    );
}

function removeCustom(index: number): void {
    custom.value = custom.value.filter((_, position) => position !== index);
}

function customError(index: number): string | undefined {
    return props.errors[`custom_domains.${index}`];
}
</script>

<template>
    <div class="grid gap-4">
        <div class="flex gap-3 rounded-xl border bg-accent/50 p-4">
            <House class="mt-0.5 size-5 shrink-0 text-primary" />
            <div class="grid gap-1 text-sm">
                <p class="font-medium">Jaringan lokal sekolah: selalu aktif</p>
                <p class="text-muted-foreground">
                    Komputer ini lewat <code>http://localhost</code>, perangkat
                    lain di Wi-Fi sekolah lewat alamat IP komputer ini. Tidak
                    perlu internet.
                </p>
                <p class="text-muted-foreground">
                    Anda sekarang membuka:
                    <code data-test="current-host">{{ currentHost }}</code>
                </p>
            </div>
        </div>

        <div class="grid gap-4 rounded-xl border p-4">
            <label class="flex items-start gap-3">
                <Checkbox
                    :model-value="useDomain"
                    class="mt-0.5"
                    data-test="use-domain"
                    @update:model-value="toggleDomain($event === true)"
                />
                <span class="grid gap-1">
                    <span class="flex items-center gap-2 text-sm font-medium">
                        <Globe class="size-4" /> Juga dibuka lewat internet
                        dengan nama domain
                    </span>
                    <span class="text-sm text-muted-foreground">
                        Alamat lokal tetap bekerja. Keduanya aktif bersamaan.
                    </span>
                </span>
            </label>

            <template v-if="useDomain">
                <div class="grid gap-2">
                    <Label for="primary_domain">Domain utama</Label>
                    <Input
                        id="primary_domain"
                        v-model="primary"
                        placeholder="lms.sekolah.sch.id"
                        autocapitalize="none"
                    />
                    <p class="text-xs text-muted-foreground">
                        Dipakai untuk tautan yang dibuat sistem.
                    </p>
                    <InputError :message="errors.primary_domain" />
                </div>

                <div class="grid gap-2">
                    <Label>Domain kustom (tambahan, boleh kosong)</Label>
                    <div
                        v-for="(domain, index) in custom"
                        :key="index"
                        class="grid gap-1"
                    >
                        <div class="flex gap-2">
                            <Input
                                :model-value="domain"
                                placeholder="elearning.yayasan.or.id"
                                autocapitalize="none"
                                :data-test="`custom-domain-${index}`"
                                @update:model-value="setCustom(index, $event)"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Hapus domain"
                                @click="removeCustom(index)"
                            >
                                <X />
                            </Button>
                        </div>
                        <InputError :message="customError(index)" />
                    </div>
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="custom.length >= 10"
                            data-test="add-domain"
                            @click="custom = [...custom, '']"
                        >
                            <Plus /> Tambah domain kustom
                        </Button>
                    </div>
                    <InputError :message="errors.custom_domains" />
                </div>

                <label class="flex items-start gap-3">
                    <Checkbox
                        :model-value="forceHttps"
                        class="mt-0.5"
                        @update:model-value="forceHttps = $event === true"
                    />
                    <span class="grid gap-1">
                        <span class="text-sm font-medium"
                            >Wajib HTTPS untuk domain (disarankan)</span
                        >
                        <span class="text-sm text-muted-foreground">
                            Alamat lokal tetap HTTP, jadi kalau sertifikat belum
                            jadi Anda tidak terkunci.
                        </span>
                    </span>
                </label>

                <details class="text-sm text-muted-foreground">
                    <summary class="cursor-pointer font-medium text-foreground">
                        Cara mengarahkan domain ke komputer ini
                    </summary>
                    <div class="mt-2 grid gap-2">
                        <p>
                            <strong>Cara 1, IP publik:</strong> buat DNS record
                            A dari domain ke IP publik sekolah, lalu teruskan
                            port 80 dan 443 di router ke komputer ini.
                            Sertifikat HTTPS dibuat otomatis.
                        </p>
                        <p>
                            <strong
                                >Cara 2, Cloudflare Tunnel (tanpa IP
                                publik):</strong
                            >
                            buat tunnel di Cloudflare, arahkan ke
                            <code>http://web:8080</code>, tempel tokennya di
                            file <code>docker.env</code>, lalu jalankan
                            installer sekali lagi.
                        </p>
                    </div>
                </details>
            </template>
        </div>
    </div>
</template>
