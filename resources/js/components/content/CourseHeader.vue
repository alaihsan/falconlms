<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, Copy, RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import CourseController from '@/actions/App/Http/Controllers/Courses/CourseController';
import { Button } from '@/components/ui/button';
import {
    attendance,
    classwork,
    grades,
    live,
    manage,
    members,
    recap,
    show,
} from '@/routes/courses';
import type { CourseHeader } from '@/types';

const props = defineProps<{ course: CourseHeader }>();
const page = usePage();

const tabs = computed(() => {
    const base = [
        {
            label: 'Forum',
            href: show(props.course.id),
            component: 'courses/Stream',
        },
        {
            label: 'Tugas Kelas',
            href: classwork(props.course.id),
            component: 'courses/Classwork',
        },
        {
            label: 'Anggota',
            href: members(props.course.id),
            component: 'courses/Members',
        },
        {
            label: 'Nilai',
            href: grades(props.course.id),
            component: 'courses/Grades',
        },
        {
            label: 'Rekap',
            href: recap(props.course.id),
            component: 'courses/Recap',
        },
    ];

    const addons = (page.props.addons as string[] | undefined) ?? [];

    if (addons.includes('attendance')) {
        base.push({
            label: 'Presensi',
            href: attendance(props.course.id),
            component: 'courses/Attendance',
        });
    }

    if (addons.includes('h5p')) {
        base.push({
            label: 'Live H5P',
            href: live(props.course.id),
            component: 'courses/H5pLive',
        });
    }

    if (props.course.canManage) {
        base.push({
            label: 'Kelola',
            href: manage(props.course.id),
            component: 'courses/Manage',
        });
    }

    return base;
});

async function copyCode(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.course.joinCode ?? '');
        toast.success('Kode kelas disalin.');
    } catch {
        toast.info(`Kode kelas: ${props.course.joinCode}`);
    }
}

function regenerate(): void {
    if (confirm('Buat kode kelas baru? Kode lama tidak bisa dipakai lagi.')) {
        router.post(
            CourseController.regenerateCode.url(props.course.id),
            {},
            { preserveScroll: true },
        );
    }
}

function archiveCourse(): void {
    if (
        confirm(
            `Arsipkan kelas "${props.course.name}"? Kelas tidak akan tampil di daftar kelas aktif dan dapat dipulihkan kapan saja.`,
        )
    ) {
        router.post(CourseController.archive.url(props.course.id));
    }
}

function restoreCourse(): void {
    router.post(
        CourseController.restore.url(props.course.id),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="border-b">
        <div
            v-if="course.isArchived"
            class="flex flex-wrap items-center justify-between gap-2 bg-amber-50 px-6 py-2.5 text-sm text-amber-900 dark:bg-amber-950/50 dark:text-amber-200"
            data-test="archived-banner"
        >
            <div class="flex items-center gap-2">
                <Archive class="size-4 shrink-0" />
                <span>Kelas ini sedang diarsipkan.</span>
            </div>
            <Button
                v-if="course.canManage"
                type="button"
                size="sm"
                variant="outline"
                data-test="restore-course"
                @click="restoreCourse"
            >
                <ArchiveRestore class="mr-1.5 size-4" />
                Pulihkan kelas
            </Button>
        </div>

        <div
            class="flex flex-wrap items-end justify-between gap-4 px-6 pt-6 pb-3"
        >
            <div class="min-w-0">
                <h1 class="truncate text-2xl font-semibold">
                    {{ course.name }}
                </h1>
                <p
                    v-if="course.section || course.subject"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        [course.section, course.subject]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="course.joinCode && !course.isArchived"
                    class="flex items-center gap-1 rounded-lg border px-3 py-1.5 text-sm"
                    data-test="join-code"
                >
                    <span class="text-muted-foreground">Kode kelas</span>
                    <span class="font-mono font-semibold tracking-wider">{{
                        course.joinCode
                    }}</span>
                    <button
                        type="button"
                        class="rounded p-1 text-muted-foreground hover:bg-accent"
                        aria-label="Salin kode kelas"
                        @click="copyCode"
                    >
                        <Copy class="size-3.5" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-1 text-muted-foreground hover:bg-accent"
                        aria-label="Buat kode baru"
                        @click="regenerate"
                    >
                        <RefreshCw class="size-3.5" />
                    </button>
                </div>

                <Button
                    v-if="course.canManage && !course.isArchived"
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="archive-course"
                    @click="archiveCourse"
                >
                    <Archive class="mr-1.5 size-4" />
                    Arsipkan
                </Button>
            </div>
        </div>
        <nav class="flex gap-1 overflow-x-auto px-4">
            <Link
                v-for="tab in tabs"
                :key="tab.label"
                :href="tab.href"
                :class="[
                    'border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap',
                    page.component === tab.component
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                ]"
                >{{ tab.label }}</Link
            >
        </nav>
    </div>
</template>
