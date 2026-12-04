<?php

declare(strict_types=1);

namespace MasterCore\E2E;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Request-level diagnostics enabled only by the isolated Playwright router. */
final class RequestLifecycleTraceMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/'.ltrim($request->path(), '/');
        $action = $request->route()?->getActionName() ?? '[no-controller]';
        error_log(sprintf('E2E_TRACE stage=controller.enter method=%s path=%s action=%s', $request->method(), $path, $action));

        $response = $next($request);

        error_log(sprintf('E2E_TRACE stage=controller.return method=%s path=%s action=%s status=%d', $request->method(), $path, $action, $response->getStatusCode()));

        return $response;
    }
}
