<?php

namespace App\Http\Middleware;

use App\Services\Admin\AdminSecurityEvents;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class MonitorReportAccess
{
    public function handle(Request $request, Closure $next)
    {
        try {
            return $next($request);
        } catch (Throwable $error) {
            $status = $error instanceof AuthorizationException ? 403 : ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : null);
            if (in_array($status, [403, 404, 409], true)) {
                // Called after a failing service transaction unwinds; no request bodies or evidence.
                AdminSecurityEvents::denied($request->is('*/evidence') ? 'admin_report_evidence_access_denied' : 'admin_report_access_denied', $request);
            }
            throw $error;
        }
    }
}
