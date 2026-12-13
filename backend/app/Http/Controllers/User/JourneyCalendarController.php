<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Tracking\JourneyEntryAccess;
use App\Services\Tracking\JourneyProgress;
use Illuminate\Http\Request;

class JourneyCalendarController extends Controller
{
    public function __invoke(Request $request, int $id, JourneyEntryAccess $access, JourneyProgress $progress)
    {
        $filters = $request->validate(['month' => ['sometimes', 'required', 'date_format:Y-m'], 'audience' => ['in:public']]);
        $viewer = $request->user('web');
        $public = isset($filters['audience']);
        $tracker = $access->tracker($id, $viewer, $public, journeyOnly: true);

        return response()->json(['data' => $progress->calendar($tracker, $viewer, $public, $filters['month'] ?? null)]);
    }
}
