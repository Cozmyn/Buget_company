<?php
namespace App\Providers;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Fortify;
class FortifyServiceProvider extends ServiceProvider {
    public function register(): void {}
    public function boot(): void {
        Fortify::loginView(fn()=>view('auth.login'));
        Fortify::registerView(fn()=>view('auth.register'));
        Fortify::createUsersUsing(CreateUser::class);
        RateLimiter::for('login', function(Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string)$request->input('email')).'|'.$request->ip());
        });
    }
}
class CreateUser implements CreatesNewUsers {
    public function create(array $input): User {
        Validator::make($input, [
            'name'=>['required','string','max:255'],
            'email'=>['required','email','max:255','unique:users,email'],
            'password'=>['required','string','min:12','confirmed'],
        ])->validate();
        return User::create(['name'=>$input['name'],'email'=>$input['email'],'password'=>$input['password']]);
    }
}
