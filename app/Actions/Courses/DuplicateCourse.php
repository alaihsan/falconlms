<?php

namespace App\Actions\Courses;

use App\Actions\Content\CopyItem;
use App\Models\CourseSchedule;
use App\Models\Item;
use App\Models\Space;
use App\Models\Topic;
use App\Models\User;
use App\Support\TaskRecap;
use Illuminate\Support\Facades\DB;

class DuplicateCourse
{
    public function __construct(private CreateCourse $createCourse, private CopyItem $copyItem) {}

    /**
     * Copy a class for a new group or semester: topics, classwork and lesson
     * times. Students, their work and scores stay behind, and everything is
     * a draft without a deadline until the teacher posts it.
     *
     * @param  array{name: string, section?: string|null, subject?: string|null}  $data
     */
    public function handle(Space $source, User $user, array $data): Space
    {
        return DB::transaction(function () use ($source, $user, $data) {
            $copy = $this->createCourse->handle($user, $data);
            $topics = [];

            foreach ($source->topics()->get() as $topic) {
                $topics[$topic->id] = $copy->topics()->create(['name' => $topic->name, 'position' => $topic->position]);
            }

            $items = Item::query()
                ->with(['attachments', 'h5pPackage', 'kolibriResource'])
                ->where('space_id', $source->id)
                ->orderByDesc('position')
                ->orderBy('id')
                ->get()
                ->reject(fn (Item $item) => TaskRecap::isStudentWork($item));

            // Each copy goes to the top, so the last one goes first.
            foreach ($items as $item) {
                /** @var Topic|null $topic */
                $topic = $topics[$item->topic_id] ?? null;
                $this->copyItem->handle($item, $copy, null, $topic, $user, false);
            }

            foreach ($source->schedules()->get() as $schedule) {
                /** @var CourseSchedule $schedule */
                $copy->schedules()->create($schedule->only(['weekday', 'starts_at', 'ends_at', 'room']));
            }

            return $copy;
        });
    }
}
