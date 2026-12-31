<?php

namespace App\Http\Controllers\User;

use App\Events\UserNotificationsChanged;
use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Services\Account\NotificationVisibility;
use App\Services\Social\SocialAudience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationVisibility $visibility): JsonResponse
    {
        $page = $this->paginate($request, $visibility);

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

    public function page(Request $request, NotificationVisibility $visibility, SocialAudience $audience): Response
    {
        $viewer = $request->user('web');
        $page = $this->paginate($request, $visibility)->withQueryString();
        $actorIds = $page->getCollection()->map(fn (DatabaseNotification $row) => $row->data['actor_id'] ?? null)->filter()->unique();
        $actors = User::whereKey($actorIds->all())->get(['id', 'full_name', 'username', 'avatar_media_id'])->keyBy('id');
        $publicActors = $audience->adults(User::query(), $viewer)->publicAccounts()
            ->whereKey($actorIds->all())->pluck('users.id')->flip();
        $unread = $visibility->forUser($viewer)->whereNull('read_at')->count();

        return response()->view('user.notifications', compact('page', 'actors', 'publicActors', 'unread'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function unread(Request $request, NotificationVisibility $visibility): JsonResponse
    {
        return $this->respond(['unread_count' => $visibility->forUser($request->user('web'))->whereNull('read_at')->count()]);
    }

    public function read(Request $request, NotificationVisibility $visibility, string $id): JsonResponse|RedirectResponse
    {
        $notice = $visibility->forUser($request->user('web'))->whereKey($id);
        $updated = (clone $notice)->whereNull('read_at')->update(['read_at' => now()]);
        abort_unless($updated || $notice->exists(), 404);
        if ($updated) {
            UserNotificationsChanged::publish($request->user('web'));
        }

        return $request->routeIs('pages.notifications.read') && ! $request->expectsJson()
            ? to_route('pages.notifications') : $this->respond(['id' => $id, 'read' => true]);
    }

    public function readAll(Request $request, NotificationVisibility $visibility): JsonResponse|RedirectResponse
    {
        $updated = $visibility->forUser($request->user('web'))->whereNull('read_at')->update(['read_at' => now()]);
        if ($updated) {
            UserNotificationsChanged::publish($request->user('web'));
        }

        return $request->routeIs('pages.notifications.read-all') && ! $request->expectsJson()
            ? to_route('pages.notifications') : $this->respond(['marked_read' => $updated]);
    }

    private function paginate(Request $request, NotificationVisibility $visibility): CursorPaginator
    {
        $input = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,50'], 'cursor' => ['nullable', 'string', 'max:512']]);

        return $visibility->forUser($request->user('web'))->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($input['per_page'] ?? 20, cursor: $this->cursor($input['cursor'] ?? null));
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
