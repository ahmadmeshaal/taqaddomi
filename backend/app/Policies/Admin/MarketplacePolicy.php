<?php

namespace App\Policies\Admin;

use App\Models\Admin\Admin;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\Book;
use App\Services\Admin\AdminAuthorizationService;

class MarketplacePolicy
{
    public function operate(Admin $actor, Book|Product|ProductVersion|Purchase $target, string $operation): bool
    {
        $permission = match (true) {
            $target instanceof Book => 'books.moderate', $target instanceof Product => 'marketplace.products.manage',
            $target instanceof ProductVersion => 'marketplace.products.review', $target instanceof Purchase => 'marketplace.purchases.revoke',
        };

        return $actor->isActive() && ! $actor->recovery_required && $actor->hasTwoFactorEnabled()
            && app(AdminAuthorizationService::class)->hasPermission($actor, $permission)
            && (! $target instanceof ProductVersion || $operation === 'review' || (int) $target->assigned_to_admin_id === $actor->id);
    }
}
