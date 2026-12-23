<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Tracking\JourneyCalendar;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Http\Request;

class JourneyCalendarController extends Controller
{
    public function __invoke(Request $request, int $id, JourneyEntryAccess $access, JourneyCalendar $calendar)
    {
        $filters = $request->validate(['month' => ['sometimes', 'required', 'date_format:Y-m'], 'audience' => ['in:public']]);
        $viewer = $request->user('web');
        $public = isset($filters['audience']);
        $tracker = $access->tracker($id, $viewer, $public);

        return response()->json(['data' => $calendar->month($tracker, $public ? null : $viewer, $filters['month'] ?? null)])->header('Cache-Control', 'private, no-store');
    }
}
