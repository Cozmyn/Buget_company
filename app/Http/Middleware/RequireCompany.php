<?php
namespace App\Http\Middleware;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
final class RequireCompany {
    public function handle(Request $request, Closure $next) {
        app(CompanyContext::class)->requireId();
        return $next($request);
    }
}
