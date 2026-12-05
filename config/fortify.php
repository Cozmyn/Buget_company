<?php
use Laravel\Fortify\Features;
return [
    'guard'=>'web','middleware'=>['web'],'auth_middleware'=>'auth',
    'passwords'=>'users','username'=>'email','email'=>'email','lowercase_usernames'=>true,
    'home'=>'/panou-general','prefix'=>'','domain'=>null,'views'=>true,
    'limiters'=>['login'=>'login'],
    'features'=>array_values(array_filter([env('AUTH_ALLOW_REGISTRATION',env('APP_ENV','production')!=='production')?Features::registration():null,Features::resetPasswords()])),
];
