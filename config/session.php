<?php
return [
'driver'=>env('SESSION_DRIVER','file'),'lifetime'=>(int)env('SESSION_LIFETIME',120),
'expire_on_close'=>false,'encrypt'=>env('SESSION_ENCRYPT',env('APP_ENV','production')==='production'),'files'=>storage_path('framework/sessions'),
'connection'=>null,'table'=>'sessions','store'=>null,'lottery'=>[2,100],
'cookie'=>env('SESSION_COOKIE','buget_company_session'),'path'=>'/','domain'=>env('SESSION_DOMAIN'),
'secure'=>env('SESSION_SECURE_COOKIE',env('APP_ENV','production')==='production'),'http_only'=>true,'same_site'=>'lax','partitioned'=>false,
];
