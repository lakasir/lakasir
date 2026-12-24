<?php

namespace App\Livewire\App\Settings;

use App\Models\Tenants\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The same tmp-disk + UploadedFile hand-off GeneralSetting uses, so
 * AboutService and the profile photo flow receive an UploadedFile id.
 */
trait StoresUploadedFile
{
    protected function storeAsUploadedFile(TemporaryUploadedFile $image): int
    {
        $tmpDisk = config('filesystems.tmp_disk');
        $filename = $image->getFilename();

        $image->storePubliclyAs('', $filename, $tmpDisk);

        return UploadedFile::create([
            'name' => $filename,
            'original_name' => $image->getClientOriginalName(),
            'url' => Storage::disk($tmpDisk)->url($filename),
            'mime_type' => $image->getMimeType(),
            'extension' => $image->extension(),
            'size' => $image->getSize(),
            'relative_path' => $filename,
            'path' => '',
            'disk' => $tmpDisk,
        ])->id;
    }
}
