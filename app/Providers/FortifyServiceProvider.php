<?php
namespace App\Providers;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
class FortifyServiceProvider extends ServiceProvider {
    public function register(): void {}
    public function boot(): void {
        Fortify::loginView(fn()=>view('auth.login'));
        Fortify::registerView(fn()=>view('auth.register'));
        Fortify::createUsersUsing(\App\Actions\Fortify\CreateNewUser::class);
        RateLimiter::for('login', function(Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string)$request->input('email')).'|'.$request->ip());
        });
    }
}
