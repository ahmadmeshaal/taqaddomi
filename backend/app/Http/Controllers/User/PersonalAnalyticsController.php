<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\PersonalAnalyticsRequest;
use App\Services\Tracking\PersonalAnalytics;

class PersonalAnalyticsController extends Controller
{
    public function __invoke(PersonalAnalyticsRequest $request, PersonalAnalytics $analytics)
    {
        return response()->json(['data' => $analytics->report($request->user('web'), $request->validated())])
            ->header('Cache-Control', 'private, no-store');
    }
}
