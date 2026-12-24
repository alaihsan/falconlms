<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    Bird,
    BookOpenText,
    CalendarPlus,
    ClipboardList,
    FileUp,
    FolderPlus,
    FolderUp,
    GraduationCap,
    Library,
    Link2,
    LogIn,
    Megaphone,
    Plus,
    Puzzle,
    Tag,
    Upload,
    UserPlus,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import { useNewActions } from '@/composables/useNewActions';
import { cn } from '@/lib/utils';
import type { CreationContext, NewMenuItem } from '@/types';

const MENU: Record<NewMenuItem, { label: string; icon: LucideIcon }> = {
    folder: { label: 'Folder baru', icon: FolderPlus },
    upload: { label: 'Unggah file', icon: FileUp },
    upload_folder: { label: 'Unggah folder', icon: FolderUp },
    material: { label: 'Materi', icon: BookOpenText },
    assignment: { label: 'Tugas', icon: ClipboardList },
    h5p: { label: 'Konten H5P', icon: Puzzle },
    link: { label: 'Tautan', icon: Link2 },
    topic: { label: 'Topik', icon: Tag },
    from_library: { label: 'Dari Pustaka…', icon: Library },
    from_kolibri: { label: 'Dari Kolibri…', icon: Bird },
    announcement: { label: 'Pengumuman', icon: Megaphone },
    event: { label: 'Acara kalender', icon: CalendarPlus },
    add_members: { label: 'Tambah anggota', icon: UserPlus },
    course: { label: 'Kelas baru', icon: GraduationCap },
    join_course: { label: 'Gabung kelas', icon: LogIn },
    user: { label: 'Pengguna baru', icon: UserPlus },
    import_users: { label: 'Impor pengguna (CSV)', icon: Upload },
};

const GROUPS: NewMenuItem[][] = [
    ['announcement', 'event'],
    ['folder', 'topic'],
    ['upload', 'upload_folder'],
    ['material', 'assignment', 'h5p', 'link'],
    ['from_library', 'from_kolibri'],
    ['add_members'],
    ['course', 'join_course'],
    ['user', 'import_users'],
];

// Entries that do not save into the current space.
const NOT_SAVED_HERE: NewMenuItem[] = [
    'event',
    'course',
    'join_course',
    'user',
    'import_users',
    'add_members',
];

const { floating = false } = defineProps<{
    /** Drive-style floating button for phones, where the sidebar is hidden. */
    floating?: boolean;
}>();

const page = usePage<{ context?: CreationContext }>();
const { run } = useNewActions();
const context = computed(() => page.props.context ?? null);

const groups = computed(() =>
    GROUPS.map((group) =>
        group.filter((item) => context.value?.allowed.includes(item)),
    ).filter((group) => group.length > 0),
);

// Always show the user where new content will land, like a breadcrumb.
const showsDestination = computed(
    () =>
        !!context.value?.space &&
        context.value?.allowed.some((item) => !NOT_SAVED_HERE.includes(item)),
);
const destination = computed(() =>
    [
        context.value?.space?.name,
        context.value?.folder?.name,
        context.value?.topic?.name,
    ]
        .filter(Boolean)
        .join(' › '),
);

const { state, isMobile } = useSidebar();
const collapsed = computed(
    () => !floating && state.value === 'collapsed' && !isMobile.value,
);
</script>

<template>
    <DropdownMenu v-if="groups.length > 0">
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                :data-test="floating ? 'new-button-floating' : 'new-button'"
                :class="
                    cn(
                        'flex items-center gap-3 rounded-2xl bg-background font-semibold shadow-md ring-1 ring-sidebar-border transition-shadow outline-none hover:shadow-lg focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:shadow-lg',
                        collapsed
                            ? 'size-10 justify-center rounded-xl'
                            : 'h-16 min-w-40 px-6 pr-8 text-base',
                        floating &&
                            'fixed right-5 bottom-5 z-20 shadow-lg md:hidden',
                    )
                "
            >
                <Plus
                    :class="
                        cn(
                            'text-primary',
                            collapsed ? 'size-6' : 'size-8 stroke-[2.5]',
                        )
                    "
                />
                <span v-if="!collapsed">Baru</span>
                <span v-else class="sr-only">Baru</span>
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            :align="floating ? 'end' : 'start'"
            :side-offset="8"
            class="w-64"
        >
            <template v-if="showsDestination">
                <DropdownMenuLabel
                    class="text-xs font-normal text-muted-foreground"
                    data-test="new-destination"
                >
                    Disimpan di
                    <span class="font-medium text-foreground">{{
                        destination
                    }}</span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
            </template>
            <template v-for="(group, index) in groups" :key="group.join()">
                <DropdownMenuSeparator v-if="index > 0" />
                <DropdownMenuGroup>
                    <DropdownMenuItem
                        v-for="item in group"
                        :key="item"
                        :data-test="`new-${item}`"
                        @select="run(item)"
                    >
                        <component :is="MENU[item].icon" />
                        {{ MENU[item].label }}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
