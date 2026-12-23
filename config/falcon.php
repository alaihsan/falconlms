<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    |
    | Files are stored on the private "local" disk and are only served after
    | an authorization check. The allow-list leaves out HTML, SVG and other
    | types that a browser could execute.
    |
    */

    'uploads' => [
        'max_kilobytes' => (int) env('FALCON_UPLOAD_MAX_MB', 100) * 1024,

        'extensions' => [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv',
            'jpg', 'jpeg', 'png', 'gif', 'webp',
            'mp4', 'webm', 'mov', 'm4v', 'mp3', 'wav', 'm4a', 'ogg',
            'zip',
        ],

        // Files per request when uploading a whole folder.
        'max_files' => (int) env('FALCON_UPLOAD_MAX_FILES', 50),

        // Total size one account may store, by role. 0 means no limit.
        'quota_megabytes' => [
            'student' => (int) env('FALCON_QUOTA_STUDENT_MB', 500),
            'teacher' => (int) env('FALCON_QUOTA_TEACHER_MB', 10240),
            'admin' => (int) env('FALCON_QUOTA_ADMIN_MB', 0),
            'guardian' => (int) env('FALCON_QUOTA_GUARDIAN_MB', 100),
        ],

        // Uploads are refused when the disk would drop below this much free space.
        'min_free_megabytes' => (int) env('FALCON_MIN_FREE_DISK_MB', 2048),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login protection
    |--------------------------------------------------------------------------
    |
    | Only failed logins count towards these limits, so a whole school behind
    | one router can sign in at the same moment. They stop someone trying one
    | common password on every account.
    |
    */

    'login' => [
        'failures_per_minute_per_address' => (int) env('FALCON_LOGIN_FAILURES_PER_MINUTE', 60),
        'failures_per_hour_per_address' => (int) env('FALCON_LOGIN_FAILURES_PER_HOUR', 300),
        'failures_per_hour_per_account' => (int) env('FALCON_LOGIN_FAILURES_PER_ACCOUNT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Nginx X-Accel-Redirect
    |--------------------------------------------------------------------------
    |
    | When set (e.g. "/_protected"), Falcon checks access and then lets Nginx
    | send the file itself, which keeps PHP workers free during big video
    | downloads. Leave empty when Nginx is not configured for it.
    |
    */

    'x_accel_redirect' => env('FALCON_X_ACCEL_REDIRECT'),

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    */

    'backup' => [
        'path' => env('FALCON_BACKUP_PATH'),
        'connection' => env('FALCON_BACKUP_CONNECTION', env('DB_CONNECTION', 'pgsql')),
        'keep_days' => (int) env('FALCON_BACKUP_KEEP_DAYS', 14),
        'pg_dump' => env('FALCON_PG_DUMP', 'pg_dump'),
        'rsync' => env('FALCON_RSYNC', 'rsync'),
    ],

];
