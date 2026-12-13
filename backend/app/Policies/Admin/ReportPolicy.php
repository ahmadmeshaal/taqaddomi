<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Moderation\Report;
use App\Services\Admin\ReportAccess;

class ReportPolicy
{
    public function view(Admin $actor, Report $report): bool
    {
        return app(ReportAccess::class)->scope(Report::query(), $actor)->whereKey($report->id)->exists();
    }

    public function reviewCase(Admin $actor, Report $report): bool
    {
        return app(ReportAccess::class)->eligible($actor, $report->reportable_type)
            && $report->status === 'under_review' && $report->resolved_at === null
            && (int) $report->assigned_to_admin_id === $actor->id
            && ($report->escalated_at === null || $actor->isSuperAdmin());
    }
}
