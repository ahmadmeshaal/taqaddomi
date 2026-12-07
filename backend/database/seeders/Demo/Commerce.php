<?php

namespace Database\Seeders\Demo;

use App\Models\Admin\Admin;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Commerce\Subscription;
use App\Models\Creator\Book;
use App\Models\Creator\BookChapter;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Services\Commerce\PlanConfiguration;

final class Commerce
{
    public function populate(Dataset $d): void
    {
        $reviewer = Admin::superAdmins()->sole();
        $plan = Plan::where('slug', 'premium-monthly')->sole();
        for ($i = 0; $i < $d->count('subscriptions'); $i++) {
            $status = ['active', 'active', 'active', 'expired', 'cancelled'][$i % 5];
            $start = $status === 'expired' ? 45 : 12;
            Subscription::factory()->create(['user_id' => $d->publicUsers[$i]->id, 'plan_id' => $plan->id,
                'status' => $status, 'starts_at' => $d->ago($start), 'ends_at' => $d->ago($start)->addDays(30),
                'terms_snapshot' => app(PlanConfiguration::class)->snapshot($plan), 'terms_captured_at' => $d->ago($start),
                'cancelled_at' => $status === 'cancelled' ? $d->ago(3) : null] + $d->stamp($start));
        }
        $d->creators = collect();
        $n = $d->count('creator_profiles');
        for ($i = 0; $i < $d->count('creator_applications'); $i++) {
            $user = $d->publicUsers[$i];
            $status = $i < $n ? 'approved' : ($i === $d->count('creator_applications') - 1 ? 'withdrawn' : ($i % 3 ? 'pending' : 'rejected'));
            $reviewed = in_array($status, ['approved', 'rejected'], true);
            CreatorApplication::factory()->create(['user_id' => $user->id, 'status' => $status,
                'evidence' => ['portfolio' => 'https://example.test/portfolio/'.$user->username],
                'reviewed_by' => $reviewed ? $reviewer->id : null, 'reviewed_at' => $reviewed ? $d->ago(55) : null,
                'assigned_to_admin_id' => $status === 'pending' && $i % 2 ? $reviewer->id : null,
                'assigned_at' => $status === 'pending' && $i % 2 ? $d->ago(3) : null,
                'rejection_reason' => $status === 'rejected' ? 'More practice examples requested.' : null] + $d->stamp(58));
            if ($status === 'approved') {
                $d->creators->push(CreatorProfile::factory()->create(['user_id' => $user->id, 'approved_at' => $d->ago(55),
                    'professional_bio' => 'Fictional author of practice guides.',
                    'status' => $i === $n - 1 ? 'revoked' : ($i === $n - 2 ? 'suspended' : 'active')] + $d->stamp(55)));
            }
        }
        $active = $d->creators->where('status', 'active')->values();
        $d->books = collect();
        for ($i = 0; $i < $d->count('books'); $i++) {
            $creator = $active[$i % $active->count()];
            $tracker = $d->trackers->firstWhere('user_id', $creator->user_id);
            $status = ['ready', 'draft', 'generating', 'failed'][$i % 4];
            $book = Book::factory()->create(['creator_profile_id' => $creator->id,
                'title' => 'Practice guide: '.($tracker?->title ?? 'Weekly learning notes'),
                'language' => $i % 3 === 1 ? 'ar' : 'en', 'source_tracker_id' => $tracker?->id,
                'source_manifest' => ['entry_ids' => $tracker?->entries()->where('created_at', '<=', $d->ago(25))->orderBy('id')->limit(3)->pluck('id')->all() ?? []],
                'status' => $status, 'revision' => 2, 'export_status' => $status === 'ready' ? 'completed' : 'not_requested',
                'pdf_media_id' => $status === 'ready' ? $d->documents[$creator->user_id] : null,
                'exported_at' => $status === 'ready' ? $d->ago(22) : null,
                'exported_revision' => $status === 'ready' ? ($i % 8 ? 1 : 2) : null] + $d->stamp(25));
            $d->books->push($book);
        }
        for ($i = 0; $i < $d->count('book_chapters'); $i++) {
            $book = $d->books[$i % $d->books->count()];
            $position = intdiv($i, $d->books->count());
            BookChapter::factory()->create(['book_id' => $book->id, 'sort_order' => $position,
                'title' => 'Practice session '.($position + 1), 'content' => 'Chapter '.($position + 1).' of '.$book->title.'. Start with a small exercise, compare your result with yesterday and record one concrete change for the next session. مثال تدريبي: اكتب ما جربته وما ستغيره في الخطوة القادمة.'] + $d->stamp(24));
        }
        $d->products = collect();
        $d->versions = collect();
        for ($i = 0; $i < $d->count('products'); $i++) {
            $creator = $active[$i % $active->count()];
            $book = $d->books->first(fn ($b) => $b->creator_profile_id === $creator->id && $b->hasCurrentPdf());
            $status = match ($i % 8) {
                5 => 'draft', 6 => 'unpublished', 7 => 'suspended', default => 'published'
            };
            $product = Product::factory()->create(['creator_profile_id' => $creator->id,
                'book_id' => $book?->id, 'type' => $book ? 'book' : ($i % 2 ? 'guide' : 'template'),
                'title' => $book?->title ?? ($i % 2 ? 'React practice roadmap' : 'Weekly study template'),
                'cover_media_id' => $d->images[$creator->user_id], 'status' => $status] + $d->stamp(20));
            $d->products->push($product);
        }
        for ($i = 0; $i < $d->count('product_versions'); $i++) {
            $index = $i % $d->products->count();
            $product = $d->products[$index];
            $creator = $active[$index % $active->count()];
            $number = intdiv($i, $d->products->count()) + 1;
            $status = $number === 1 ? ($product->status === 'draft' ? 'draft' : 'approved')
                : ['approved', 'pending_review', 'rejected', 'withdrawn'][$index % 4];
            $reviewed = in_array($status, ['approved', 'rejected', 'withdrawn'], true);
            $days = $number === 1 ? 18 : 7;
            $version = ProductVersion::factory()->create(['product_id' => $product->id, 'version_number' => $number,
                'file_media_id' => $d->documents[$creator->user_id], 'cover_media_id' => $d->images[$creator->user_id],
                'approved_file_checksum' => $status === 'approved' ? MediaAsset::findOrFail($d->documents[$creator->user_id])->checksum : null,
                'approved_book_revision' => $status === 'approved' && $product->book_id ? $product->book->revision : null,
                'title_snapshot' => $product->title.' · '.$number, 'description_snapshot' => $product->description,
                'price' => ['1.990', '2.500', '4.990', '5.000', '7.500', '9.990'][$i % 6], 'status' => $status,
                'reviewed_by' => $reviewed ? $reviewer->id : null, 'reviewed_at' => $reviewed ? $d->ago($days - 1) : null,
                'submitted_at' => $status === 'draft' ? null : $d->ago($days), 'rejection_reason' => $status === 'rejected' ? 'Please clarify the exercises.' : null] + $d->stamp($days));
            if ($status === 'approved' && $product->status === 'published') {
                $version->setRelation('product', $product->setRelation('creatorProfile', $creator));
                $d->versions->push($version);
            }
        }
        $sales = 0;
        foreach ($d->publicUsers as $buyer) {
            foreach ($d->versions as $version) {
                if ($buyer->id === $version->product->creatorProfile->user_id) {
                    continue;
                }
                $days = $version->version_number === 1 ? 12 : 3;
                $revoked = $sales % 9 === 0;
                Purchase::factory()->create(['buyer_id' => $buyer->id, 'product_version_id' => $version->id,
                    'price_at_purchase' => $version->price, 'currency' => $version->currency, 'purchased_at' => $d->ago($days),
                    'status' => $revoked ? 'revoked' : 'completed', 'revoked_at' => $revoked ? $d->ago(1) : null] + $d->stamp($days));
                if (++$sales === $d->count('purchases')) {
                    return;
                }
            }
        }
    }
}
