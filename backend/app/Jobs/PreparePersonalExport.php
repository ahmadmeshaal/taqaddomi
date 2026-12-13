<?php

namespace App\Jobs;

use App\Models\Account\DataExport;
use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Notifications\UserAccountNotice;
use App\Services\Account\AccountAccess;
use App\Services\Account\PersonalExportScope;
use App\Services\Account\UserProfiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class PreparePersonalExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $export = DB::transaction(function () {
            $candidate = DataExport::find($this->exportId);
            if (! $candidate) {
                return null;
            }
            $user = User::lockForUpdate()->find($candidate->user_id);
            $locked = DataExport::lockForUpdate()->find($this->exportId);
            if (! $locked || $locked->status !== 'pending') {
                return null;
            }
            if (! $user || $locked->auth_version === null || ! app(AccountAccess::class)->permits($user, $locked->auth_version)) {
                $locked->forceFill(['status' => 'expired'])->save();

                return null;
            }
            $locked->forceFill(['status' => 'processing'])->save();

            return $locked;
        });
        if (! $export) {
            return;
        }
        $user = User::find($export->user_id);
        if (! $user || ! app(AccountAccess::class)->permits($user, $export->auth_version)) {
            $export->forceFill(['status' => 'expired'])->save();

            return;
        }
        $path = 'exports/'.$user->id.'/'.$export->id.'.zip';
        Storage::disk('local')->makeDirectory('exports/'.$user->id);
        $zip = new ZipArchive;
        try {
            abort_unless($zip->open(Storage::disk('local')->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 503);
            $selection = json_decode($export->selection, true) ?: ['account', 'settings'];
            $data = $this->records($user, $selection);
            $zip->addFromString('personal-data.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            foreach ($data as $section => $rows) {
                $csv = fopen('php://temp', 'r+');
                $table = array_is_list($rows) ? $rows : [$rows];
                $columns = $table ? array_keys((array) $table[0]) : [];
                if ($columns) {
                    fputcsv($csv, $columns, escape: '');
                }
                foreach ($table as $row) {
                    $values = [];
                    foreach ($columns as $column) {
                        $value = ((array) $row)[$column] ?? '';
                        $value = is_array($value) || is_object($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : (string) $value;
                        // Spreadsheet formula injection must not execute user-supplied text.
                        $values[] = preg_match('/^\s*[=+@-]/u', $value) ? "'".$value : $value;
                    }
                    fputcsv($csv, $values, escape: '');
                }
                rewind($csv);
                $zip->addFromString($section.'.csv', stream_get_contents($csv));
                fclose($csv);
            }
            $entryManifest = app(PersonalExportScope::class)->entryManifest(collect($data['entries'] ?? []));
            $ruleManifest = app(PersonalExportScope::class)->entryManifest(collect($data['habit_rules'] ?? []));
            $mediaIds = [];
            $messageIds = collect($data['authored_messages'] ?? [])->pluck('id')->all();
            if (in_array('media', $selection)) {
                foreach (app(PersonalExportScope::class)->media($user) as $asset) {
                    if (str_starts_with($asset->storage_path, 'exports/') || str_contains($asset->storage_path, '..') || str_starts_with($asset->storage_path, '/')) {
                        continue;
                    }
                    if (Storage::disk('local')->exists($asset->storage_path)) {
                        $zip->addFile(Storage::disk('local')->path($asset->storage_path), 'media/'.$asset->id.'.'.(match ($asset->mime_type) {
                            'image/webp' => 'webp', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'video/mp4' => 'mp4', 'video/webm' => 'webm', default => 'bin'
                        }));
                        $mediaIds[] = $asset->id;
                    }
                }
            }
            $zip->close();
            DB::transaction(function () use ($export, $user, $path, $selection, $messageIds, $mediaIds, $entryManifest, $ruleManifest) {
                $locked = User::lockForUpdate()->find($user->id);
                $current = DataExport::lockForUpdate()->findOrFail($export->id);
                abort_unless($locked && app(AccountAccess::class)->permits($locked, $current->auth_version) && $current->status === 'processing', 409);
                abort_unless(app(PersonalExportScope::class)->permitsManifest($locked, $messageIds, $mediaIds, $entryManifest, $ruleManifest), 409);
                $asset = new MediaAsset;
                $asset->forceFill(['uploaded_by' => $user->id, 'storage_disk' => 'local', 'storage_path' => $path, 'mime_type' => 'application/zip',
                    'size_bytes' => Storage::disk('local')->size($path), 'processing_status' => 'ready'])->save();
                $current->forceFill(['status' => 'completed', 'file_media_id' => $asset->id, 'completed_at' => now(), 'expires_at' => now()->addDays(7),
                    'selection' => json_encode(['categories' => $selection, 'message_ids' => $messageIds, 'media_ids' => $mediaIds, 'entries' => $entryManifest, 'habit_rules' => $ruleManifest])])->save();
                $locked->notify(new UserAccountNotice('personal_export_ready'));
            });
        } catch (\Throwable $error) {
            try {
                $zip->close();
            } catch (\Throwable) {
            }
            Storage::disk('local')->delete($path);
            DataExport::whereKey($export->id)->whereIn('status', ['pending', 'processing'])->update(['status' => 'failed']);
            // Do not leak private source paths or data in queue exception payloads.
        }
    }

    public function failed(?\Throwable $error): void
    {
        $export = DataExport::find($this->exportId);
        if ($export && in_array($export->status, ['pending', 'processing'])) {
            $export->forceFill(['status' => 'failed'])->save();
            Storage::disk('local')->delete('exports/'.$export->user_id.'/'.$export->id.'.zip');
        }
    }

    private function records(User $user, array $selection): array
    {
        $data = [];
        $trackers = DB::table('trackers')->where('user_id', $user->id)->pluck('id');
        if (in_array('account', $selection)) {
            $data['account'] = app(UserProfiles::class)->profile($user, true) + ['email' => $user->email, 'date_of_birth' => $user->date_of_birth?->toDateString()];
        }
        if (in_array('settings', $selection)) {
            $data['settings'] = app(UserProfiles::class)->settings($user)->only(['locale', 'theme', 'timezone', 'messaging_privacy', 'notification_preferences', 'onboarding_state']);
        }
        if (in_array('tracking', $selection)) {
            $data['trackers'] = DB::table('trackers')->whereIn('id', $trackers)->get(['id', 'title', 'description', 'type', 'visibility', 'start_date', 'target_date', 'status', 'archived_at', 'color', 'icon', 'created_at', 'updated_at'])->toArray();
            $data['entries'] = app(PersonalExportScope::class)->trackingEntries($user)->all();
            $data['habit_rules'] = app(PersonalExportScope::class)->habitRules($user)->all();
            $data['tracker_history'] = DB::table('tracker_status_events')->whereIn('tracker_id', $trackers)->get(['id', 'tracker_id', 'old_status', 'new_status', 'occurred_at', 'effective_date'])->toArray();
        }
        if (in_array('community', $selection)) {
            $data['posts'] = DB::table('posts')->where('user_id', $user->id)->get(['id', 'entry_id', 'content', 'status', 'published_at', 'created_at'])->toArray();
            $data['comments'] = DB::table('comments')->where('user_id', $user->id)->whereNull('deleted_at')->get(['id', 'post_id', 'content', 'created_at'])->toArray();
            $data['reactions'] = DB::table('reactions')->where('user_id', $user->id)->get(['post_id', 'type', 'created_at'])->toArray();
            $data['saved_posts'] = DB::table('saved_posts')->where('user_id', $user->id)->get(['post_id', 'created_at'])->toArray();
        }
        if (in_array('messages', $selection)) {
            $data['authored_messages'] = app(PersonalExportScope::class)->authoredMessages($user)->toArray();
        }
        if (in_array('ai', $selection)) {
            $data['insights'] = DB::table('ai_insights')->where('user_id', $user->id)->get(['id', 'type', 'result', 'generated_at'])->toArray();
        }
        if (in_array('transactions', $selection)) {
            $data['purchases'] = DB::table('purchases')->where('buyer_id', $user->id)->get(['id', 'product_version_id', 'price_at_purchase', 'currency', 'status', 'is_demo', 'purchased_at', 'revoked_at', 'created_at'])->toArray();
        }

        return $data;
    }
}
