<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserProfiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileImageController extends Controller
{
    public function upload(Request $request, string $kind, UserProfiles $profiles)
    {
        abort_unless(in_array($kind, ['avatar', 'cover']), 404);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.($kind === 'avatar' ? 5120 : 10240), 'dimensions:max_width=4096,max_height=4096']]);
        abort_unless(function_exists('imagecreatefromstring') && function_exists('imagewebp'), 503);
        $dimensions = getimagesize($request->file('image')->getRealPath());
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        abort_if($memoryLimit > 0 && memory_get_usage(true) + $dimensions[0] * $dimensions[1] * 8
            + $request->file('image')->getSize() * 2 + 16 * 1024 * 1024 > $memoryLimit, 422, 'Image dimensions exceed safe processing limits.');
        $image = @imagecreatefromstring($request->file('image')->get());
        abort_unless($image, 422);
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        // Re-encoding strips EXIF/GPS and discards any appended payload. No SVG is accepted.
        ob_start();
        imagewebp($image, null, 88);
        $bytes = ob_get_clean();
        imagedestroy($image);
        abort_unless(is_string($bytes) && strlen($bytes) > 0, 422);
        $user = $request->user('web');
        $path = 'profiles/'.$user->id.'/'.Str::uuid().'.webp';
        abort_unless(Storage::disk('local')->put($path, $bytes), 503);
        try {
            DB::transaction(function () use ($user, $kind, $path, $bytes) {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                abort_unless(app(AccountAccess::class)->permits($locked, $user->auth_version), 403);
                $asset = new MediaAsset;
                $asset->forceFill(['uploaded_by' => $user->id, 'storage_disk' => 'local', 'storage_path' => $path,
                    'mime_type' => 'image/webp', 'size_bytes' => strlen($bytes), 'processing_status' => 'ready', 'checksum' => hash('sha256', $bytes)])->save();
                $old = $locked->{$kind.'_media_id'};
                $locked->forceFill([$kind.'_media_id' => $asset->id])->save();
                DB::afterCommit(fn () => $this->removeOld($user->id, $old));
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return response()->json(['data' => $profiles->profile($user->refresh(), true)]);
    }

    public function remove(Request $request, string $kind, UserProfiles $profiles)
    {
        abort_unless(in_array($kind, ['avatar', 'cover']), 404);
        DB::transaction(function () use ($request, $kind) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(AccountAccess::class)->permits($user, $request->user('web')->auth_version), 403);
            $old = $user->{$kind.'_media_id'};
            $user->forceFill([$kind.'_media_id' => null])->save();
            DB::afterCommit(fn () => $this->removeOld($user->id, $old));
        });

        return response()->json(['data' => $profiles->profile($request->user('web')->refresh(), true)]);
    }

    private function removeOld(int $owner, ?int $id): void
    {
        if (! $id) {
            return;
        }
        $asset = MediaAsset::find($id);
        // Never remove legacy/shared media. Only this feature's private, unreferenced files.
        if (! $asset || $asset->uploaded_by !== $owner || $asset->storage_disk !== 'local'
            || ! str_starts_with($asset->storage_path, 'profiles/'.$owner.'/')
            || User::where('avatar_media_id', $id)->orWhere('cover_media_id', $id)->exists()) {
            return;
        }
        Storage::disk('local')->delete($asset->storage_path);
        $asset->delete();
    }

    public function show(Request $request, string $username, string $kind, UserProfiles $profiles)
    {
        abort_unless(in_array($kind, ['avatar', 'cover']), 404);
        $user = User::where('username', $username)->firstOrFail();
        abort_unless($request->user('web')?->id === $user->id || $profiles->publiclyVisible($user, $request->user('web')), 404);
        $asset = MediaAsset::whereKey($user->{$kind.'_media_id'})->where('uploaded_by', $user->id)->where('processing_status', 'ready')->firstOrFail();
        abort_unless($asset->storage_disk === 'local' && str_starts_with($asset->storage_path, 'profiles/'.$user->id.'/')
            && $asset->mime_type === 'image/webp' && Storage::disk('local')->exists($asset->storage_path), 404);

        return response(Storage::disk('local')->get($asset->storage_path))->header('Content-Type', 'image/webp')
            ->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control', 'no-store, private');
    }
}
