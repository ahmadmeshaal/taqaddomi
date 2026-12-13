<?php

use App\Services\Admin\UserModerationService;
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
