<?php

use App\Addons\Kolibri\KolibriClient;
use App\Http\Controllers\Addons\AttendanceController;
use App\Http\Controllers\Addons\H5pController;
use App\Http\Controllers\Addons\H5pEditorController;
use App\Http\Controllers\Addons\H5pLiveController;
use App\Http\Controllers\Addons\H5pPlayerController;
use App\Http\Controllers\Addons\H5pReportController;
use App\Http\Controllers\Addons\H5pStudentAuthoringController;
use App\Http\Controllers\Addons\KolibriController;
use App\Http\Controllers\Admin\AddonController;
use App\Http\Controllers\Admin\H5pSettingsController;
use App\Http\Controllers\Admin\KolibriSettingsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Calendar\CalendarController;
use App\Http\Controllers\Calendar\CalendarEventController;
use App\Http\Controllers\Content\DestinationController;
use App\Http\Controllers\Content\FolderController;
use App\Http\Controllers\Content\ItemController;
use App\Http\Controllers\Content\LibraryController;
use App\Http\Controllers\Content\TrashController;
use App\Http\Controllers\Content\UploadController;
use App\Http\Controllers\Courses\ClassworkController;
use App\Http\Controllers\Courses\CommentController;
use App\Http\Controllers\Courses\CourseController;
use App\Http\Controllers\Courses\GradebookController;
use App\Http\Controllers\Courses\JoinCourseController;
use App\Http\Controllers\Courses\LibraryImportController;
use App\Http\Controllers\Courses\ManageController;
use App\Http\Controllers\Courses\MemberController;
use App\Http\Controllers\Courses\PostController;
use App\Http\Controllers\Courses\RecapController;
use App\Http\Controllers\Courses\ScheduleController;
use App\Http\Controllers\Courses\TopicController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Install\InstallController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StudentRecapController;
use App\Http\Controllers\Submissions\GradingController;
use App\Http\Controllers\Submissions\SubmissionController;
use App\Http\Controllers\TodoController;
use App\Http\Middleware\EnsureAddonInstalled;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// {course} only ever matches a class, never a library.
Route::bind('course', fn (string $value) => Space::query()->courses()->findOrFail($value));

// Only reachable until Falcon is set up (EnsureInstalled).
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('kode', [InstallController::class, 'verifyCode'])->middleware('throttle:10,1')->name('code');
    Route::post('basis-data', [InstallController::class, 'testDatabase'])->middleware('throttle:20,1')->name('database');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:10,1')->name('store');
});

