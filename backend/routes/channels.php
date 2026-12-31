<?php

use App\Models\Account\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}.notifications.{version}', fn (User $user, string $id, string $version): bool =>
    (string) $user->id === $id && (string) $user->auth_version === $version, ['guards' => ['web']]);
