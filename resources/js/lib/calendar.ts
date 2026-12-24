import {
    BookOpen,
    CalendarOff,
    ClipboardList,
    Clock,
    FilePen,
    PartyPopper,
    Puzzle,
    UserCheck,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import type { CalendarEntry } from '@/types';

type Look = { label: string; icon: LucideIcon; chip: string; dot: string };

export const LOOKS: Record<CalendarEntry['kind'], Look> = {
    assignment: {
        label: 'Tugas',
        icon: ClipboardList,
        chip: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
        dot: 'bg-amber-500',
    },
    h5p: {
        label: 'H5P',
        icon: Puzzle,
        chip: 'bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200',
        dot: 'bg-violet-500',
    },
    exam: {
        label: 'Ulangan',
        icon: FilePen,
        chip: 'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
        dot: 'bg-rose-500',
    },
    activity: {
        label: 'Kegiatan',
        icon: PartyPopper,
        chip: 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-200',
        dot: 'bg-blue-500',
    },
    meeting: {
        label: 'Pertemuan',
        icon: Users,
        chip: 'bg-cyan-100 text-cyan-900 dark:bg-cyan-950 dark:text-cyan-200',
        dot: 'bg-cyan-500',
    },
    holiday: {
        label: 'Libur',
        icon: CalendarOff,
        chip: 'bg-red-600 text-white',
        dot: 'bg-red-600',
    },
    lesson: {
        label: 'Pelajaran',
        icon: BookOpen,
        chip: 'bg-muted text-muted-foreground',
        dot: 'bg-slate-400',
    },
    attendance: {
        label: 'Presensi',
        icon: UserCheck,
        chip: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
        dot: 'bg-emerald-500',
    },
    publish: {
        label: 'Akan terbit',
        icon: Clock,
        chip: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
        dot: 'bg-slate-500',
    },
};
