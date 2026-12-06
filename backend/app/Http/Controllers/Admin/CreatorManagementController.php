<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\CreatorManagementService;
use App\Services\Admin\CreatorReadService;
use Illuminate\Http\Request;

class CreatorManagementController extends Controller
{
    private function applications(Request $request): bool
    {
        return $request->route('kind') === 'creator_application';
    }

    public function index(Request $request, CreatorReadService $creators)
    {
        return $this->ok($creators->listing($request, $this->applications($request)));
    }

    public function statistics(Request $request, CreatorReadService $creators)
    {
        return $this->ok($creators->statistics($request, $this->applications($request)));
    }

    public function show(Request $request, int $id, CreatorReadService $creators)
    {
        return $this->ok($creators->details($request, $this->applications($request), $id));
    }

    public function history(Request $request, int $id, CreatorReadService $creators)
    {
        return $this->ok($creators->history($request, $this->applications($request), $id));
    }

    public function activity(Request $request, int $id, CreatorReadService $creators)
    {
        return $this->ok($creators->activity($request, $id));
    }

    public function mutate(Request $request, int $id, CreatorManagementService $creators)
    {
        return $this->ok($creators->mutate($request, $request->route('kind'), $id, $request->route('operation')));
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
