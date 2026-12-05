<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSessionController extends Controller
{
    public function __construct(private AdminSessionService $sessions) {}

    public function index(Request $request): JsonResponse
    {
        $parameters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->sessions->list($request, (int) ($parameters['per_page'] ?? 20), (int) ($parameters['page'] ?? 1)),
        ]);
    }

    public function destroy(Request $request, string $session_ref): JsonResponse
    {
        $this->sessions->revoke($request, $session_ref);

        return response()->json(['success' => true, 'message' => 'Session revoked successfully.', 'data' => ['revoked' => true]]);
    }

    public function revokeOthers(Request $request): JsonResponse
    {
        $count = $this->sessions->revokeOthers($request);

        return response()->json([
            'success' => true,
            'message' => 'Other sessions revoked successfully.',
            'data' => ['revoked_sessions_count' => $count],
        ]);
    }
}
