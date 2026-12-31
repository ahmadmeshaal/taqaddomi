<?php

use App\Models\Account\DataExport;
use App\Services\Account\PersonalExportFiles;
use App\Services\Admin\UserModerationService;
use App\Services\Tracking\TrackerReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('moderation:expire-suspensions', function (UserModerationService $moderation) {
    $this->info('Expired '.$moderation->expireSuspensions().' temporary suspensions.');
})->purpose('Expire temporary user suspensions and reconcile account access');

Schedule::command('moderation:expire-suspensions')->everyMinute()->withoutOverlapping();

Artisan::command('admin:prune-invitations', function () {
    $ids = DB::table('admin_invitations')->where('expires_at', '<', now()->subDays(90))
        ->orderBy('id')->limit(500)->pluck('id');
    $count = $ids->isEmpty() ? 0 : DB::table('admin_invitations')->whereIn('id', $ids)->delete();
    $this->info('Pruned '.$count.' expired administrator invitations.');
})->purpose('Prune at most 500 administrator invitation credentials older than 90 days');

Schedule::command('admin:prune-invitations')->daily()->withoutOverlapping();

Schedule::command('users:remind-verification')->everyMinute()->withoutOverlapping();

Artisan::command('users:dispatch-tracker-reminders', function (TrackerReminders $reminders) {
    $this->info('Created '.$reminders->dispatchDue().' tracker reminder notifications.');
})->purpose('Deliver due personal tracker reminders in-app');
Schedule::command('users:dispatch-tracker-reminders')->everyMinute()->withoutOverlapping();

Artisan::command('users:prune-personal-exports', function () {
    $exports = DataExport::whereNotNull('expires_at')->where('expires_at', '<=', now())
        ->where(fn ($query) => $query->whereNotNull('file_media_id')->orWhere('status', '!=', 'expired'))->limit(100)->get();
    foreach ($exports as $export) {
        $export->forceFill(['status' => 'expired'])->save();
        app(PersonalExportFiles::class)->remove($export);
    }
    $this->info('Pruned '.$exports->count().' expired personal exports.');
})->purpose('Remove expired private personal export archives; never delete user accounts');
Schedule::command('users:prune-personal-exports')->hourly()->withoutOverlapping();
