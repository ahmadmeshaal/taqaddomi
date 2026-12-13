<?php

namespace App\Console\Commands;

use App\Models\Account\User;
use App\Services\Account\UserRecovery;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RemindUnverifiedUsers extends Command
{
    protected $signature = 'users:remind-verification';

    protected $description = 'Submit due verification reminders without logging authentication links';

    public function handle(UserRecovery $recovery): int
    {
        $sent = 0;
        $failed = 0;
        foreach ([1 => 'verification_reminded_24_at', 7 => 'verification_reminded_7_at'] as $days => $column) {
            foreach (User::whereNull('email_verified_at')->where('account_status', 'active')->whereNotNull('verification_sent_at')
                ->whereNull($column)->where('created_at', '<=', now()->subDays($days))->lazyById(100) as $user) {
                try {
                    if ($recovery->sendVerification($user->id, $column)) {
                        $sent++;
                    }
                } catch (HttpException $error) {
                    if ($error->getStatusCode() !== 429) {
                        $failed++;
                    }
                }
            }
        }
        $this->info("Mail submissions: {$sent}; deferred failures: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
