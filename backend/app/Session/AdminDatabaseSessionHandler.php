<?php

namespace App\Session;

use App\Services\Admin\AdminSessionService;
use Illuminate\Database\Query\Builder;
use Illuminate\Session\DatabaseSessionHandler;

class AdminDatabaseSessionHandler extends DatabaseSessionHandler
{
    protected function getQuery(): Builder
    {
        return parent::getQuery()->whereNull('revoked_at');
    }

    public function gc($lifetime): int
    {
        return parent::getQuery()->where('last_activity', '<=', $this->currentTime() - $lifetime)->delete();
    }

    protected function getDefaultPayload($data)
    {
        // Build metadata from the running session rather than decoding stored payloads.
        $session = $this->container['request']->session();
        $payload = parent::getDefaultPayload($data);
        $startedAt = $session->get('admin_authenticated_at');
        $expiresAt = $session->get('admin_expires_at');
        $authVersion = $session->get('admin_auth_version');

        if (isset($payload['user_id']) && is_int($startedAt) && is_int($expiresAt) && is_int($authVersion)) {
            $payload += AdminSessionService::metadata($session, (int) $payload['user_id']);
        }

        return $payload;
    }
}
