<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AppealReadService;
use App\Services\Admin\AppealWorkflowService;
use Illuminate\Http\Request;

class AccountAppealController extends Controller
{
    public function index(Request $request, AppealReadService $appeals)
    {
        return $this->ok($appeals->listing($request, $request->route('operation') === 'queue'));
    }

    public function statistics(Request $request, AppealReadService $appeals)
    {
        return $this->ok($appeals->statistics($request));
    }

    public function show(Request $request, int $appeal, AppealReadService $appeals)
    {
        return $this->ok($appeals->details($request, $appeal));
    }

    public function history(Request $request, int $appeal, AppealReadService $appeals)
    {
        return $this->ok($appeals->history($request, $appeal));
    }

    public function workflow(Request $request, int $appeal, AppealWorkflowService $appeals)
    {
        return $this->ok($appeals->apply($request, $appeal, $request->route('operation')));
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
