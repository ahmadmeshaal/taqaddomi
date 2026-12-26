<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserPageLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = app()->getLocale();
        try {
            $preferences = $request->user('web')?->load('settings')->settings;
            if ($preferences) {
                $request->session()->put(['user_locale' => $preferences->locale, 'user_theme' => $preferences->theme]);
            }
            app()->setLocale($request->session()->get('user_locale', 'ar'));

            return $next($request);
        } finally {
            app()->setLocale($locale);
        }
    }
}
