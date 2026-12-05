<?php
return [
'name'=>env('APP_NAME','Buget Company'),'env'=>env('APP_ENV','production'),
'debug'=>(bool) env('APP_DEBUG',false),'url'=>env('APP_URL','http://localhost'),
'timezone'=>env('APP_TIMEZONE','Europe/Bucharest'),'locale'=>env('APP_LOCALE','ro'),
'fallback_locale'=>env('APP_FALLBACK_LOCALE','ro'),'faker_locale'=>env('APP_FAKER_LOCALE','ro_RO'),
'cipher'=>'AES-256-CBC','key'=>env('APP_KEY'),'previous_keys'=>[],
'maintenance'=>['driver'=>'file','store'=>'file'],
];
