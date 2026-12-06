<?php

namespace App\Services\Admin;

use App\Models\Admin\AuditLog;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\Book;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\ModerationAction;
use App\Services\Creator\CreatorEligibility;
use App\Services\Marketplace\MarketplaceEligibility;
use App\Services\Marketplace\MarketplaceLocks;
use App\Services\Marketplace\PurchaseValues;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MarketplaceReadService
{
    public function authorize(Request $request, string $kind): void
    {
        Gate::forUser($request->user('admin'))->authorize(match ($kind) {
            'book' => 'books.view', 'product', 'product_version' => 'marketplace.products.view', 'purchase' => 'marketplace.purchases.view',
        });
    }

    private function filtered(Request $request, string $kind, bool $dates = true)
    {
        $this->authorize($request, $kind);
        $rules = ['search' => ['sometimes', 'regex:/^[1-9][0-9]{0,17}$/D'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['sometimes', Rule::in(['id', $kind === 'purchase' ? 'purchased_at' : 'created_at'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])]];
        $rules['status'] = ['sometimes', Rule::in(match ($kind) {
            'book' => ['draft', 'generating', 'ready', 'failed'], 'product' => ['draft', 'published', 'unpublished', 'suspended'],
            'product_version' => ['draft', 'pending_review', 'approved', 'rejected', 'withdrawn'], 'purchase' => ['completed', 'revoked']
        })];
        if (in_array($kind, ['book', 'product'], true)) {
            $rules['creator_id'] = ['sometimes', 'integer', 'min:1'];
        }
        if ($kind === 'product') {
            $rules['type'] = ['sometimes', Rule::in(['book', 'guide', 'template'])];
        }
        if ($kind === 'purchase') {
            $rules += ['product_id' => ['sometimes', 'integer', 'min:1'], 'version_id' => ['sometimes', 'integer', 'min:1'],
                'currency' => ['sometimes', 'regex:/^[A-Z]{3}$/D'], 'is_demo' => ['sometimes', 'boolean']];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        abort_if(isset($data['from'], $data['to']) && $data['to'] < $data['from'], 422);
        $query = (match ($kind) {
            'book' => Book::class, 'product' => Product::class, 'product_version' => ProductVersion::class, 'purchase' => Purchase::class
        })::query();
        foreach (['status', 'type', 'currency', 'is_demo'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['search'])) {
            $query->whereKey($data['search']);
        }
        if (isset($data['creator_id'])) {
            $query->where('creator_profile_id', $data['creator_id']);
        }
        if (isset($data['version_id'])) {
            $query->where('product_version_id', $data['version_id']);
        }
        if (isset($data['product_id'])) {
            $query->whereHas('productVersion', fn ($q) => $q->where('product_id', $data['product_id']));
        }
        if ($dates) {
            $column = $kind === 'purchase' ? 'purchased_at' : 'created_at';
            if (isset($data['from'])) {
                $query->where($column, '>=', $data['from'].' 00:00:00');
            }
            if (isset($data['to'])) {
                $query->where($column, '<', Carbon::parse($data['to'])->addDay()->toDateTimeString());
            }
        }

        return $query;
    }

    public function listing(Request $request, string $kind): array
    {
        $query = $this->filtered($request, $kind)->orderBy($request->input('sort_by', 'id'), $request->input('sort_direction', 'desc'))->orderBy('id');
        if ($kind === 'book') {
            $query->select(['id', 'creator_profile_id', 'title', 'language', 'status', 'export_status', 'revision', 'exported_revision'])->withCount(['chapters', 'products']);
        } elseif ($kind === 'product') {
            $candidates = app(MarketplaceEligibility::class)->candidates()->select('id');
            $query->select(['id', 'creator_profile_id', 'title', 'type', 'status'])->selectRaw('CASE WHEN id IN ('.$candidates->toSql().') THEN 1 ELSE 0 END AS availability_candidate', $candidates->getBindings());
        } elseif ($kind === 'purchase') {
            $query->select(['id', 'product_version_id', 'price_at_purchase', 'currency', 'is_demo', 'status', 'purchased_at', 'revoked_at']);
        }

        return $this->page($query, $request, fn ($row) => $this->summary($row, $kind));
    }

    private function summary($row, string $kind): array
    {
        $base = ['id' => $row->id, 'status' => $row->status];

        return $base + match ($kind) {
            'book' => ['creator_id' => $row->creator_profile_id, 'title' => $row->title, 'language' => $row->language, 'generation_state' => $row->status,
                'export_state' => $row->export_status, 'revision' => $row->revision, 'exported_revision' => $row->exported_revision,
                'chapter_count' => $row->chapters_count, 'product_count' => $row->products_count],
            'product' => ['creator_id' => $row->creator_profile_id, 'title' => $row->title, 'type' => $row->type, 'availability_candidate' => (bool) $row->availability_candidate],
            'product_version' => ['product_id' => $row->product_id, 'version_number' => $row->version_number, 'price' => $row->price, 'currency' => $row->currency,
                'assigned_to_admin_id' => $row->assigned_to_admin_id, 'submitted_at' => $row->submitted_at?->toIso8601String(), 'reviewed_at' => $row->reviewed_at?->toIso8601String()],
            'purchase' => ['product_version_id' => $row->product_version_id, 'price_at_purchase' => $row->price_at_purchase, 'currency' => $row->currency,
                'is_demo' => $row->is_demo, 'purchased_at' => $row->purchased_at?->toIso8601String(), 'revoked_at' => $row->revoked_at?->toIso8601String()],
        };
    }

    public function statistics(Request $request, string $kind): array
    {
        $query = $this->filtered($request, $kind);
        $result = ['total' => (clone $query)->count(), 'by_status' => (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')];
        $eligibility = app(MarketplaceEligibility::class);
        if ($kind === 'book') {
            return $result + ['by_export_state' => (clone $query)->selectRaw('export_status, COUNT(*) AS aggregate')->groupBy('export_status')->pluck('aggregate', 'export_status'),
                'directly_restricted' => (clone $query)->whereIn('id', ModerationAction::where('target_type', 'book')->where('action_type', 'restrict_distribution')->whereNull('revoked_at')->effectiveAt(now())->select('target_id'))->count(),
                'associated_with_products' => (clone $query)->whereHas('products')->count()];
        }
        if ($kind === 'product') {
            $versions = ProductVersion::whereIn('product_id', (clone $query)->select('id'));

            return $result + ['by_type' => (clone $query)->selectRaw('type, COUNT(*) AS aggregate')->groupBy('type')->pluck('aggregate', 'type'),
                'versions_by_status' => $versions->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status'),
                'availability_candidates' => (clone $query)->whereIn('id', $eligibility->candidates()->select('id'))->count(),
                'creator_ineligible' => (clone $query)->whereNotIn('creator_profile_id', app(CreatorEligibility::class)->eligibleProfiles()->select('id'))->count()];
        }

        return $result + ['total_retained' => $this->filtered($request, $kind, false)->count(), 'period_purchases' => (clone $query)->count(),
            'completed_available' => (clone $query)->where('status', 'completed')->whereNull('revoked_at')->count(),
            'demo_purchases' => (clone $query)->where('is_demo', true)->count(),
            'retained_values' => app(PurchaseValues::class)->grouped(clone $query),
            'completed_values' => app(PurchaseValues::class)->grouped((clone $query)->where('status', 'completed')->whereNull('revoked_at')),
            'real_payments_available' => false];
    }

    public function details(Request $request, string $kind, int $id): array
    {
        $this->authorize($request, $kind);
        abort_if($request->query() !== [], 422);

        return DB::transaction(function () use ($request, $kind, $id) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            $context = app(MarketplaceLocks::class)->acquire($kind, $id);
            $eligibility = app(MarketplaceEligibility::class);
            $row = match ($kind) {
                'book' => $context['book']->loadCount(['chapters', 'products']), 'product' => $context['product'], 'product_version' => $context['version'], 'purchase' => $context['purchase']
            };
            if ($kind === 'product') {
                $row->availability_candidate = $eligibility->permits($row);
            }
            $result = $this->summary($row, $kind);
            if ($kind === 'book') {
                $result += ['directly_restricted' => ! $eligibility->bookPermits($row)];
            }
            if (in_array($kind, ['book', 'product'], true)) {
                $result['active_restrictions'] = $eligibility->restrictions($kind, $id)->orderBy('id')->limit(20)->get(['id', 'issuer_role', 'starts_at', 'ends_at'])
                    ->map(fn ($action) => ['id' => $action->id, 'issuer_role' => $action->issuer_role,
                        'starts_at' => $action->starts_at?->toIso8601String(), 'ends_at' => $action->ends_at?->toIso8601String()])->all();
            }
            if ($kind === 'product_version') {
                $inspect = $row->status === 'pending_review' && $row->submitted_at !== null && $row->submitted_at->lte(now())
                    && (int) $row->assigned_to_admin_id === $actor->id && app(CreatorEligibility::class)->permits($context['creator']);
                if ($inspect) {
                    Gate::forUser($actor)->authorize('marketplace.products.review');
                    app(MarketplaceManagementService::class)->record($actor->id, $kind, $id, 'marketplace.version_inspected', [], []);
                }
                $media = MediaAsset::find($row->file_media_id);
                $result += ['title_snapshot' => $inspect ? $row->title_snapshot : null, 'description_snapshot' => $inspect ? $row->description_snapshot : null,
                    'file' => $media ? ['mime_type' => $media->mime_type, 'size_bytes' => $media->size_bytes, 'processing_status' => $media->processing_status] : null];
            }
            if ($kind === 'purchase') {
                app(MarketplaceManagementService::class)->record($actor->id, $kind, $id, 'marketplace.purchase_inspected', [], []);
            }

            return $result;
        }, 3);
    }

    public function chapters(Request $request, int $id): array
    {
        $this->authorize($request, 'book');
        $request->validate(['version_id' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        abort_if(array_diff(array_keys($request->query()), ['version_id', 'per_page', 'page']), 422);

        return DB::transaction(function () use ($request, $id) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            $inspect = $request->filled('version_id');
            if ($inspect) {
                $version = ProductVersion::findOrFail($request->integer('version_id'));
                $product = $version->product;
                abort_unless($product && $product->type === 'book' && (int) $product->book_id === $id, 404);
                $context = app(MarketplaceLocks::class)->acquire('product_version', $version->id);
                Gate::forUser($actor)->authorize('books.moderate');
                Gate::forUser($actor)->authorize('marketplace.products.review');
                $version = $context['version'];
                abort_unless($version->status === 'pending_review' && $version->submitted_at !== null && $version->submitted_at->lte(now())
                    && (int) $version->assigned_to_admin_id === $actor->id && app(CreatorEligibility::class)->permits($context['creator']), 403);
                app(MarketplaceManagementService::class)->record($actor->id, 'book', $id, 'book.private_content_inspected', [], ['product_version_id' => $version->id]);
            } else {
                $context = app(MarketplaceLocks::class)->acquire('book', $id);
            }
            $query = $context['book']->chapters()->select($inspect ? ['id', 'sort_order', 'title', 'content'] : ['id', 'sort_order']);

            return $this->page($query, $request, fn ($chapter) => ['id' => $chapter->id, 'sort_order' => $chapter->sort_order]
                + ($inspect ? ['title' => $chapter->title, 'content' => $chapter->content] : []));
        }, 3);
    }

    public function versions(Request $request, int $id): array
    {
        $query = $this->filtered($request, 'product_version');
        Product::findOrFail($id);

        return $this->page($query->where('product_id', $id)->select(['id', 'product_id', 'version_number', 'price', 'currency', 'status', 'assigned_to_admin_id', 'submitted_at', 'reviewed_at'])
            ->orderBy($request->input('sort_by', 'version_number'), $request->input('sort_direction', 'desc'))->orderByDesc('id'), $request, fn ($v) => $this->summary($v, 'product_version'));
    }

    public function history(Request $request, string $kind, int $id): array
    {
        $this->authorize($request, $kind);
        ($kind === 'book' ? Book::class : Product::class)::findOrFail($id);
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        abort_if(array_diff(array_keys($request->query()), ['per_page', 'page']), 422);
        $query = AuditLog::where(function ($q) use ($kind, $id) {
            $q->where(fn ($target) => $target->where('target_type', $kind)->where('target_id', $id));
            if ($kind === 'product') {
                $q->orWhere(fn ($version) => $version->where('target_type', 'product_version')->whereIn('target_id', ProductVersion::where('product_id', $id)->select('id')));
            }
        })->orderByDesc('id');

        return $this->page($query, $request, fn ($event) => ['id' => $event->id, 'event' => $event->action, 'actor_id' => $event->actor_id,
            'target_type' => $event->target_type, 'target_id' => $event->target_id,
            'moderation_action_id' => $event->after_data['moderation_action_id'] ?? null, 'occurred_at' => $event->occurred_at?->toIso8601String()]);
    }

    private function page($query, Request $request, callable $map): array
    {
        $page = $query->paginate($request->integer('per_page', 20));

        return ['items' => $page->getCollection()->map($map)->values()->all(), 'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }
}