Route::middleware('auth')->group(function () {
    Route::get('ganti-password', [PasswordController::class, 'edit'])->name('user-password.edit');
    Route::put('ganti-password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::middleware(EnsurePasswordIsChanged::class)->group(function () {
        Route::get('/', HomeController::class)->name('home');
        Route::get('cari', SearchController::class)->name('search');
        Route::get('todo', TodoController::class)->name('todo');
        Route::get('rekap', [StudentRecapController::class, 'index'])->name('student.recap');
        Route::get('rekap/pdf', [StudentRecapController::class, 'pdf'])->middleware('throttle:20,1')->name('student.recap.pdf');
        Route::post('rekap/pengumuman/{post}/baca', [StudentRecapController::class, 'togglePostRead'])->name('student.recap.post-read');

        // Calendar (Kalender)
        Route::get('kalender', [CalendarController::class, 'index'])->name('calendar');
        Route::get('kelas/{course}/beban-tugas', [CalendarController::class, 'load'])->middleware('throttle:120,1')->name('calendar.load');
        Route::post('kalender/acara', [CalendarEventController::class, 'store'])->middleware('throttle:60,1')->name('calendar.events.store');
        Route::put('kalender/acara/{event}', [CalendarEventController::class, 'update'])->name('calendar.events.update');
        Route::delete('kalender/acara/{event}', [CalendarEventController::class, 'destroy'])->name('calendar.events.destroy');

        // Trash (Sampah)
        Route::get('sampah', [TrashController::class, 'index'])->name('trash.index');
        Route::post('sampah/konten/{item}/pulihkan', [TrashController::class, 'restoreItem'])->name('trash.items.restore');
        Route::delete('sampah/konten/{item}', [TrashController::class, 'destroyItem'])->name('trash.items.destroy');
        Route::post('sampah/folder/{folder}/pulihkan', [TrashController::class, 'restoreFolder'])->name('trash.folders.restore');
        Route::delete('sampah/folder/{folder}', [TrashController::class, 'destroyFolder'])->name('trash.folders.destroy');
        Route::delete('sampah', [TrashController::class, 'empty'])->name('trash.empty');

        // Library (Pustaka Saya)
        Route::get('pustaka/{folder?}', [LibraryController::class, 'show'])->name('library.show');
        Route::get('tujuan-simpan', DestinationController::class)->name('destinations');
        Route::post('ruang/{space}/folder', [FolderController::class, 'store'])->name('folders.store');
        Route::patch('folder/{folder}', [FolderController::class, 'update'])->name('folders.update');
        Route::delete('folder/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');

        // Content in any space: the "+ Baru" destinations
        Route::post('ruang/{space}/unggah', [UploadController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('uploads.store');
        Route::get('ruang/{space}/konten/baru', [ItemController::class, 'create'])->name('items.create');
        Route::post('ruang/{space}/konten', [ItemController::class, 'store'])->name('items.store');
        Route::get('konten/{item}', [ItemController::class, 'show'])->name('items.show');
        Route::get('konten/{item}/ubah', [ItemController::class, 'edit'])->name('items.edit');
        Route::put('konten/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::post('konten/{item}/posting', [ItemController::class, 'publish'])->name('items.publish');
        Route::delete('konten/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::get('berkas/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

        // Assignments
        Route::post('konten/{item}/jawaban/berkas', [SubmissionController::class, 'addFiles'])
            ->middleware('throttle:30,1')
            ->name('submissions.files.store');
        Route::delete('jawaban/berkas/{attachment}', [SubmissionController::class, 'removeFile'])->name('submissions.files.destroy');
        Route::post('konten/{item}/serahkan', [SubmissionController::class, 'turnIn'])->name('submissions.turn-in');
        Route::post('konten/{item}/batalkan', [SubmissionController::class, 'unsubmit'])->name('submissions.unsubmit');
        Route::get('konten/{item}/jawaban', [GradingController::class, 'index'])->name('submissions.index');
        Route::put('konten/{item}/jawaban/{student}', [GradingController::class, 'grade'])->name('submissions.grade');

        // Classes
        Route::post('kelas', [CourseController::class, 'store'])->name('courses.store');
        Route::post('gabung', JoinCourseController::class)->middleware('throttle:10,1')->name('courses.join');
        Route::get('kelas/{course}', [CourseController::class, 'show'])->name('courses.show');
        Route::patch('kelas/{course}', [CourseController::class, 'update'])->name('courses.update');
        Route::post('kelas/{course}/kode', [CourseController::class, 'regenerateCode'])->name('courses.code');
        Route::post('kelas/{course}/arsipkan', [CourseController::class, 'archive'])->name('courses.archive');
        Route::post('kelas/{course}/pulihkan', [CourseController::class, 'restore'])->name('courses.restore');
        Route::get('kelas/{course}/tugas-kelas', [ClassworkController::class, 'index'])->name('courses.classwork');
        Route::put('kelas/{course}/urutan', [ClassworkController::class, 'reorder'])->name('courses.reorder');
        Route::post('kelas/{course}/dari-pustaka', [LibraryImportController::class, 'store'])->name('courses.import');
        Route::post('kelas/{course}/topik', [TopicController::class, 'store'])->name('topics.store');
        Route::patch('topik/{topic}', [TopicController::class, 'update'])->name('topics.update');
        Route::delete('topik/{topic}', [TopicController::class, 'destroy'])->name('topics.destroy');
        Route::post('kelas/{course}/pengumuman', [PostController::class, 'store'])->name('posts.store');
        Route::delete('pengumuman/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
        Route::post('pengumuman/{post}/komentar', [CommentController::class, 'storeForPost'])->middleware('throttle:30,1')->name('comments.post.store');
        Route::post('konten/{item}/komentar', [CommentController::class, 'storeForItem'])->middleware('throttle:30,1')->name('comments.item.store');
        Route::post('konten/{item}/komentar-privat/{student}', [CommentController::class, 'storePrivate'])->middleware('throttle:30,1')->name('comments.private.store');
        Route::delete('komentar/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
        Route::get('kelas/{course}/anggota', [MemberController::class, 'index'])->name('courses.members');
        Route::post('kelas/{course}/anggota', [MemberController::class, 'store'])->name('courses.members.store');
        Route::delete('kelas/{course}/anggota/{user}', [MemberController::class, 'destroy'])->name('courses.members.destroy');
        Route::get('kelas/{course}/rekap', [RecapController::class, 'index'])->name('courses.recap');
        Route::get('kelas/{course}/rekap/pdf', [RecapController::class, 'pdf'])->middleware('throttle:20,1')->name('courses.recap.pdf');
        Route::get('kelas/{course}/kelola', [ManageController::class, 'show'])->name('courses.manage');
        Route::post('kelas/{course}/ingatkan/{item}', [ManageController::class, 'remind'])->middleware('throttle:30,1')->name('courses.remind');
        Route::post('kelas/{course}/salin', [ManageController::class, 'duplicate'])->middleware('throttle:10,1')->name('courses.duplicate');
        Route::post('kelas/{course}/jadwal', [ScheduleController::class, 'store'])->name('courses.schedules.store');
        Route::delete('jadwal/{schedule}', [ScheduleController::class, 'destroy'])->name('courses.schedules.destroy');
        Route::get('kelas/{course}/nilai', [GradebookController::class, 'index'])->name('courses.grades');
        Route::post('kelas/{course}/nilai/kolom', [GradebookController::class, 'storeColumn'])->name('courses.grades.columns.store');
        Route::patch('kelas/{course}/nilai/kolom/{column}', [GradebookController::class, 'updateColumn'])->name('courses.grades.columns.update');
        Route::delete('kelas/{course}/nilai/kolom/{column}', [GradebookController::class, 'destroyColumn'])->name('courses.grades.columns.destroy');
        Route::put('kelas/{course}/nilai/sel', [GradebookController::class, 'updateCell'])->name('courses.grades.cell');
        Route::post('kelas/{course}/nilai/tugas/{item}/kembalikan', [GradebookController::class, 'returnAssignment'])->name('courses.grades.return-all');
        Route::get('kelas/{course}/nilai/ekspor', [GradebookController::class, 'export'])->name('courses.grades.export');

        // Add-on: H5P interactive content (only active when the h5p add-on is installed).
        Route::middleware(EnsureAddonInstalled::class.':h5p')->group(function () {
            Route::get('kelas/{course}/live', [H5pLiveController::class, 'index'])->name('courses.live');
            Route::post('kelas/{course}/live', [H5pLiveController::class, 'store'])->name('courses.live.store');
            Route::post('kelas/{course}/karya-h5p', [H5pStudentAuthoringController::class, 'store'])->name('courses.h5p.student.store');

            Route::prefix('h5p')->name('h5p.')->group(function () {
                Route::prefix('studio')->name('studio.')->controller(H5pEditorController::class)->group(function () {
                    Route::get('editor', 'show')->name('editor');
                    Route::match(['get', 'post'], 'ajax/libraries', 'libraries')->name('libraries');
                    Route::post('ajax/translations', 'translations')->name('translations');
                    Route::post('ajax/files', 'upload')->middleware('throttle:120,1')->name('upload');
                    Route::get('berkas/{path}', 'draft')->where('path', '.*')->name('draft');
                });

                Route::get('{item}/putar', [H5pPlayerController::class, 'show'])->name('play');
                Route::get('{item}/berkas/{path}', [H5pController::class, 'asset'])->where('path', '.*')->name('asset');
                Route::get('{item}/unduh', [H5pController::class, 'download'])->name('download');
                Route::get('{item}/state', [H5pController::class, 'getState'])->name('state.get');
                Route::post('{item}/state', [H5pController::class, 'saveState'])->middleware('throttle:120,1')->name('state.save');
                Route::post('{item}/xapi', [H5pController::class, 'xapi'])->middleware('throttle:60,1')->name('xapi');
                Route::get('{item}/laporan', [H5pReportController::class, 'index'])->name('reports.index');
                Route::get('{item}/laporan/ekspor', [H5pReportController::class, 'export'])->name('reports.export');

                Route::get('live/{session}', [H5pLiveController::class, 'show'])->name('live.show');
                Route::get('live/{session}/poll', [H5pLiveController::class, 'poll'])->middleware('throttle:120,1')->name('live.poll');
                Route::post('live/{session}/jawab', [H5pLiveController::class, 'respond'])->middleware('throttle:60,1')->name('live.respond');
                Route::post('live/{session}/bingung', [H5pLiveController::class, 'confuse'])->middleware('throttle:60,1')->name('live.confuse');
                Route::post('live/{session}/lanjut', [H5pLiveController::class, 'advance'])->name('live.advance');
                Route::get('live/{session}/ekspor', [H5pLiveController::class, 'export'])->name('live.export');
            });
        });

        // Add-on: Attendance / Presensi Kelas (only active when the attendance add-on is installed).
        Route::middleware(EnsureAddonInstalled::class.':attendance')->group(function () {
            Route::get('kelas/{course}/presensi', [AttendanceController::class, 'index'])->name('courses.attendance');
            Route::post('kelas/{course}/presensi', [AttendanceController::class, 'store'])->name('courses.attendance.store');
            Route::get('kelas/{course}/presensi/ekspor', [AttendanceController::class, 'export'])->name('courses.attendance.export');
            Route::post('presensi/{session}/hadir-semua', [AttendanceController::class, 'markAllPresent'])->name('attendance.mark-all');
            Route::put('presensi/{session}/catatan', [AttendanceController::class, 'updateRecords'])->name('attendance.records.update');
            Route::post('presensi/{session}/kode', [AttendanceController::class, 'toggleCode'])->name('attendance.code');
            Route::post('presensi/{session}/masuk', [AttendanceController::class, 'checkIn'])->middleware('throttle:30,1')->name('attendance.checkin');
            Route::delete('presensi/{session}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
        });

        // Add-on: content from the school's Kolibri server.
        Route::middleware(EnsureAddonInstalled::class.':kolibri')->group(function () {
            Route::get('kolibri/jelajah', [KolibriController::class, 'browse'])->middleware('throttle:120,1')->name('kolibri.browse');
            Route::get('kolibri/gambar/{file}', [KolibriController::class, 'image'])->where('file', KolibriClient::IMAGE_PATTERN)->name('kolibri.image');
            Route::post('ruang/{space}/kolibri', [KolibriController::class, 'store'])->middleware('throttle:30,1')->name('kolibri.store');
        });

        // Notifications
        Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifikasi/{id}', [NotificationController::class, 'open'])->name('notifications.open');

        // Administration: admins only, and the password must be confirmed again.
        Route::middleware(['can:viewAny,'.User::class, 'password.confirm'])->prefix('admin')->name('admin.')->group(function () {
            Route::get('pengguna', [UserController::class, 'index'])->name('users.index');
            Route::post('pengguna', [UserController::class, 'store'])->name('users.store');
            Route::get('pengguna/impor', [UserImportController::class, 'create'])->name('users.import');
            Route::post('pengguna/impor', [UserImportController::class, 'store'])->name('users.import.store');
            Route::patch('pengguna/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('pengguna/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::get('pengaya', [AddonController::class, 'index'])->name('addons.index');
            Route::post('pengaya/{addon}/pasang', [AddonController::class, 'install'])->name('addons.install');
            Route::delete('pengaya/{addon}', [AddonController::class, 'uninstall'])->name('addons.uninstall');
            Route::get('pengaya/h5p', [H5pSettingsController::class, 'edit'])->name('addons.h5p.edit');
            Route::put('pengaya/h5p', [H5pSettingsController::class, 'update'])->name('addons.h5p.update');
            Route::post('pengaya/h5p/pustaka', [H5pSettingsController::class, 'installLibraries'])->name('addons.h5p.libraries.install');
            Route::post('pengaya/h5p/pustaka/unggah', [H5pSettingsController::class, 'uploadLibraries'])->name('addons.h5p.libraries.upload');
            Route::get('pengaya/kolibri', [KolibriSettingsController::class, 'edit'])->name('addons.kolibri.edit');
            Route::put('pengaya/kolibri', [KolibriSettingsController::class, 'update'])->name('addons.kolibri.update');
            Route::get('pengaturan', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('pengaturan', [SettingsController::class, 'update'])->name('settings.update');
            Route::get('pengaturan/periksa-domain', [SettingsController::class, 'check'])->middleware('throttle:20,1')->name('settings.check');
        });
    });
});
