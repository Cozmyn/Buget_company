<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class ThrottlePublicAuth
{
    public function handle(Request $request,Closure $next) {
        if(!$request->isMethod('POST'))return $next($request);
        $limit=match($request->route()?->getName()){
            'register.store','register'=>5,
            'password.email'=>5,
            'password.update'=>10,
            default=>null,
        };
        // Fortify's unnamed POST registration route is matched by its exact path.
        if($limit===null&&$request->is('register'))$limit=5;
        if($limit===null)return $next($request);
        $key='public-auth:'.hash('sha256',$request->path().'|'.$request->ip());
        if(RateLimiter::tooManyAttempts($key,$limit)){
            $retry=RateLimiter::availableIn($key);
            abort(429,'Prea multe încercări. Încearcă din nou mai târziu.',['Retry-After'=>(string)$retry]);
        }
        RateLimiter::hit($key,60);
        return $next($request);
    }
}
