<?php

namespace App\Services\Marketplace;

use App\Models\Account\User;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\Book;
use App\Models\Creator\CreatorProfile;

class MarketplaceLocks
{
    /** Actor is already locked. Users ascend, then creator, book, product, version, purchase. */
    public function acquire(string $kind, int $id): array
    {
        $purchase = $kind === 'purchase' ? Purchase::findOrFail($id) : null;
        $version = $purchase || $kind === 'product_version' ? ProductVersion::findOrFail($purchase?->product_version_id ?? $id) : null;
        $product = $version || $kind === 'product' ? Product::findOrFail($version?->product_id ?? $id) : null;
        $book = $kind === 'book' ? Book::findOrFail($id) : ($product?->book_id ? Book::findOrFail($product->book_id) : null);
        $creator = CreatorProfile::findOrFail($product?->creator_profile_id ?? $book?->creator_profile_id);
        $ids = array_values(array_unique(array_filter([$creator->user_id, $purchase?->buyer_id])));
        $users = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $lockedCreator = CreatorProfile::query()->lockForUpdate()->findOrFail($creator->id);
        abort_unless($lockedCreator->user_id === $creator->user_id, 409);
        if ($book) {
            $locked = Book::query()->lockForUpdate()->findOrFail($book->id);
            abort_unless($locked->creator_profile_id === $creator->id && $locked->source_tracker_id === $book->source_tracker_id, 409);
            $book = $locked;
        }
        if ($product) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            abort_unless($locked->creator_profile_id === $creator->id && $locked->book_id === $product->book_id, 409);
            $product = $locked;
        }
        if ($version) {
            $locked = ProductVersion::query()->lockForUpdate()->findOrFail($version->id);
            abort_unless($locked->product_id === $product->id, 409);
            $version = $locked;
        }
        if ($purchase) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            abort_unless($locked->product_version_id === $version->id && $locked->buyer_id === $purchase->buyer_id, 409);
            $purchase = $locked;
        }
        $creator = $lockedCreator->setRelation('user', $users->get($lockedCreator->user_id));

        return compact('creator', 'book', 'product', 'version', 'purchase', 'users');
    }
}
