<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\JourneyOverview;
use Illuminate\Http\Request;

class JourneyOverviewController extends Controller
{
    public function week(Request $request, JourneyOverview $overview)
    {
        return $this->result($overview->week($request->user('web')));
    }

    public function focus(Request $request, JourneyOverview $overview)
    {
        return $this->result($overview->focus($request->user('web')));
    }

    public function profile(Request $request, JourneyOverview $overview, UserProfiles $profiles, ?string $username = null)
    {
        $viewer = $request->user('web');
        $owner = $username === null ? $viewer : User::where('username', $username)->firstOrFail();
        abort_if($username !== null && ! $profiles->publiclyVisible($owner, $viewer), 404);

        return $this->result($overview->profile($owner, $username !== null));
    }

    private function result(array $data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
