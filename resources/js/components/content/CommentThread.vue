<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Lock, MessageSquare, SendHorizontal, Trash2 } from '@lucide/vue';
import CommentController from '@/actions/App/Http/Controllers/Courses/CommentController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/format';
import type { CommentItem } from '@/types';

const props = withDefaults(
    defineProps<{
        comments: CommentItem[];
        postUrl: string;
        title?: string;
        placeholder?: string;
        compact?: boolean;
        isPrivate?: boolean;
    }>(),
    {
        title: undefined,
        placeholder: 'Tulis komentar...',
        compact: false,
        isPrivate: false,
    },
);

const form = useForm({ body: '' });

function submit(): void {
    if (!form.body.trim()) {
        return;
    }

    form.post(props.postUrl, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function remove(id: number): void {
    if (!confirm('Hapus komentar ini?')) {
        return;
    }

    router.delete(CommentController.destroy.url(id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <div
        :class="[
            'grid gap-3',
            compact ? 'mt-3 border-t pt-3' : 'rounded-2xl border p-5',
        ]"
        data-test="comment-thread"
    >
        <div
            v-if="title || comments.length > 0"
            class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
        >
            <Lock v-if="isPrivate" class="size-3.5 shrink-0" />
            <MessageSquare v-else class="size-3.5 shrink-0" />
            <span>
                {{ title ?? 'Komentar' }}
                <template v-if="comments.length > 0">
                    ({{ comments.length }})
                </template>
            </span>
        </div>

        <ul v-if="comments.length > 0" class="grid gap-2.5">
            <li
                v-for="comment in comments"
                :key="comment.id"
                class="group flex items-start gap-2.5 text-sm"
                data-test="comment-item"
            >
                <span
                    class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground"
                >
                    {{ (comment.author ?? '?').charAt(0).toUpperCase() }}
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-medium">{{ comment.author }}</span>
                        <Badge
                            v-if="comment.authorRole === 'teacher'"
                            variant="secondary"
                            class="px-1.5 py-0 text-[10px]"
                        >
                            Guru
                        </Badge>
                        <span
                            v-if="comment.date"
                            class="text-xs text-muted-foreground"
                        >
                            {{ formatDateTime(comment.date) }}
                        </span>
                    </div>
                    <p
                        class="mt-0.5 text-sm whitespace-pre-line text-foreground/90"
                    >
                        {{ comment.body }}
                    </p>
                </div>
                <button
                    v-if="comment.canDelete"
                    type="button"
                    class="rounded p-1 text-muted-foreground opacity-0 transition group-hover:opacity-100 hover:bg-accent hover:text-destructive focus:opacity-100"
                    aria-label="Hapus komentar"
                    @click="remove(comment.id)"
                >
                    <Trash2 class="size-3.5" />
                </button>
            </li>
        </ul>

        <form class="grid gap-1" @submit.prevent="submit">
            <div class="flex items-center gap-2">
                <Input
                    v-model="form.body"
                    :placeholder="placeholder"
                    class="h-9 text-sm"
                    :disabled="form.processing"
                    data-test="comment-input"
                />
                <Button
                    type="submit"
                    size="sm"
                    variant="outline"
                    class="h-9 shrink-0 px-3"
                    :disabled="form.processing || !form.body.trim()"
                    aria-label="Kirim komentar"
                    data-test="comment-submit"
                >
                    <SendHorizontal class="size-4" />
                </Button>
            </div>
            <InputError :message="form.errors.body" />
        </form>
    </div>
</template>
