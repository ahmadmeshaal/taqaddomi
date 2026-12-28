<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Admin\SystemSetting;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Policies\PostInteractionPolicy;

class SubmitPostReport
{
    public function __construct(private PostInteractionLocks $locks, private PostInteractionPolicy $policy) {}

    public function enabled(): bool
    {
        $setting = SystemSetting::where('key', 'moderation.reports_enabled')->first();

        return $setting === null || $setting->value === true;
    }

    public function submit(User $viewer, int $post, ?int $comment, array $data): void
    {
        $this->locks->run($viewer, $post, $comment, function (User $actor, Post $record, ?Comment $target) use ($data) {
            abort_unless($this->enabled() && $this->policy->canSaveOrReport($actor), 403);
            $scope = ['reporter_id' => $actor->id, 'reportable_type' => $target ? 'comment' : 'post',
                'reportable_id' => ($target ?? $record)->id];
            if (! Report::where($scope)->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->exists()) {
                Report::forceCreate($scope + ['reason' => $data['reason'], 'description' => $data['description'] ?? null,
                    'status' => 'pending', 'priority' => 'normal']);
            }
        });
    }
}
