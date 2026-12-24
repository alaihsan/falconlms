<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CalendarEventController from '@/actions/App/Http/Controllers/Calendar/CalendarEventController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useNewActions } from '@/composables/useNewActions';
import type { CreationContext } from '@/types';

defineProps<{ open: boolean }>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const page = usePage<{ context?: CreationContext; courseId?: number | null }>();
const { eventDraft } = useNewActions();

const entry = eventDraft.value.entry;
const event = entry?.event ?? null;
const isAdmin = computed(() => page.props.auth.user?.role === 'admin');

const courses = computed(() => {
    const list = [...(page.props.nav?.courses ?? [])];
    const here = page.props.context?.space;

    // An admin can also open a class they are not a member of.
    if (
        here?.kind === 'course' &&
        !list.some((course) => course.id === here.id)
    ) {
        list.unshift({ id: here.id, name: here.name });
    }

    return list;
});

function initialSpace(): number | '' {
    const here = page.props.context?.space;

    if (here?.kind === 'course') {
        return here.id;
    }

    return isAdmin.value ? '' : (courses.value[0]?.id ?? '');
}

const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: page.props.timezone || undefined,
}).format(new Date());

const form = useForm({
    title: event?.title ?? '',
    kind: event?.kind ?? 'activity',
    space_id: event ? event.spaceId : initialSpace(),
    all_day: event?.allDay ?? false,
    date: entry?.date ?? eventDraft.value.date ?? today,
    end_date: entry?.endDate ?? '',
    time: entry?.time ?? '07:00',
    end_time: entry?.endTime ?? '08:00',
    location: event?.location ?? '',
    description: event?.description ?? '',
});

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    form.transform((data) => ({
        ...data,
        space_id: data.space_id === '' ? null : data.space_id,
        end_date: data.end_date || null,
        end_time: data.end_time || null,
    }));

    if (event) {
        form.put(CalendarEventController.update.url(event.id), options);
    } else {
        form.post(CalendarEventController.store.url(), options);
    }
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md">
            <form class="grid gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{
                        event ? 'Ubah acara' : 'Acara baru'
                    }}</DialogTitle>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="event-title">Nama acara</Label>
                    <Input
                        id="event-title"
                        v-model="form.title"
                        v-focus
                        required
                        maxlength="150"
                        autocomplete="off"
                        placeholder="Ulangan harian Bab 2"
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="event-kind">Jenis</Label>
                        <select
                            id="event-kind"
                            v-model="form.kind"
                            :class="selectClass"
                        >
                            <option value="activity">Kegiatan</option>
                            <option value="exam">Ulangan</option>
                            <option value="meeting">Pertemuan</option>
                            <option value="holiday">Libur</option>
                        </select>
                    </div>
                    <div v-if="!event" class="grid gap-2">
                        <Label for="event-course">Untuk</Label>
                        <select
                            id="event-course"
                            v-model="form.space_id"
                            :class="selectClass"
                        >
                            <option v-if="isAdmin" value="">
                                Seluruh sekolah
                            </option>
                            <option v-else-if="courses.length === 0" value="">
                                Belum ada kelas
                            </option>
                            <option
                                v-for="course in courses"
                                :key="course.id"
                                :value="course.id"
                            >
                                {{ course.name }}
                            </option>
                        </select>
                    </div>
                </div>
                <InputError :message="form.errors.space_id" />
                <p
                    v-if="form.kind === 'holiday'"
                    class="text-xs text-muted-foreground"
                >
                    Jadwal pelajaran pada hari libur tidak ditampilkan di
                    kalender.
                </p>

                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.all_day" type="checkbox" />
                    Sepanjang hari
                </label>

                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="event-date">Tanggal</Label>
                        <Input
                            id="event-date"
                            v-model="form.date"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.date" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="event-end-date">Sampai (opsional)</Label>
                        <Input
                            id="event-end-date"
                            v-model="form.end_date"
                            type="date"
                            :min="form.date"
                        />
                        <InputError :message="form.errors.end_date" />
                    </div>
                    <template v-if="!form.all_day">
                        <div class="grid gap-2">
                            <Label for="event-time">Mulai</Label>
                            <Input
                                id="event-time"
                                v-model="form.time"
                                type="time"
                                required
                            />
                            <InputError :message="form.errors.time" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="event-end-time">Selesai</Label>
                            <Input
                                id="event-end-time"
                                v-model="form.end_time"
                                type="time"
                            />
                            <InputError :message="form.errors.end_time" />
                        </div>
                    </template>
                </div>

                <div class="grid gap-2">
                    <Label for="event-location">Tempat (opsional)</Label>
                    <Input
                        id="event-location"
                        v-model="form.location"
                        maxlength="100"
                        autocomplete="off"
                    />
                    <InputError :message="form.errors.location" />
                </div>
                <div class="grid gap-2">
                    <Label for="event-description">Keterangan (opsional)</Label>
                    <Textarea
                        id="event-description"
                        v-model="form.description"
                        rows="3"
                        maxlength="2000"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="emit('update:open', false)"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
