<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { formatMinutes, kolibriKind } from '@/lib/kolibri';
import type { KolibriCardData } from '@/lib/kolibri';

const props = defineProps<{ resource: KolibriCardData }>();

const kind = computed(() => kolibriKind(props.resource.kind));
const details = computed(() =>
    [
        kind.value.label,
        formatMinutes(props.resource.duration),
        props.resource.channel,
    ]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <section
        class="flex flex-col gap-4 rounded-xl border p-4 sm:flex-row sm:items-center"
        data-test="kolibri-card"
    >
        <img
            v-if="resource.thumbnail"
            :src="resource.thumbnail"
            alt=""
            class="h-28 w-full rounded-lg bg-muted object-contain sm:w-44"
        />
        <span
            v-else
            class="flex h-28 w-full items-center justify-center rounded-lg bg-muted text-muted-foreground sm:w-44"
        >
            <component :is="kind.icon" class="size-8" />
        </span>
        <div class="grid min-w-0 flex-1 justify-items-start gap-2">
            <p class="text-sm">{{ details }}</p>
            <Button v-if="resource.url" as-child>
                <a
                    :href="resource.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-test="kolibri-open"
                >
                    <ExternalLink /> Buka di Kolibri
                </a>
            </Button>
            <p v-else class="text-sm text-muted-foreground">
                Konten ini belum bisa dibuka karena Kolibri tidak aktif di
                Falcon. Hubungi admin sekolah.
            </p>
            <p v-if="resource.license" class="text-xs text-muted-foreground">
                Lisensi: {{ resource.license }}
            </p>
        </div>
    </section>
</template>
