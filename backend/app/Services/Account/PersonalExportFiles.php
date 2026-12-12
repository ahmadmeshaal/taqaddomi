<?php

namespace App\Services\Account;

use App\Models\Account\DataExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PersonalExportFiles
{
    public function remove(DataExport $export): void
    {
        $asset = $export->fileMedia;
        if ($asset && $asset->uploaded_by === $export->user_id && $asset->storage_disk === 'local'
            && str_starts_with($asset->storage_path, 'exports/'.$export->user_id.'/') && ! str_contains($asset->storage_path, '..')) {
            if (! Storage::disk('local')->delete($asset->storage_path)) {
                return;
            }
            $export->forceFill(['file_media_id' => null])->save();
            $asset->delete();
        }
    }

    public function expireForUser(int $id): void
    {
        $exports = DataExport::where('user_id', $id)->lockForUpdate()->get();
        foreach ($exports as $export) {
            $export->forceFill(['status' => 'expired', 'expires_at' => now()])->save();
            DB::afterCommit(fn () => $this->remove($export));
        }
    }
}
