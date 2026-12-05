<?php
return ['default'=>env('LOG_CHANNEL','stack'),'deprecations'=>['channel'=>'null','trace'=>false],
'channels'=>['stack'=>['driver'=>'stack','channels'=>[env('LOG_STACK_CHANNEL','daily')],'ignore_exceptions'=>false],
'daily'=>['driver'=>'daily','path'=>storage_path('logs/laravel.log'),'level'=>env('LOG_LEVEL','warning'),'days'=>(int)env('LOG_DAYS',14),'replace_placeholders'=>true],
'single'=>['driver'=>'single','path'=>storage_path('logs/laravel.log'),'level'=>env('LOG_LEVEL','debug'),'replace_placeholders'=>true],
'null'=>['driver'=>'monolog','handler'=>Monolog\Handler\NullHandler::class]]];
