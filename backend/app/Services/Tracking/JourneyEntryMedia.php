<?php

namespace App\Services\Tracking;

use App\Models\Media\EntryMedia;
use App\Models\Media\MediaAsset;
use App\Models\Tracking\Entry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class JourneyEntryMedia
{
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm'];

    // Validate before locking the database. Prepared images are decoded and stripped of metadata.
    public function prepare(UploadedFile $file, int $index): array
    {
        $type = $file->getMimeType();
        $size = $file->getSize();
        $field = "files.$index";
        if (! in_array($type, self::TYPES, true) || ! $size || $size > (str_starts_with($type, 'image/') ? 10 : 50) * 1024 ** 2) {
            throw ValidationException::withMessages([$field => 'Upload a JPEG, PNG, WebP (up to 10 MiB), MP4 or WebM (up to 50 MiB).']);
        }
        if (str_starts_with($type, 'video/')) {
            $this->validateVideo($file, $type, $field);

            return ['type' => $type, 'extension' => $type === 'video/mp4' ? 'mp4' : 'webm',
                'file' => $file, 'size' => $size, 'checksum' => hash_file('sha256', $file->getRealPath())];
        }

        abort_unless(function_exists('imagecreatefromstring') && function_exists('imagewebp'), 503, 'Image processing is unavailable.');
        $dimensions = @getimagesize($file->getRealPath());
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if (! $dimensions || max($dimensions[0], $dimensions[1]) > 4096 || ($limit > 0
            && memory_get_usage(true) + $dimensions[0] * $dimensions[1] * 8 + $size * 2 + 16 * 1024 ** 2 > $limit)) {
            throw ValidationException::withMessages([$field => 'The image exceeds safe dimensions (maximum 4096 × 4096).']);
        }
        $image = @imagecreatefromstring($file->get());
        if (! $image) {
            throw ValidationException::withMessages([$field => 'The image could not be decoded.']);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        $encoded = imagewebp($image, null, 88);
        $bytes = ob_get_clean();
        if (! $encoded || ! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages([$field => 'The image could not be encoded.']);
        }

        return ['type' => 'image/webp', 'extension' => 'webp', 'bytes' => $bytes,
            'size' => strlen($bytes), 'checksum' => hash('sha256', $bytes)];
    }

    private function validateVideo(UploadedFile $file, string $type, string $field): void
    {
        $configured = config('journey-media.ffprobe');
        $binary = is_file($configured) ? $configured : (new ExecutableFinder)->find($configured);
        abort_unless($binary, 503, 'Video validation is unavailable.');
        $process = new Process([
            $binary, '-v', 'error', '-protocol_whitelist', 'file',
            '-f', $type === 'video/mp4' ? 'mov' : 'matroska',
            ...($type === 'video/mp4' ? ['-enable_drefs', '0'] : []),
            '-select_streams', 'v:0', '-read_intervals', '%+#32', '-count_packets',
            '-show_entries', 'stream=codec_name,width,height,nb_read_packets:stream_disposition=attached_pic',
            '-of', 'json', '-i', $file->getRealPath(),
        ]);
        try {
            $process->setTimeout(8)->run();
        } catch (RuntimeException) {
            abort(503, 'Video validation is unavailable.');
        }
        $video = json_decode($process->getOutput(), true)['streams'][0] ?? [];
        $codecs = $type === 'video/mp4' ? ['h264', 'av1'] : ['vp8', 'vp9', 'av1'];
        if (! $process->isSuccessful() || ! in_array($video['codec_name'] ?? null, $codecs, true)
            || (int) ($video['nb_read_packets'] ?? 0) < 1
            || ! empty($video['disposition']['attached_pic'])
            || min($video['width'] ?? 0, $video['height'] ?? 0) < 1
            || max($video['width'], $video['height']) > 4096) {
            throw ValidationException::withMessages([$field => 'Upload a supported video with a playable video stream up to 4096 × 4096.']);
        }
    }

    public function attach(Entry $entry, int $owner, array $upload, array &$written, int $position): void
    {
        $asset = $this->store('journey-entries', $owner, $upload, $written);
        $entry->attachments()->save((new EntryMedia)->forceFill(['media_asset_id' => $asset->id, 'sort_order' => $position]));
    }

    public function storePostAsset(int $owner, array $upload, array &$written): MediaAsset
    {
        return $this->store('posts', $owner, $upload, $written);
    }

    private function store(string $directory, int $owner, array $upload, array &$written): MediaAsset
    {
        $path = $directory.'/'.$owner.'/'.Str::uuid().'.'.$upload['extension'];
        $written[] = $path;
        $disk = Storage::disk('local');
        if (isset($upload['file'])) {
            abort_unless($disk->putFileAs(dirname($path), $upload['file'], basename($path), 'private'), 503);
        } else {
            abort_unless($disk->put($path, $upload['bytes'], 'private'), 503);
        }

        return MediaAsset::forceCreate([
            'uploaded_by' => $owner, 'storage_disk' => 'local', 'storage_path' => $path,
            'mime_type' => $upload['type'], 'size_bytes' => $upload['size'],
            'processing_status' => 'ready', 'checksum' => $upload['checksum'],
        ]);
    }

    public function deliverable(MediaAsset $asset, int $owner): bool
    {
        return $this->deliverableIn($asset, $owner, 'journey-entries');
    }

    public function postDeliverable(MediaAsset $asset, int $owner): bool
    {
        return $this->deliverableIn($asset, $owner, 'posts');
    }

    private function deliverableIn(MediaAsset $asset, int $owner, string $directory): bool
    {
        return $asset->uploaded_by === $owner && $asset->processing_status === 'ready'
            && $asset->storage_disk === 'local' && in_array($asset->mime_type, self::TYPES, true)
            && str_starts_with($asset->storage_path, $directory.'/'.$owner.'/')
            && ! str_contains($asset->storage_path, '..') && ! str_contains($asset->storage_path, '\\');
    }

    public function removeOrphan(int $id, int $owner): void
    {
        $this->removeOrphanIn($id, $owner, 'journey-entries');
    }

    public function removeOrphanPostAsset(int $id, int $owner): void
    {
        $this->removeOrphanIn($id, $owner, 'posts');
    }

    private function removeOrphanIn(int $id, int $owner, string $directory): void
    {
        $path = DB::transaction(function () use ($id, $owner, $directory) {
            $asset = MediaAsset::lockForUpdate()->find($id);
            if (! $asset || ! $this->deliverableIn($asset, $owner, $directory)) {
                return null;
            }

            $references = [
                'entry_media' => ['media_asset_id'], 'post_media' => ['media_asset_id'],
                'messages' => ['media_asset_id'], 'trackers' => ['cover_media_id'],
                'users' => ['avatar_media_id', 'cover_media_id'], 'data_exports' => ['file_media_id'],
                'books' => ['cover_media_id', 'pdf_media_id'], 'products' => ['cover_media_id'],
                'product_versions' => ['file_media_id', 'cover_media_id'],
            ];
            foreach ($references as $table => $columns) {
                foreach ($columns as $column) {
                    if (DB::table($table)->where($column, $id)->exists()) {
                        return null;
                    }
                }
            }

            $asset->delete();

            return $asset->storage_path;
        });

        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
