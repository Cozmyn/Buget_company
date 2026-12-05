<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class SecurityHeaders
{
    public function handle(Request $request,Closure $next) {
        $response=$next($request);
        $response->headers->set('X-Content-Type-Options','nosniff');
        $response->headers->set('X-Frame-Options','DENY');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        if($request->user()||$request->is('login','register','forgot-password','reset-password','reset-password/*','livewire/*'))
            $response->headers->set('Cache-Control','private, no-store');
        if(app()->environment('production')&&$request->isSecure())
            $response->headers->set('Strict-Transport-Security','max-age=31536000');
        return $response;
    }
}
