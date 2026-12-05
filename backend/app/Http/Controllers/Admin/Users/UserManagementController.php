<?php

namespace App\Http\Controllers\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Dashboard\DashboardAnalyticsRequest;
use App\Http\Requests\Admin\Users\UserListRequest;
use App\Http\Requests\Admin\Users\UserModerationHistoryRequest;
use App\Http\Requests\Admin\Users\UserModerationRequest;
use App\Models\Account\User;
use App\Services\Admin\Dashboard\AnalyticsPeriod;
use App\Services\Admin\UserManagementQueries;
use App\Services\Admin\UserModerationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserManagementController extends Controller
{
    public function __construct(private UserManagementQueries $users) {}

    public function index(UserListRequest $request): JsonResponse
    {
        $actor = $request->user('admin');
        Gate::forUser($actor)->authorize('viewAny', User::class);

        return $this->response($this->users->listing($actor, $request->validated()));
    }

    public function statistics(DashboardAnalyticsRequest $request): JsonResponse
    {
        Gate::forUser($request->user('admin'))->authorize('viewAny', User::class);

        return $this->response($this->users->statistics($this->period($request->validated())));
    }

    public function show(Request $request, string $user): JsonResponse
    {
        $actor = $request->user('admin');
        $user = User::query()->findOrFail($user);
        Gate::forUser($actor)->authorize('view', $user);

        return $this->response($this->users->detail($actor, $user, $this->period([])));
    }

    public function activity(DashboardAnalyticsRequest $request, string $user): JsonResponse
    {
        $user = User::query()->findOrFail($user);
        Gate::forUser($request->user('admin'))->authorize('viewActivitySummary', $user);

        return $this->response($this->users->activity($user, $this->period($request->validated())));
    }

    public function history(UserModerationHistoryRequest $request, string $user): JsonResponse
    {
        $actor = $request->user('admin');
        $user = User::query()->findOrFail($user);
        Gate::forUser($actor)->authorize('viewModerationHistory', $user);

        return $this->response($this->users->history($actor, $user, $request->validated()));
    }

    public function moderate(UserModerationRequest $request, string $user, UserModerationService $moderation): JsonResponse
    {
        $user = User::query()->findOrFail($user);

        return response()->json(['success' => true] + $moderation->apply($request, $user, $request->route('operation'), $request->validated()));
    }

    private function period(array $filters): AnalyticsPeriod
    {
        return AnalyticsPeriod::resolve($filters, CarbonImmutable::now(AnalyticsPeriod::platformTimezone())->startOfSecond());
    }

    private function response(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
