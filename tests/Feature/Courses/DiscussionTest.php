<?php

use App\Models\Comment;
use App\Models\Item;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Notifications\CommentPosted;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->teacher = User::factory()->teacher()->create(['name' => 'Bu Sari']);
    $this->student = User::factory()->create(['name' => 'Andi']);
    $this->classmate = User::factory()->create(['name' => 'Budi']);
    $this->outsider = User::factory()->create(['name' => 'Tamu']);
    $this->course = Space::factory()
        ->withTeacher($this->teacher)
        ->withStudents([$this->student, $this->classmate])
        ->create(['name' => 'Kimia X']);
});

test('students and teachers can discuss via Forum post comments and moderate them', function () {
    $post = new Post(['body' => 'Silakan baca Bab 1 sebelum pertemuan besok.']);
    $post->forceFill(['space_id' => $this->course->id, 'author_id' => $this->teacher->id])->save();

    // Outsider cannot comment.
    $this->actingAs($this->outsider)
        ->post(route('comments.post.store', $post), ['body' => 'Halo'])
        ->assertForbidden();

    // Student replies to announcement.
    $this->actingAs($this->student)
        ->post(route('comments.post.store', $post), ['body' => 'Baik Bu, halaman berapa saja?'])
        ->assertRedirect();

    $studentComment = Comment::query()->sole();
    Notification::assertSentTo($this->teacher, CommentPosted::class);

    // Teacher replies back.
    $this->actingAs($this->teacher)
        ->post(route('comments.post.store', $post), ['body' => 'Halaman 10 sampai 18 ya.'])
        ->assertRedirect();

    // Forum page includes both comments in chronological order.
    $this->actingAs($this->student)->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('feed.0.comments.0.body', 'Baik Bu, halaman berapa saja?')
            ->where('feed.0.comments.1.body', 'Halaman 10 sampai 18 ya.')
            ->where('feed.0.comments.1.authorRole', 'teacher'),
        );

    // Classmate cannot delete student's comment, but teacher can moderate it.
    $this->actingAs($this->classmate)->delete(route('comments.destroy', $studentComment))->assertForbidden();
    $this->actingAs($this->teacher)->delete(route('comments.destroy', $studentComment))->assertRedirect();
    expect(Comment::query()->whereKey($studentComment->id)->exists())->toBeFalse();
});

test('class members can post public class comments on published items only', function () {
    $material = Item::factory()->create(['space_id' => $this->course->id, 'title' => 'Struktur Atom']);
    $draft = Item::factory()->draft()->create(['space_id' => $this->course->id, 'title' => 'Draf Rahasia']);

    $this->actingAs($this->student)
        ->post(route('comments.item.store', $draft), ['body' => 'Bisa lihat?'])
        ->assertForbidden();

    $this->actingAs($this->student)
        ->post(route('comments.item.store', $material), ['body' => 'Apakah ini masuk ujian?'])
        ->assertRedirect();

    Notification::assertSentTo($this->teacher, CommentPosted::class);

    $this->actingAs($this->teacher)->get(route('items.show', $material))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('comments', 1)
            ->where('comments.0.body', 'Apakah ini masuk ujian?'),
        );
});

test('student and teacher have a private two-way comment thread on an assignment that classmates cannot access', function () {
    $assignment = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Latihan Stoikiometri',
    ]);

    // Classmate cannot post in student's private thread.
    $this->actingAs($this->classmate)
        ->post(route('comments.private.store', [$assignment, $this->student]), ['body' => 'Intip'])
        ->assertForbidden();

    // Student sends a private comment to the teacher.
    $this->actingAs($this->student)
        ->post(route('comments.private.store', [$assignment, $this->student]), ['body' => 'Bu, soal nomor 3 saya kurang paham.'])
        ->assertRedirect();

    Notification::assertSentTo($this->teacher, CommentPosted::class);

    // Teacher replies privately.
    $this->actingAs($this->teacher)
        ->post(route('comments.private.store', [$assignment, $this->student]), ['body' => 'Gunakan rumus mol = massa / Mr ya.'])
        ->assertRedirect();

    Notification::assertSentTo($this->student, CommentPosted::class);

    // Student sees both private comments; classmate sees none.
    $this->actingAs($this->student)->get(route('items.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page
            ->has('privateComments', 2)
            ->where('privateComments.0.body', 'Bu, soal nomor 3 saya kurang paham.')
            ->where('privateComments.1.body', 'Gunakan rumus mol = massa / Mr ya.'),
        );

    $this->actingAs($this->classmate)->get(route('items.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page->has('privateComments', 0));

    // Teacher sees them on the grading page under the right student.
    $this->actingAs($this->teacher)->get(route('submissions.index', $assignment))
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.0.id', $this->student->id)
            ->has('students.0.privateComments', 2)
            ->has('students.1.privateComments', 0),
        );
});
