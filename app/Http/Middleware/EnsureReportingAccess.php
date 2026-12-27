<?php

namespace App\Http\Middleware;

use App\Services\AksesModulLaporan;
use Closure;
use Illuminate\Http\Request;

final class EnsureReportingAccess
{
    public function handle(Request $request, Closure $next, string $module)
    {
        abort_unless(app(AksesModulLaporan::class)->canUse($request->user(), $module), 403);
        return $next($request);
    }
}
