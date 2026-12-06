<?php

namespace App\Services\Admin;

use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Services\Admin\Dashboard\AnalyticsPeriod;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PlatformSettings
{
    private const TIMEZONE = 'dashboard.timezone';

    private const REVISION = 'platform_settings.revision';

    private const ACTION = 'settings.updated';

    private const REGISTRY = [
        'dashboard.timezone' => ['group' => 'localization', 'type' => 'string', 'constraint' => 'iana_timezone', 'default' => 'Asia/Amman', 'editable' => true, 'integration' => 'reporting'],
        'dashboard.week_start' => ['group' => 'localization', 'type' => 'string', 'constraint' => 'sunday', 'default' => 'sunday', 'editable' => false, 'integration' => 'fixed_reporting_policy'],
        'commerce.demo_enabled' => ['group' => 'commerce', 'type' => 'boolean', 'constraint' => 'boolean', 'default' => false, 'editable' => false, 'integration' => 'demo_subscription_grants'],
    ];

    public function settings(?string $key = null): array
    {
        abort_if($key !== null && ! isset(self::REGISTRY[$key]), 404);
        $rows = SystemSetting::whereIn('key', [...array_keys(self::REGISTRY), self::REVISION])->get()->keyBy('key');
        $entries = [];
        foreach ($key === null ? array_keys(self::REGISTRY) : [$key] as $name) {
            $entries[] = $this->project($name, $rows->get($name));
        }
        $revision = $rows->get(self::REVISION)?->value;
        $revision = $rows->has(self::REVISION) ? (is_int($revision) && $revision >= 0 ? $revision : null) : 0;

        return ['revision' => $revision] + ($key === null ? ['items' => $entries] : $entries[0]);
    }

    private function project(string $key, ?SystemSetting $row): array
    {
        $definition = self::REGISTRY[$key];
        $value = $row?->value;
        $valid = match ($key) {
            self::TIMEZONE => $this->validTimezone($value),
            'dashboard.week_start' => $value === 'sunday',
            'commerce.demo_enabled' => is_bool($value),
        };

        return ['key' => $key, ...$definition, 'view_permission' => 'system_settings.view',
            'edit_permission' => $definition['editable'] ? 'system_settings.manage' : null,
            'persisted_value' => $valid ? $value : null,
            'persisted_state' => $valid ? 'valid' : ($row ? 'invalid' : 'missing'),
            'effective_value' => $valid ? $value : $definition['default']];
    }

    public function groups(): array
    {
        $groups = [];
        foreach (self::REGISTRY as $key => $definition) {
            $groups[$definition['group']][] = $key;
        }

        return ['groups' => $groups];
    }

    public function update(Request $request, string $key): array
    {
        abort_unless(isset(self::REGISTRY[$key]), 404);
        abort_unless(self::REGISTRY[$key]['editable'], 422, 'This setting is read-only.');
        $rules = ['value' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'expected_revision' => ['required', 'integer', 'min:0']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)) || ! is_int($data['expected_revision']), 422);

        return DB::transaction(function () use ($request, $data) {
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('system_settings.manage');
            abort_unless($actor->hasTwoFactorEnabled(), 403);
            if (! SystemSetting::where('key', self::REVISION)->exists()) {
                DB::table('system_settings')->insertOrIgnore(['key' => self::REVISION, 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
            }
            $revision = SystemSetting::where('key', self::REVISION)->lockForUpdate()->firstOrFail();
            abort_unless(is_int($revision->value) && $revision->value === $data['expected_revision'] && $revision->value < PHP_INT_MAX, 409);
            $sessions->consumeReauthentication($request);
            $row = SystemSetting::where('key', self::TIMEZONE)->lockForUpdate()->first();
            $before = $row?->value;
            if ($before !== $data['value']) {
                $row ??= new SystemSetting(['key' => self::TIMEZONE]);
                $row->forceFill(['value' => $data['value'], 'updated_by' => $actor->id])->save();
                $revision->forceFill(['value' => $revision->value + 1, 'updated_by' => $actor->id])->save();
                AuditLog::forceCreate([
                    'actor_id' => $actor->id, 'action' => self::ACTION, 'target_type' => 'system_setting', 'target_id' => $row->id,
                    'before_data' => ['value' => $this->validTimezone($before) ? $before : null],
                    'after_data' => ['value' => $data['value'], 'revision' => $revision->value],
                    'request_id' => (string) Str::uuid(), 'occurred_at' => now(),
                ]);
            }

            return ['revision' => $revision->value] + $this->project(self::TIMEZONE, $row);
        }, 3);
    }

    public function history(Request $request): array
    {
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        $page = AuditLog::where('action', self::ACTION)->where('target_type', 'system_setting')
            ->whereIn('target_id', SystemSetting::where('key', self::TIMEZONE)->select('id'))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20);

        return ['items' => $page->getCollection()->map(function (AuditLog $entry) {
            $before = $entry->before_data['value'] ?? null;
            $after = $entry->after_data['value'] ?? null;

            return ['id' => $entry->id, 'key' => self::TIMEZONE, 'actor_id' => $entry->actor_id,
                'occurred_at' => $entry->occurred_at?->toIso8601String(),
                'previous_value' => $this->validTimezone($before) ? $before : null,
                'value' => $this->validTimezone($after) ? $after : null];
        })->all(), 'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }

    public function status(): array
    {
        try {
            DB::select('SELECT 1');
            $database = 'verified';
        } catch (QueryException) {
            $database = 'unavailable';
        }
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        return ['admin_api' => 'responding', 'database' => $database, 'queue' => [
            'mode' => match ($driver) {
                'sync' => 'synchronous', 'database' => 'database', null, 'null' => 'unavailable', default => 'other',
            },
            'worker_status' => 'unknown',
        ]];
    }

    public function capabilities(): array
    {
        return ['supported_languages' => ['ar', 'en'], 'reporting_timezone' => AnalyticsPeriod::platformTimezone(),
            'demo_subscription_grants' => ['implemented' => true,
                'enabled' => SystemSetting::where('key', 'commerce.demo_enabled')->first()?->value === true],
            'real_payments' => 'unavailable', 'external_ai_execution' => 'unavailable',
            'messaging_runtime' => 'unverified'];
    }

    private function validTimezone(mixed $value): bool
    {
        return is_string($value) && in_array($value, DateTimeZone::listIdentifiers(), true);
    }
}
