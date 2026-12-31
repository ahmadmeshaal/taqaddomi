<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Account\NotificationVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationVisibility $visibility): JsonResponse
    {
        $input = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,50'], 'cursor' => ['nullable', 'string', 'max:512']]);
        $cursor = $this->cursor($input['cursor'] ?? null);
        $page = $visibility->forUser($request->user('web'))->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($input['per_page'] ?? 20, cursor: $cursor);

        return $this->respond([
            'items' => $page->getCollection()->map(fn (DatabaseNotification $row) => [
                'id' => $row->id,
                'type' => $row->type,
                'created_at' => $row->created_at,
                'read_at' => $row->read_at,
                'references' => array_intersect_key($row->data, array_flip(['actor_id', 'post_id', 'comment_id', 'tracker_id', 'reminder_id', 'scheduled_at'])),
            ]),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function unread(Request $request, NotificationVisibility $visibility): JsonResponse
    {
        return $this->respond(['unread_count' => $visibility->forUser($request->user('web'))->whereNull('read_at')->count()]);
    }

    public function read(Request $request, NotificationVisibility $visibility, string $id): JsonResponse
    {
        $notice = $visibility->forUser($request->user('web'))->whereKey($id);
        $updated = (clone $notice)->whereNull('read_at')->update(['read_at' => now()]);
        abort_unless($updated || $notice->exists(), 404);

        return $this->respond(['id' => $id, 'read' => true]);
    }

    public function readAll(Request $request, NotificationVisibility $visibility): JsonResponse
    {
        $updated = $visibility->forUser($request->user('web'))->whereNull('read_at')->update(['read_at' => now()]);

        return $this->respond(['marked_read' => $updated]);
    }

    private function cursor(?string $encoded): ?Cursor
    {
        if ($encoded === null) {
            return null;
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        $position = $decoded === false ? null : json_decode($decoded, true);
        if (! is_array($position) || ! is_bool($position['_pointsToNextItems'] ?? null)
            || ! is_string($position['id'] ?? null) || ! Str::isUuid($position['id'])
            || ! is_string($position['created_at'] ?? null)
            || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $position['created_at'])) {
            throw ValidationException::withMessages(['cursor' => __('validation.invalid', ['attribute' => 'cursor'])]);
        }

        return new Cursor(['created_at' => $position['created_at'], 'id' => $position['id']], $position['_pointsToNextItems']);
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
