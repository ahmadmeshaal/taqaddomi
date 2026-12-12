<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Account\UserSessions;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function index(Request $request, UserSessions $sessions)
    {
        return response()->json(['data' => ['items' => $sessions->listing($request)]]);
    }

    public function revoke(Request $request, UserSessions $sessions, string $id)
    {
        return response()->json(['data' => ['signed_out' => $sessions->revoke($request, $id)]]);
    }

    public function others(Request $request, UserSessions $sessions)
    {
        $sessions->revoke($request, null);

        return response()->json(['success' => true]);
    }
}
