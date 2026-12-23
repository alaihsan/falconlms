<?php

namespace App\Http\Controllers\Courses;

use App\Actions\Submissions\SubmissionWorkflow;
use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Item;
use App\Models\Post;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\CommentPosted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * Two-way comments on Forum posts, classwork items (class comments)
 * and student submissions (private comments between student and teacher).
 */
class CommentController extends Controller
{
    /**
     * Reply to an announcement on the class Forum.
     */
    public function storeForPost(Request $request, Post $post): RedirectResponse
    {
        $course = $post->space;
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $comment = $this->createComment($post, $user, $this->validatedBody($request));

        $recipients = $course->users()
            ->wherePivot('role', MemberRole::Teacher->value)
            ->get()
            ->when($post->author !== null, fn ($list) => $list->push($post->author))
            ->unique('id')
            ->reject(fn (User $recipient) => $recipient->id === $user->id);

        if ($recipients->isNotEmpty()) {
            Notification::send(
                $recipients,
                new CommentPosted(
                    $comment->load('author'),
                    __('New comment in :course', ['course' => $course->name]),
                    route('courses.show', $course, false),
                ),
            );
        }

        return back();
    }

    /**
     * Post a public class comment on a material or assignment.
     */
    public function storeForItem(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('view', $item);
        abort_unless($item->space->isCourse(), 404);

        /** @var User $user */
        $user = $request->user();
        $comment = $this->createComment($item, $user, $this->validatedBody($request));

        $recipients = $item->space->users()
            ->wherePivot('role', MemberRole::Teacher->value)
            ->get()
            ->reject(fn (User $recipient) => $recipient->id === $user->id);

        if ($recipients->isNotEmpty()) {
            Notification::send(
                $recipients,
                new CommentPosted(
                    $comment->load('author'),
                    __('New comment on :title', ['title' => $item->title]),
                    route('items.show', $item, false),
                ),
            );
        }

        return back();
    }

    /**
     * Post a private two-way comment on a student's assignment submission.
     * Only that student and the class's teachers/admins may participate.
     */
    public function storePrivate(Request $request, Item $item, User $student, SubmissionWorkflow $workflow): RedirectResponse
    {
        $course = $item->space;
        abort_unless($item->isAssignment() && $course->isCourse(), 404);
        abort_unless($course->roleOf($student) === MemberRole::Student, 404);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        // Either the student themselves (on a published assignment) or a teacher/admin of the class.
        abort_unless(
            $canManage || ($user->id === $student->id && $item->isPublished()),
            403,
        );

        $submission = $workflow->forStudent($item, $student);
        $comment = $this->createComment($submission, $user, $this->validatedBody($request));

        if ($user->id === $student->id) {
            $teachers = $course->users()
                ->wherePivot('role', MemberRole::Teacher->value)
                ->get()
                ->reject(fn (User $recipient) => $recipient->id === $user->id);

            if ($teachers->isNotEmpty()) {
                Notification::send(
                    $teachers,
                    new CommentPosted(
                        $comment->load('author'),
                        __('Private comment on :title', ['title' => $item->title]),
                        route('submissions.index', $item, false),
                    ),
                );
            }
        } else {
            $student->notify(new CommentPosted(
                $comment->load('author'),
                __('Private comment on :title', ['title' => $item->title]),
                route('items.show', $item, false),
            ));
        }

        return back();
    }

    /**
     * Delete a comment (its author, or any teacher/admin of the class).
     */
    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $space = $this->spaceFor($comment);

        abort_unless(
            $comment->author_id === $user->id || ($space !== null && $user->can('manage', $space)),
            403,
        );

        $comment->delete();

        return back();
    }

    private function createComment(Post|Item|Submission $target, User $author, string $body): Comment
    {
        $comment = new Comment(['body' => $body]);
        $comment->forceFill(['author_id' => $author->id]);
        $target->comments()->save($comment);

        return $comment;
    }

    private function validatedBody(Request $request): string
    {
        /** @var array{body: string} $data */
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        return trim($data['body']);
    }

    private function spaceFor(Comment $comment): ?Space
    {
        $target = $comment->commentable;

        return match (true) {
            $target instanceof Post => $target->space,
            $target instanceof Item => $target->space,
            $target instanceof Submission => $target->item->space,
            default => null,
        };
    }
}
