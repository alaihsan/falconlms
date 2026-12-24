<?php

namespace App\Support;

use App\Models\Attachment;
use App\Models\H5pPackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Stops one account, or everyone together, from filling the server's disk.
 */
final class StorageQuota
{
    /**
     * @param  array<array-key, mixed>  $files  the uploaded files of this request
     */
    public static function ensureRoomFor(User $user, array $files, string $attribute = 'files'): void
    {
        $incoming = 0;

        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $incoming += (int) $file->getSize();
            }
        }

        if ($incoming === 0) {
            return;
        }

        $free = @disk_free_space(storage_path());

        if ($free !== false && $free - $incoming < (int) config('falcon.uploads.min_free_megabytes') * 1024 * 1024) {
            throw ValidationException::withMessages([
                $attribute => __('The server is almost out of storage space. Tell the administrator.'),
            ]);
        }

        $quota = (int) config('falcon.uploads.quota_megabytes.'.$user->role->value);

        if ($quota > 0 && self::usedBy($user) + $incoming > $quota * 1024 * 1024) {
            throw ValidationException::withMessages([
                $attribute => __('Your storage limit of :limit MB is full. Delete files you no longer need.', ['limit' => $quota]),
            ]);
        }
    }

    /**
     * Bytes held by the files this account uploaded and that are still on disk.
     */
    public static function usedBy(User $user): int
    {
        return (int) Attachment::query()->where('created_by', $user->id)->sum('size')
            + (int) H5pPackage::query()->whereRelation('item', 'created_by', $user->id)->sum('size');
    }
}
