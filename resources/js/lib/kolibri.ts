import {
    BookOpen,
    CirclePlay,
    Folder,
    Gamepad2,
    Headphones,
    Images,
    ListChecks,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

/** Content that opens on the school's Kolibri server. */
export type KolibriCardData = {
    kind: string;
    channel: string;
    duration: number | null;
    license: string | null;
    thumbnail: string | null;
    /** Null while Kolibri is not set up in Falcon. */
    url: string | null;
};

const KINDS: Record<string, { label: string; icon: LucideIcon }> = {
    topic: { label: 'Topik', icon: Folder },
    video: { label: 'Video', icon: CirclePlay },
    audio: { label: 'Audio', icon: Headphones },
    exercise: { label: 'Latihan soal', icon: ListChecks },
    document: { label: 'Buku', icon: BookOpen },
    slideshow: { label: 'Salindia', icon: Images },
    html5: { label: 'Permainan', icon: Gamepad2 },
    h5p: { label: 'Permainan', icon: Gamepad2 },
};

export function kolibriKind(kind: string): { label: string; icon: LucideIcon } {
    return KINDS[kind] ?? { label: 'Konten', icon: BookOpen };
}

export function formatMinutes(seconds: number | null): string {
    return seconds ? `${Math.max(1, Math.round(seconds / 60))} menit` : '';
}
