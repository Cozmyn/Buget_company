<?php
return ['default'=>env('FILESYSTEM_DISK','local'),'disks'=>[
'local'=>['driver'=>'local','root'=>storage_path('app/private'),'throw'=>false],
'private_documents'=>['driver'=>'local','root'=>storage_path('app/private/documents'),'visibility'=>'private','throw'=>true],
'public'=>['driver'=>'local','root'=>storage_path('app/public'),'url'=>env('APP_URL').'/storage','visibility'=>'public','throw'=>false],
],'links'=>[public_path('storage')=>storage_path('app/public')]];
