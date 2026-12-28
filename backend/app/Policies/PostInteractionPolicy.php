<?php

namespace App\Policies;

use App\Models\Account\User;

class PostInteractionPolicy
{
    public function __construct(private SocialRelationshipPolicy $relationships) {}

    public function canSaveOrReport(?User $viewer): bool
    {
        return $viewer !== null && $this->relationships->eligible($viewer);
    }

    public function canParticipate(?User $viewer): bool
    {
        return $this->canSaveOrReport($viewer) && $viewer->isAdult();
    }
}
