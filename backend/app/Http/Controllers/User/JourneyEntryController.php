<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\JourneyEntryRequest;
use App\Http\Resources\User\JourneyEntryResource;
use App\Services\Tracking\JourneyEntries;
use App\Services\Tracking\JourneyEntryAccess;
use App\Services\Tracking\JourneyEntryMedia;
use App\Services\Tracking\JourneyProgress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class JourneyEntryController extends Controller
{
    public function __construct(private JourneyEntryAccess $access) {}

    public function index(Request $request, int $id, JourneyProgress $progress)
    {
        $viewer = $request->user('web');
        $public = $request->query('audience') === 'public';
        $tracker = $this->access->tracker($id, $viewer, $public);
        $filters = $request->validate(['date' => ['date_format:Y-m-d'], 'visibility' => ['in:private,public'],
            'page' => ['integer', 'min:1'], 'per_page' => ['integer', 'between:1,30']]);
        $query = $progress->inPeriod($this->access->visibleTo($tracker, $viewer, $public), $tracker);
        $total = (clone $query)->count();
        if (isset($filters['date'])) {
            $query->where('activity_date', '>=', $filters['date'])
                ->where('activity_date', '<', CarbonImmutable::parse($filters['date'])->addDay()->toDateString());
        }
        if (isset($filters['visibility'])) {
            $query->where('visibility', $filters['visibility'] === 'public' ? 'shared' : 'private');
        }
        $page = $query->with('attachments.mediaAsset')->latest('activity_date')->latest('id')
            ->paginate($filters['per_page'] ?? 10)->withQueryString();
        $page->each(fn ($entry) => $entry->setRelation('tracker', $tracker));

        return JourneyEntryResource::collection($page)->additional(['entry_count' => $total]);
    }

    public function show(Request $request, int $id, int $entry)
    {
        $viewer = $request->user('web');
        $public = $request->query('audience') === 'public';
        $tracker = $this->access->tracker($id, $viewer, $public);
        $record = $this->access->visibleTo($tracker, $viewer, $public)->with('attachments.mediaAsset')->findOrFail($entry);

        return new JourneyEntryResource($record->setRelation('tracker', $tracker));
    }

    public function store(JourneyEntryRequest $request, int $id, JourneyEntries $entries)
    {
        return (new JourneyEntryResource($entries->save($request->user('web'), $id, $request->validated(), requestKey: $request->header('Idempotency-Key'))))
            ->response()->setStatusCode(201);
    }

    public function checkIn(Request $request, int $id, JourneyEntries $entries)
    {
        $data = $request->validate(['activity_date' => ['sometimes', 'required', 'date_format:Y-m-d']]);
        abort_if(array_diff(array_keys($request->all()), array_keys($data)) !== [], 422, 'A quick check-in only accepts an activity date.');

        return (new JourneyEntryResource($entries->save($request->user('web'), $id, $data,
            requestKey: $request->header('Idempotency-Key'), quickCheckIn: true)))->response()->setStatusCode(201);
    }

    public function update(JourneyEntryRequest $request, int $id, int $entry, JourneyEntries $entries)
    {
        return new JourneyEntryResource($entries->save($request->user('web'), $id, $request->validated(), $entry));
    }

    public function destroy(Request $request, int $id, int $entry, JourneyEntries $entries)
    {
        $entries->remove($request->user('web'), $id, $entry);

        return response()->noContent();
    }

    public function media(Request $request, int $id, int $entry, int $attachment, JourneyEntryMedia $media)
    {
        $viewer = $request->user('web');
        $public = $request->query('audience') === 'public';
        $tracker = $this->access->tracker($id, $viewer, $public);
        $record = $this->access->visibleTo($tracker, $viewer, $public)->findOrFail($entry);
        $asset = $record->attachments()->with('mediaAsset')->findOrFail($attachment)->mediaAsset;
        abort_unless($asset && $media->deliverable($asset, $tracker->user_id), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($asset->storage_path), 404);

        // BinaryFileResponse supports byte-range playback without buffering whole videos.
        return response()->file($disk->path($asset->storage_path), [
            'Content-Type' => $asset->mime_type, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
