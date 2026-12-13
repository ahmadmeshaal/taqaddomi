<?php

namespace Database\Factories\Media;

use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** @extends Factory<MediaAsset> */
class MediaAssetFactory extends Factory
{
    protected $model = MediaAsset::class;

    public function practiceDocument(): static
    {
        return $this->state(fn () => [
            'mime_type' => 'text/plain',
            'storage_path' => 'demo-fixtures/factory/'.fake()->uuid().'.txt',
            'original_filename' => 'practice.txt',
        ])->afterCreating(function (MediaAsset $asset) {
            $bytes = "Fictional practice workbook.\n";
            $disk = Storage::disk('local');
            if ($disk->exists($asset->storage_path) || ! $disk->put($asset->storage_path, $bytes, 'private')) {
                throw new RuntimeException('Cannot create a new private factory document.');
            }
            $asset->forceFill(['size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes),
                'processing_status' => 'ready'])->save();
        });
    }

    public function definition(): array
    {
        return [
            'uploaded_by' => User::factory(),
            'storage_disk' => 'local',
            'storage_path' => 'demo-fixtures/pending/'.fake()->uuid(),
            'mime_type' => 'image/png',
            'size_bytes' => 0,
            'processing_status' => 'pending',
        ];
    }
}
