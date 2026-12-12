<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;

trait UserBrowser
{
    private function browser(array &$cookies, string $method, string $path, array $data = []): TestResponse
    {
        // Independent cookie jars exercise real session loading, not cached actingAs identities.
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Facade::clearResolvedInstance('session.store');
        Cookie::flushQueuedCookies();
        $response = $this->call($method, $path, $data, $cookies, [], ['HTTP_ACCEPT' => 'application/json']);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === '' || $cookie->getValue() === null) {
                unset($cookies[$cookie->getName()]);
            } else {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
