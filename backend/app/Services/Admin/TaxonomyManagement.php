<?php

namespace App\Services\Admin;

use App\Models\Admin\AuditLog;
use App\Models\Tracking\Category;
use App\Models\Tracking\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxonomyManagement
{
    public function query(string $kind)
    {
        return $kind === 'categories' ? Category::query()->withCount(['trackers', 'interestedUsers']) : Tag::query()->withCount('trackers');
    }

    public function serialize($model): array
    {
        return $model->only(array_merge(['id', 'slug', 'is_active', 'created_at', 'updated_at', 'trackers_count'],
            $model instanceof Category ? ['name_ar', 'name_en', 'icon', 'interested_users_count'] : ['name']));
    }

    public function mutate(Request $request, string $kind, ?string $id, string $operation): array
    {
        $category = $kind === 'categories';
        $fields = $category ? ['name_ar', 'name_en', 'icon'] : ['name'];
        $allowed = $operation === 'create' ? [...$fields, 'slug'] : ($operation === 'update' ? $fields : ['reason']);
        $unknown = array_diff(array_keys($request->all()), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['fields' => 'Unsupported fields: '.implode(', ', $unknown)]);
        }
        foreach ($fields as $field) {
            if (is_string($request->input($field))) {
                $value = $request->input($field);
                if (preg_match('/[\x00-\x1F\x7F]/u', $value)) {
                    throw ValidationException::withMessages([$field => 'Control characters are not allowed.']);
                }
                $request->merge([$field => preg_replace('/\s+/u', ' ', trim($value))]);
            }
        }
        $rules = [];
        if (in_array($operation, ['create', 'update'], true)) {
            foreach (array_diff($fields, ['icon']) as $field) {
                $rules[$field] = [$operation === 'create' ? 'required' : 'sometimes', 'required', 'string', 'max:'.($category ? 100 : 80)];
            }
            if ($category) {
                $rules['icon'] = ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D'];
            }
            if ($operation === 'create') {
                if (! $request->has('slug')) {
                    $request->merge(['slug' => Str::slug($request->input($category ? 'name_en' : 'name', ''))]);
                }
                $rules['slug'] = ['required', 'string', 'max:'.($category ? 120 : 100), 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique($kind, 'slug')];
            }
        } else {
            $rules['reason'] = ['sometimes', 'nullable', 'string', 'max:1000'];
        }
        $data = $request->validate($rules);
        abort_if($operation === 'update' && $data === [], 422);
        try {
            $model = DB::transaction(function () use ($request, $kind, $id, $operation, $data) {
                $actor = app(AdminSessionService::class)->lockCurrentActor($request);
                Gate::forUser($actor)->authorize($kind.'.manage');
                $model = $id === null ? ($kind === 'categories' ? new Category : new Tag)
                    : $this->query($kind)->lockForUpdate()->findOrFail($id);
                $before = $model->only(['name', 'name_ar', 'name_en', 'icon', 'slug', 'is_active']);
                if (in_array($operation, ['create', 'update'], true)) {
                    $model->fill($data);
                    if ($operation === 'create') {
                        $model->is_active = true;
                    }
                } else {
                    $model->is_active = $operation === 'activate';
                }
                if (! $model->exists || $model->isDirty()) {
                    $model->save();
                    AuditLog::forceCreate([
                        'actor_id' => $actor->id, 'action' => ($kind === 'categories' ? 'category' : 'tag').'.'.match ($operation) {
                            'create' => 'created', 'update' => 'updated', 'activate' => 'activated', default => 'deactivated',
                        }, 'target_type' => $kind === 'categories' ? 'category' : 'tag', 'target_id' => $model->id,
                        'before_data' => $before, 'after_data' => $model->only(['name', 'name_ar', 'name_en', 'icon', 'slug', 'is_active']),
                        'reason' => $data['reason'] ?? null, 'request_id' => Str::uuid()->toString(), 'occurred_at' => now(),
                    ]);
                }

                return $model;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'This slug is already in use.']);
        }

        return $this->serialize($this->query($kind)->findOrFail($model->id));
    }
}
