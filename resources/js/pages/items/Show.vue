<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    ExternalLink,
    Pencil,
    Send,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import ItemController from '@/actions/App/Http/Controllers/Content/ItemController';
import CommentController from '@/actions/App/Http/Controllers/Courses/CommentController';
import AttachmentList from '@/components/content/AttachmentList.vue';
import CommentThread from '@/components/content/CommentThread.vue';
import H5pPlayer from '@/components/content/H5pPlayer.vue';
import type { H5pConfig } from '@/components/content/H5pPlayer.vue';
import ItemIcon from '@/components/content/ItemIcon.vue';
import KolibriCard from '@/components/content/KolibriCard.vue';
import SubmissionPanel from '@/components/content/SubmissionPanel.vue';
import type { StudentSubmission } from '@/components/content/SubmissionPanel.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, isPast } from '@/lib/format';
import type { KolibriCardData } from '@/lib/kolibri';
import { index as submissionsIndex } from '@/routes/submissions';
import type { Attachment, CommentItem, ItemSummary, SpaceRef } from '@/types';

const props = defineProps<{
    item: ItemSummary & {
        body: string | null;
        maxPoints: number | null;
        creator: string | null;
        topic: string | null;
        attachments: Attachment[];
    };
    space: SpaceRef;
    can: { update: boolean; submit: boolean };
    submission?: StudentSubmission | null;
    submissionStats?: { students: number; turnedIn: number };
    comments?: CommentItem[];
    privateComments?: CommentItem[];
    h5p?: H5pConfig;
    kolibri?: KolibriCardData | null;
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id ?? null);

function destroy(): void {
    if (confirm(`Hapus "${props.item.title}"?`)) {
        router.delete(ItemController.destroy.url(props.item.id));
    }
}
</script>

<template>
    <Head :title="item.title" />

    <div
        class="mx-auto grid w-full max-w-5xl gap-6 p-6 lg:grid-cols-[1fr_20rem]"
    >
        <article class="grid content-start gap-5">
            <header class="flex gap-4 border-b pb-4">
                <ItemIcon :type="item.type" :preview="item.file?.preview" />
                <div class="min-w-0 flex-1">
                    <h1 class="text-2xl font-semibold break-words">
                        {{ item.title }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        <span v-if="item.creator">{{ item.creator }} · </span>
                        {{ formatDateTime(item.publishedAt ?? item.createdAt) }}
                        <span v-if="item.topic"> · {{ item.topic }}</span>
                    </p>
                    <div
                        v-if="item.type === 'assignment'"
                        class="mt-2 flex flex-wrap gap-4 text-sm"
                    >
                        <span v-if="item.maxPoints !== null"
                            >{{ item.maxPoints }} poin</span
                        >
                        <span
                            v-if="item.dueAt"
                            :class="
                                isPast(item.dueAt) ? 'text-destructive' : ''
                            "
                        >
                            Tenggat {{ formatDateTime(item.dueAt) }}
                        </span>
                        <span v-else class="text-muted-foreground"
                            >Tanpa tenggat</span
                        >
                    </div>
                    <p
                        v-if="item.isScheduled"
                        class="mt-2 inline-block rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-medium text-blue-800 dark:bg-blue-950 dark:text-blue-200"
                    >
                        Dijadwalkan terbit
                        {{ formatDateTime(item.publishedAt) }}
                    </p>
                    <p
                        v-else-if="!item.isPublished"
                        class="mt-2 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                    >
                        Draf, belum terlihat oleh siswa
                    </p>
                </div>
            </header>

            <div v-if="can.update" class="flex flex-wrap gap-2">
                <Button
                    v-if="!item.isPublished"
                    size="sm"
                    data-test="publish"
                    @click="router.post(ItemController.publish.url(item.id))"
                >
                    <Send /> Posting
                </Button>
                <Button
                    v-if="submissionStats"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="submissionsIndex(item.id)">
                        <Users /> Jawaban siswa ({{
                            submissionStats.turnedIn
                        }}/{{ submissionStats.students }})
                    </Link>
                </Button>
                <Link
                    v-if="h5p?.reportUrl"
                    :href="h5p.reportUrl"
                    class="inline-flex items-center gap-1.5 rounded-xl border-2 border-b-4 border-emerald-600 bg-emerald-500 px-3 py-1 text-xs font-extrabold text-white transition-all hover:bg-emerald-400 active:translate-y-0.5 active:border-b-2"
                    data-test="h5p-report-link"
                >
                    <BarChart3 class="size-3.5" />
                    Laporan H5P
                </Link>
                <Button as-child size="sm" variant="outline">
                    <Link :href="ItemController.edit.url(item.id)"
                        ><Pencil /> Ubah</Link
                    >
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    class="text-destructive"
                    @click="destroy"
                >
                    <Trash2 /> Hapus
                </Button>
            </div>

            <a
                v-if="item.type === 'link' && item.url"
                :href="item.url"
                target="_blank"
                rel="noopener noreferrer"
                class="flex items-center gap-2 rounded-xl border p-4 text-sm font-medium text-primary hover:bg-accent"
            >
                <ExternalLink class="size-4" /> {{ item.url }}
            </a>

            <H5pPlayer
                v-if="item.type === 'h5p' && h5p"
                :h5p="h5p"
                :max-points="item.maxPoints"
            />

            <KolibriCard v-if="kolibri" :resource="kolibri" />

            <!-- Sanitized on the server by App\Support\RichText. -->
            <div v-if="item.body" class="prose-falcon" v-html="item.body" />

            <AttachmentList
                v-if="item.attachments.length > 0"
                :attachments="item.attachments"
                previews
            />

            <CommentThread
                v-if="space.kind === 'course'"
                :comments="comments ?? []"
                :post-url="CommentController.storeForItem.url(item.id)"
                title="Komentar kelas"
                placeholder="Tulis komentar atau pertanyaan untuk kelas..."
            />
        </article>

        <div v-if="can.submit" class="grid content-start gap-4">
            <SubmissionPanel
                :item-id="item.id"
                :due-at="item.dueAt"
                :max-points="item.maxPoints"
                :submission="submission ?? null"
            />
            <CommentThread
                v-if="currentUserId !== null"
                is-private
                :comments="privateComments ?? []"
                :post-url="
                    CommentController.storePrivate.url({
                        item: item.id,
                        student: currentUserId,
                    })
                "
                title="Komentar privat ke guru"
                placeholder="Tulis komentar privat..."
            />
        </div>
    </div>
</template>
