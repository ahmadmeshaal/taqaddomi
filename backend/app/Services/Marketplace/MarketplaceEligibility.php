<?php

namespace App\Services\Marketplace;

use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Creator\Book;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\ModerationAction;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MarketplaceEligibility
{
    public function restrictions(string $kind, int $id)
    {
        return ModerationAction::where('target_type', $kind)->where('target_id', $id)->where('action_type', 'restrict_distribution')
            ->whereNull('revoked_at')->effectiveAt(now());
    }

    public function bookPermits(Book $book): bool
    {
        return ! $this->restrictions('book', $book->id)->exists();
    }

    /** SQL availability candidate; commercial writes must also validate the exact artifact below. */
    public function candidates()
    {
        return Product::where('status', 'published')->whereIn('type', ['book', 'guide', 'template'])
            ->whereIn('creator_profile_id', app(CreatorEligibility::class)->eligibleProfiles()->select('id'))
            ->whereNotIn('id', ModerationAction::where('target_type', 'product')->where('action_type', 'restrict_distribution')->whereNull('revoked_at')->effectiveAt(now())->select('target_id'))
            ->where(fn ($q) => $q->where(fn ($plain) => $plain->whereIn('type', ['guide', 'template'])->whereNull('book_id'))
                ->orWhere(fn ($linked) => $linked->where('type', 'book')->whereHas('book', fn ($book) => $book->whereColumn('creator_profile_id', 'products.creator_profile_id')
                    ->whereNotIn('id', ModerationAction::where('target_type', 'book')->where('action_type', 'restrict_distribution')->whereNull('revoked_at')->effectiveAt(now())->select('target_id')))))
            ->whereHas('versions', fn ($v) => $v->where('status', 'approved')->whereNotNull('approved_file_checksum')
                ->where(fn ($kind) => $kind->where('products.type', '<>', 'book')->orWhere('approved_book_revision', '>', 0))
                ->whereHas('fileMedia', fn ($media) => $media->where('processing_status', 'ready')->where('mime_type', 'application/pdf')
                    ->where('storage_disk', 'local')->where('size_bytes', '>', 0)->whereColumn('checksum', 'product_versions.approved_file_checksum')
                    ->whereIn('uploaded_by', DB::table('creator_profiles')->select('user_id')->whereColumn('creator_profiles.id', 'products.creator_profile_id'))));
    }

    public function approvedVersion(Product $product): ?ProductVersion
    {
        $owner = $product->creatorProfile->user_id;

        return $product->versions()->where('status', 'approved')->whereNotNull('approved_file_checksum')
            ->when($product->type === 'book', fn ($q) => $q->where('approved_book_revision', '>', 0))
            ->whereHas('fileMedia', fn ($m) => $m->where('uploaded_by', $owner)->where('processing_status', 'ready')->where('storage_disk', 'local')
                ->where('mime_type', 'application/pdf')->where('size_bytes', '>', 0)->whereColumn('checksum', 'product_versions.approved_file_checksum'))
            ->orderByDesc('version_number')->first();
    }

    public function permits(Product $product): bool
    {
        return $this->candidates()->whereKey($product->id)->exists();
    }

    public function validateArtifact(ProductVersion $version, int $owner): MediaAsset
    {
        $media = MediaAsset::query()->lockForUpdate()->findOrFail($version->file_media_id);
        abort_unless((int) $media->uploaded_by === $owner && $media->processing_status === 'ready' && $media->mime_type === 'application/pdf'
            && $media->storage_disk === 'local' && $media->size_bytes > 0 && preg_match('/^[a-f0-9]{64}$/D', $media->checksum ?? ''), 409);
        $path = $media->storage_path;
        abort_unless(is_string($path) && $path !== '' && ! preg_match('~(^/|\\\\|(^|/)\.\.(/|$)|^[a-zA-Z]+:)~', $path), 409);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path) && $disk->size($path) === $media->size_bytes, 409);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 409);
        try {
            $header = fread($stream, 5);
            rewind($stream);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            $checksum = hash_final($hash);
        } finally {
            fclose($stream);
        }
        abort_unless($header === '%PDF-' && hash_equals($media->checksum, $checksum), 409);
        abort_if($version->approved_file_checksum !== null && ! hash_equals($version->approved_file_checksum, $checksum), 409);

        return $media;
    }

    public function validateApproval(array $context): MediaAsset
    {
        extract($context, EXTR_SKIP);
        abort_unless(app(CreatorEligibility::class)->permits($creator) && in_array($product->type, ['book', 'guide', 'template'], true)
            && in_array($product->status, ['draft', 'published', 'unpublished'], true) && ! $this->restrictions('product', $product->id)->exists(), 409);
        abort_unless(trim($version->title_snapshot) !== '' && trim($version->description_snapshot) !== '' && $version->version_number > 0
            && preg_match('/^[A-Z]{3}$/D', $version->currency) && preg_match('/^\d{1,9}\.\d{3}$/D', (string) $version->price), 409);
        $media = $this->validateArtifact($version, $creator->user_id);
        if ($product->type === 'book') {
            abort_unless($book && $book->creator_profile_id === $creator->id && $book->status === 'ready' && $book->hasCurrentPdf()
                && $book->pdf_media_id === $version->file_media_id && $this->bookPermits($book), 409);
            if ($book->source_tracker_id !== null) {
                abort_unless(DB::table('trackers')->where('id', $book->source_tracker_id)->where('user_id', $creator->user_id)->exists(), 409);
            }
        } else {
            abort_if($book !== null, 409);
        }
        if ($version->cover_media_id !== null) {
            $cover = MediaAsset::query()->lockForUpdate()->findOrFail($version->cover_media_id);
            abort_unless((int) $cover->uploaded_by === (int) $creator->user_id && $cover->processing_status === 'ready'
                && in_array($cover->mime_type, ['image/png', 'image/jpeg', 'image/webp'], true), 409);
        }

        return $media;
    }
}
