<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Tracking\Reminder;
use App\Services\Tracking\TrackerReminders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TrackerReminderController extends Controller
{
    public function index(Request $request, TrackerReminders $reminders, int $id): JsonResponse
    {
        $page = $reminders->forTracker($request->user('web'), $id)->orderBy('id')->paginate(30);

        return $this->respond([
            'items' => $page->getCollection()->map($this->present(...)),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function save(Request $request, TrackerReminders $reminders, int $id, ?int $reminder = null): JsonResponse
    {
        $input = $request->validate([
            'local_time' => ['required', 'date_format:H:i'],
            'type' => ['required', 'in:daily,weekdays'],
            'weekdays' => ['required_if:type,weekdays', 'prohibited_unless:type,weekdays', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:0,6', 'distinct'],
        ]);

        return $this->respond($this->present($reminders->save($request->user('web'), $id, $reminder, $input)));
    }

    public function remove(Request $request, TrackerReminders $reminders, int $id, int $reminder): Response
    {
        $reminders->remove($request->user('web'), $id, $reminder);

        return response()->noContent();
    }

    private function present(Reminder $row): array
    {
        return $row->only(['id', 'tracker_id', 'local_time', 'timezone', 'schedule', 'next_run_at', 'last_sent_at', 'is_active']);
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
