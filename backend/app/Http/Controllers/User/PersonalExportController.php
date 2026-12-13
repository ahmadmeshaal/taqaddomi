<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\PreparePersonalExport;
use App\Models\Account\DataExport;
use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use App\Services\Account\PersonalExportFiles;
use App\Services\Account\PersonalExportScope;
use App\Services\Account\UserAccountProof;
use App\Services\Account\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PersonalExportController extends Controller
{
    public function index(Request $request)
    {
        $records = DataExport::where('user_id', $request->user('web')->id)->latest('id')->limit(20)->get(['id', 'status', 'expires_at', 'completed_at', 'created_at']);
        foreach ($records as $record) {
            if ($record->status === 'completed' && $record->expires_at?->lte(now())) {
                $record->status = 'expired';
            }
        }

        return response()->json(['data' => $records]);
    }

    public function store(Request $request, UserAccountProof $proof)
    {
        $data = $request->validate(['selection' => ['required', 'array', 'min:1', 'max:9'], 'selection.*' => ['distinct', 'in:account,settings,tracking,community,messages,ai,transactions,media'], 'current_password' => ['nullable', 'string', 'max:128']]);
        $export = DB::transaction(function () use ($request, $proof, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(UserSessions::class)->check($request), 401);
            $proof->verify($request, $user);
            abort_if(DataExport::where('user_id', $user->id)->whereIn('status', ['pending', 'processing', 'completed'])->where('created_at', '>', now()->subDays(7))->exists(), 429);
            $export = new DataExport;
            $export->forceFill(['user_id' => $user->id, 'status' => 'pending', 'selection' => json_encode($data['selection']), 'auth_version' => $user->auth_version])->save();
            DB::table('security_events')->insert(['user_id' => $user->id, 'event_type' => 'personal_export_requested', 'occurred_at' => now()]);
            PreparePersonalExport::dispatch($export->id)->onConnection('database');

            return $export;
        });

        return response()->json(['data' => ['id' => $export->id, 'status' => 'pending']], 202);
    }

    public function download(Request $request, int $id, UserAccountProof $proof)
    {
        [$asset, $export] = DB::transaction(function () use ($request, $id, $proof) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(UserSessions::class)->check($request), 401);
            $proof->verify($request, $user);
            abort_unless(app(AccountAccess::class)->permits($user, $request->user('web')->auth_version), 403);
            $export = DataExport::where('user_id', $user->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($export->status === 'completed' && $export->expires_at?->isFuture(), 410);
            $asset = $export->fileMedia;
            abort_unless($asset && $asset->uploaded_by === $user->id && $asset->storage_disk === 'local'
                && str_starts_with($asset->storage_path, 'exports/'.$user->id.'/') && ! str_contains($asset->storage_path, '..')
                && Storage::disk('local')->exists($asset->storage_path), 404);

            $manifest = json_decode($export->selection, true);
            abort_unless(is_array($manifest) && isset($manifest['categories']), 403);
            if ((in_array('tracking', $manifest['categories'], true) && ! isset($manifest['entries'], $manifest['habit_rules']))
                || ! app(PersonalExportScope::class)->permitsManifest($user, $manifest['message_ids'] ?? [], $manifest['media_ids'] ?? [], $manifest['entries'] ?? null, $manifest['habit_rules'] ?? null)) {
                $export->forceFill(['status' => 'expired', 'expires_at' => now()])->save();

                return [null, $export];
            }
            DB::table('security_events')->insert(['user_id' => $user->id, 'event_type' => 'personal_export_downloaded', 'occurred_at' => now()]);

            return [$asset, $export];
        });
        if ($asset === null) {
            app(PersonalExportFiles::class)->remove($export);
            abort(410);
        }

        return Storage::disk('local')->download($asset->storage_path, 'taqaddomi-personal-data.zip', ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
