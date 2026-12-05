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
        Fortify::requestPasswordResetLinkView(fn()=>view('auth.forgot-password'));
        Fortify::resetPasswordView(fn(Request $request)=>view('auth.reset-password',['request'=>$request]));
        Fortify::resetUserPasswordsUsing(\App\Actions\Fortify\ResetUserPassword::class);
        Fortify::createUsersUsing(\App\Actions\Fortify\CreateNewUser::class);
        RateLimiter::for('login', function(Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string)$request->input('email')).'|'.$request->ip());
        });
    }
}
