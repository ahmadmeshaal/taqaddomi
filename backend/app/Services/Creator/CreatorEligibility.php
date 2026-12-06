<?php

namespace App\Services\Creator;

use App\Models\Account\User;
use App\Models\Creator\CreatorProfile;
use App\Models\Moderation\ModerationAction;
use App\Services\Account\AccountAccess;
use Illuminate\Support\Facades\DB;

/** Publication and future commercial mutations must recheck this resolver under the owner lock. */
class CreatorEligibility
{
    public function accountEligible(mixed $account): bool
    {
        return $account instanceof User && $account->isAdult() && $account->email_verified_at !== null
            && $account->email_verified_at->lte(now()) && app(AccountAccess::class)->permits($account);
    }

    public function permits(CreatorProfile $creator): bool
    {
        return $creator->status === 'active' && $creator->approved_at !== null && $creator->approved_at->lte(now())
            && $this->accountEligible($creator->user);
    }

    public function eligibleUsers()
    {
        $cutoff = today()->subYearsNoOverflow(18);
        if (today()->month === 2 && today()->day === 28 && ! today()->isLeapYear() && $cutoff->isLeapYear()) {
            $cutoff->addDay();
        }
        $query = User::query()->whereNotNull('email_verified_at')->where('email_verified_at', '<=', now())
            ->where('date_of_birth', '>=', '0001-01-01')->where('date_of_birth', '<', $cutoff->addDay()->toDateString())
            ->whereNull('deactivated_at')->whereNull('deletion_requested_at')
            ->whereNotIn('id', app(AccountAccess::class)->effectiveActions()->select('target_id'))
            ->where(function ($status) {
                $status->where('account_status', 'active');
                foreach (['suspended' => AccountAccess::SUSPENSION, 'banned' => AccountAccess::BAN] as $stored => $type) {
                    $status->orWhere(fn ($legacy) => $legacy->where('account_status', $stored)
                        ->whereIn('id', ModerationAction::where('target_type', 'user')->where('action_type', $type)->select('target_id')));
                }
            });
        // Match isAdult's conservative date validation, including malformed legacy SQLite dates.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $query->whereRaw("date(date_of_birth, '+0 days') = substr(date_of_birth, 1, 10)")
                ->whereRaw('length(date_of_birth) IN (10, 19)')->whereRaw("substr(date_of_birth, 11, 1) IN ('', ' ')");
        } else {
            $query->whereRaw('DAY(date_of_birth) BETWEEN 1 AND DAY(LAST_DAY(date_of_birth))');
        }

        return $query;
    }

    public function eligibleProfiles()
    {
        return CreatorProfile::where('status', 'active')->where('approved_at', '<=', now())
            ->whereIn('user_id', $this->eligibleUsers()->select('id'));
    }
}
