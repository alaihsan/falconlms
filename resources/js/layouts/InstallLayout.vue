<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="min-h-svh bg-sidebar p-4 md:p-10">
        <div class="mx-auto w-full max-w-2xl">
            <div class="mb-6 flex items-center justify-center gap-3">
                <div
                    class="flex size-11 items-center justify-center rounded-xl bg-primary text-primary-foreground"
                >
                    <AppLogoIcon class="size-6" />
                </div>
                <span class="text-lg font-medium">Pemasangan Falcon LMS</span>
            </div>
            <div class="rounded-2xl border bg-card p-6 shadow-sm md:p-8">
                <slot />
            </div>
        </div>
        <Toaster />
    </div>
</template>
