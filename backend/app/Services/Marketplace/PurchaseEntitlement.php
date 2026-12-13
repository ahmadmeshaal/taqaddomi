<?php

namespace App\Services\Marketplace;

use App\Models\Account\User;
use App\Models\Commerce\Purchase;
use App\Services\Account\AccountAccess;

class PurchaseEntitlement
{
    /** No creator-status dependency: historical purchases are separate from new sales. */
    public function permits(User $buyer, Purchase $purchase): bool
    {
        return (int) $purchase->buyer_id === $buyer->id && $purchase->is_demo && $purchase->status === 'completed'
            && $purchase->revoked_at === null && app(AccountAccess::class)->permits($buyer);
    }
}
