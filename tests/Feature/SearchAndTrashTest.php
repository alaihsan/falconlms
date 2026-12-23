<?php

use App\Actions\Content\DeleteFolder;
use App\Models\Folder;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('global search finds courses, folders and items while strictly respecting permissions', function () {
    $teacher = User::factory()->teacher()->create();
    $otherTeacher = User::factory()->teacher()->create();
    $student = User::factory()->create();

    $course = Space::factory()->withTeacher($teacher)->withStudents([$student])->create(['name' => 'Biologi X']);
    $otherCourse = Space::factory()->withTeacher($otherTeacher)->create(['name' => 'Biologi Rahasia']);

    $library = Space::personalLibraryFor($teacher);
    $folder = Folder::factory()->create(['space_id' => $library->id, 'name' => 'Biologi Sel']);

    $published = Item::factory()->create(['space_id' => $course->id, 'title' => 'Pengantar Biologi']);
    Item::factory()->draft()->create(['space_id' => $course->id, 'title' => 'Draf Biologi']);
    Item::factory()->create(['space_id' => $otherCourse->id, 'title' => 'Materi Biologi Lain']);

    // Teacher sees own course, own folder, and both published + draft items in their class (never other teacher's).
    $this->actingAs($teacher)->get(route('search', ['q' => 'Biologi']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Search')
            ->has('results.courses', 1)
            ->where('results.courses.0.id', $course->id)
            ->has('results.folders', 1)
            ->where('results.folders.0.id', $folder->id)
            ->has('results.items', 2),
        );

    // Student only sees their enrolled course and published items (no drafts, no folders, no other classes).
    $this->actingAs($student)->get(route('search', ['q' => 'Biologi']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('results.courses', 1)
            ->has('results.folders', 0)
            ->has('results.items', 1)
            ->where('results.items.0.id', $published->id),
        );
});

test('teachers can view, restore, permanently delete and empty trash, while students and other teachers are blocked', function () {
    Storage::fake('local');

    $teacher = User::factory()->teacher()->create();
    $otherTeacher = User::factory()->teacher()->create();
    $student = User::factory()->create();

    $library = Space::personalLibraryFor($teacher);
    $folder = Folder::factory()->create(['space_id' => $library->id, 'name' => 'Folder Lama']);
    $nestedItem = Item::factory()->create(['space_id' => $library->id, 'folder_id' => $folder->id, 'title' => 'Dalam Folder']);
    $standalone = Item::factory()->create(['space_id' => $library->id, 'title' => 'File Lepas']);
    $attachment = Uploads::attach($standalone, UploadedFile::fake()->create('catatan.pdf', 10, 'application/pdf'), $teacher);

    // Soft-delete folder (with nested item) and standalone item.
    app(DeleteFolder::class)->handle($folder);
    $standalone->delete();

    // Students cannot access Trash.
    $this->actingAs($student)->get(route('trash.index'))->assertForbidden();

    // Teacher sees 1 top-level folder and 1 standalone item (nested item is grouped under its folder).
    $this->actingAs($teacher)->get(route('trash.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Trash')
            ->has('folders', 1)
            ->where('folders.0.id', $folder->id)
            ->has('items', 1)
            ->where('items.0.id', $standalone->id),
        );

    // Another teacher cannot restore or delete this teacher's trashed items.
    $this->actingAs($otherTeacher)->post(route('trash.folders.restore', $folder->id))->assertForbidden();
    $this->actingAs($otherTeacher)->delete(route('trash.items.destroy', $standalone->id))->assertForbidden();

    // Restoring the folder restores both the folder and its nested item.
    $this->actingAs($teacher)->post(route('trash.folders.restore', $folder->id))->assertRedirect();
    expect(Folder::query()->whereKey($folder->id)->exists())->toBeTrue()
        ->and(Item::query()->whereKey($nestedItem->id)->exists())->toBeTrue();

    // Permanently deleting the standalone item deletes the DB row and physical file.
    Storage::disk('local')->assertExists($attachment->path);
    $this->actingAs($teacher)->delete(route('trash.items.destroy', $standalone->id))->assertRedirect();
    expect(Item::withTrashed()->whereKey($standalone->id)->exists())->toBeFalse();
    Storage::disk('local')->assertMissing($attachment->path);

    // Empty trash clears everything remaining.
    $extra = Item::factory()->create(['space_id' => $library->id, 'title' => 'Akan Dikosongkan']);
    $extra->delete();
    $this->actingAs($teacher)->delete(route('trash.empty'))->assertRedirect();
    expect(Item::onlyTrashed()->where('space_id', $library->id)->count())->toBe(0);
});
