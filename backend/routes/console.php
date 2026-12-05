<?php

use App\Services\Admin\UserModerationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('moderation:expire-suspensions', function (UserModerationService $moderation) {
    $this->info('Expired '.$moderation->expireSuspensions().' temporary suspensions.');
})->purpose('Expire temporary user suspensions and reconcile account access');

Schedule::command('moderation:expire-suspensions')->everyMinute()->withoutOverlapping();
