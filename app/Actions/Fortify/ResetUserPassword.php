<?php
namespace App\Actions\Fortify;

use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final class ResetUserPassword implements ResetsUserPasswords
{
    public function reset($user,array $input): void {
        Validator::make($input,['password'=>['required','string','min:12','confirmed']])->validate();
        $user->forceFill(['password'=>$input['password'],'remember_token'=>\Illuminate\Support\Str::random(60)])->save();
    }
}
