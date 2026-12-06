<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Notifications\SubscriptionManagementNotification;
use App\Services\Commerce\PlanConfiguration;
use App\Services\Commerce\SubscriptionEntitlements;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CommerceManagementService
{
    public function mutate(Request $request, string $kind, ?int $id, string $operation): array
    {
        abort_unless(in_array($operation, $kind === 'plan' ? ['create', 'update', 'activate', 'deactivate'] : ['create', 'cancel', 'extend'], true), 404);
        $data = $this->validate($request, $kind, $operation);
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return DB::transaction(function () use ($request, $kind, $id, $operation, $data, $key) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize($kind === 'plan' ? 'plans.view' : 'subscriptions.view');
            $creating = $operation === 'create';
            $configuration = app(PlanConfiguration::class);
            $resolver = app(SubscriptionEntitlements::class);
            $user = null;
            if ($kind === 'plan') {
                $target = $creating ? Plan::where('slug', $data['slug'])->lockForUpdate()->first() : Plan::query()->lockForUpdate()->findOrFail($id);
                $plan = $target;
                Gate::forUser($actor)->authorize($creating ? 'createPlan' : 'manage', $creating ? Plan::class : $target);
            } else {
                $reference = $creating ? null : Subscription::findOrFail($id);
                // Shared owner lock serializes all paid intervals and account moderation.
                $user = User::query()->lockForUpdate()->findOrFail($reference?->user_id ?? $data['user_id']);
                $plan = Plan::query()->lockForUpdate()->findOrFail($reference?->plan_id ?? $data['plan_id']);
                $target = $creating ? null : Subscription::query()->lockForUpdate()->findOrFail($id);
                abort_if($target && ($target->user_id !== $user->id || $target->plan_id !== $plan->id), 409);
                Gate::forUser($actor)->authorize($creating ? 'createSubscription' : 'manage', $creating ? Subscription::class : $target);
                abort_if($target && ! $target->is_demo, 409);
                if ($operation !== 'cancel') {
                    abort_unless(SystemSetting::where('key', 'commerce.demo_enabled')->first()?->value === true, 409);
                    abort_unless($resolver->accountEligible($user) && $plan->is_active && $plan->slug !== 'free'
                        && $configuration->validTerms($plan->attributesToArray()), 409);
                    $free = Plan::free()->first();
                    abort_unless($free && $free->is_active && $configuration->validTerms($free->attributesToArray()), 409);
                }
                if ($operation === 'extend') {
                    $target->setRelation('plan', $plan);
                    abort_unless($this->current($target) && $configuration->validSnapshot($target), 409);
                }
            }
            app(AdminSessionService::class)->consumeReauthentication($request);
            $scope = ['admin_id' => $actor->id, 'target_type' => $creating ? ($kind === 'plan' ? 'plan_catalog' : 'subscription_user') : $kind,
                'target_id' => $creating ? ($kind === 'plan' ? $actor->id : $user->id) : $id, 'key_hash' => hash('sha256', $key ?? '')];
            $fingerprint = $this->fingerprint([$operation, $data]);
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $fingerprint), 409);
                $response = json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
                $record = $kind === 'plan' ? $target : ($target ?? Subscription::query()->lockForUpdate()->find($response['id']));
                abort_unless($record && ($kind === 'plan' || ($record->user_id === $user->id && $record->plan_id === $plan->id)), 409);
                abort_unless(hash_equals($this->fingerprint($response), $this->fingerprint($kind === 'plan' ? $this->planData($record) : $this->subscriptionData($record))), 409);
                abort_if($kind === 'subscription' && $operation !== 'cancel' && ! $this->current($record), 409);

                return $response;
            }
            $before = $target ? ($kind === 'plan' ? $this->planData($target) : $this->subscriptionData($target)) : [];
            if ($kind === 'plan') {
                abort_if($creating && $target, 409);
                if ($operation === 'deactivate') {
                    abort_if($target->slug === 'free', 409);
                    $target->is_active = false;
                } else {
                    $values = $data;
                    unset($values['reason']);
                    if ($operation === 'activate') {
                        $values['is_active'] = true;
                    }
                    $target ??= new Plan;
                    $target->forceFill($values);
                    abort_unless($configuration->validTerms($target->attributesToArray()) && ($target->slug !== 'free' || $target->is_active), 422);
                }
                $changed = $target->isDirty();
                if ($changed) {
                    $target->save();
                }
                $event = 'plan.'.match ($operation) {
                    'create' => 'created', 'update' => 'updated', 'activate' => 'activated', 'deactivate' => 'deactivated'
                };
            } else {
                if ($creating) {
                    $starts = now();
                    $ends = $plan->billing_period === 'monthly' ? $starts->copy()->addMonthNoOverflow() : $starts->copy()->addYearNoOverflow();
                    $this->assertNoOverlap($user->id, $starts, $ends);
                    $target = Subscription::forceCreate(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'is_demo' => true,
                        'starts_at' => $starts, 'ends_at' => $ends, 'terms_snapshot' => $configuration->snapshot($plan), 'terms_captured_at' => now()]);
                    $changed = true;
                } elseif ($operation === 'cancel') {
                    abort_unless(in_array($target->status, ['active', 'cancelled'], true), 409);
                    abort_if($target->status === 'active' && $target->ends_at?->lte(now()), 409);
                    abort_if($target->status === 'cancelled' && $target->cancelled_at === null, 409);
                    $changed = $target->status !== 'cancelled';
                    if ($changed) {
                        $target->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
                    }
                } else {
                    $ends = $target->ends_at->copy()->addDays($data['duration_days']);
                    abort_if($ends->gt(now()->addYearNoOverflow()), 409);
                    $this->assertNoOverlap($user->id, $target->starts_at, $ends, $target->id);
                    $target->forceFill(['ends_at' => $ends])->save();
                    $changed = true;
                }
                $event = 'subscription.'.match ($operation) {
                    'create' => 'created', 'cancel' => 'cancelled', 'extend' => 'extended'
                };
            }
            $response = $kind === 'plan' ? $this->planData($target) : $this->subscriptionData($target);
            if ($changed) {
                AuditLog::forceCreate(['actor_id' => $actor->id, 'target_type' => $kind, 'target_id' => $target->id, 'action' => $event,
                    'before_data' => $before, 'after_data' => $response, 'reason' => $data['reason'], 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
                $user?->notify(new SubscriptionManagementNotification($event, $target->id));
            }
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $fingerprint, 'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }

    private function validate(Request $request, string $kind, string $operation): array
    {
        $rules = ['reason' => ['required', 'string', 'min:10', 'max:1000']];
        if ($kind === 'plan' && in_array($operation, ['create', 'update'], true)) {
            $required = $operation === 'create' ? 'required' : 'sometimes';
            $rules += ['name' => [$required, 'string', 'min:1', 'max:80'], 'price' => [$required, 'string', 'regex:/^\d{1,9}(\.\d{1,3})?$/D'],
                'currency' => [$required, Rule::in(['JOD'])], 'billing_period' => [$required, Rule::in(['none', 'monthly', 'yearly'])],
                'feature_limits' => [$required, 'array'], 'is_active' => ['sometimes', 'boolean']];
            if ($operation === 'create') {
                if (is_string($request->input('slug'))) {
                    $request->merge(['slug' => Str::slug($request->input('slug'))]);
                }
                $rules['slug'] = ['required', Rule::in(array_keys(PlanConfiguration::PERIODS))];
            }
        } elseif ($kind === 'subscription' && $operation === 'create') {
            $rules += ['user_id' => ['required', 'integer', 'min:1'], 'plan_id' => ['required', 'integer', 'min:1']];
        } elseif ($operation === 'extend') {
            $rules['duration_days'] = ['required', 'integer', 'min:1', 'max:90'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)), 422);
        abort_if($operation === 'update' && count($data) === 1, 422);
        abort_if(isset($data['feature_limits']) && ! app(PlanConfiguration::class)->validLimits($data['feature_limits']), 422);
        abort_if(isset($data['is_active']) && ! is_bool($data['is_active']), 422);
        if (isset($data['price'])) {
            $data['price'] = (string) BigDecimal::of($data['price'])->toScale(3);
        }
        if ($kind === 'plan' && $operation === 'create') {
            $data['is_active'] ??= true;
        }

        return $data;
    }

    private function current(Subscription $target): bool
    {
        return $target->status === 'active' && $target->starts_at->lte(now()) && $target->ends_at?->gt(now())
            && ($target->cancelled_at === null || $target->cancelled_at->gt(now()));
    }

    private function assertNoOverlap(int $user, $starts, $ends, ?int $except = null): void
    {
        $conflicts = Subscription::where('user_id', $user)->where('status', 'active')->whereHas('plan', fn ($q) => $q->where('slug', '<>', 'free'))
            ->where('starts_at', '<', $ends)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $starts))
            ->where(fn ($q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>', $starts))
            ->when($except, fn ($q) => $q->where('id', '<>', $except))->lockForUpdate()->exists();
        abort_if($conflicts, 409);
    }

    private function fingerprint(array $data): string
    {
        $sort = function (array $value) use (&$sort): array {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as &$item) {
                if (is_array($item)) {
                    $item = $sort($item);
                }
            }

            return $value;
        };

        return hash('sha256', json_encode($sort($data), JSON_THROW_ON_ERROR));
    }

    public function planData(Plan $plan): array
    {
        return $plan->only(['id', 'name', 'slug', 'price', 'currency', 'billing_period', 'feature_limits', 'is_active']);
    }

    public function subscriptionData(Subscription $subscription): array
    {
        return $subscription->only(['id', 'user_id', 'plan_id', 'status', 'is_demo', 'terms_snapshot'])
            + ['starts_at' => $subscription->starts_at?->toIso8601String(), 'ends_at' => $subscription->ends_at?->toIso8601String(),
                'cancelled_at' => $subscription->cancelled_at?->toIso8601String(), 'terms_captured_at' => $subscription->terms_captured_at?->toIso8601String()];
    }
}
