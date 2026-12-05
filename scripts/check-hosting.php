<?php
// Standalone CLI preflight, safe before Composer; does not expose credentials.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$required=['ctype','curl','dom','fileinfo','filter','gd','hash','iconv','mbstring','openssl','pdo','pdo_mysql','session','simplexml','tokenizer','xml','xmlreader','xmlwriter','zip'];
$missing=array_values(array_filter($required,fn($ext)=>!extension_loaded($ext)));
echo "PHP ".PHP_VERSION." (".PHP_SAPI.")\n";
foreach($required as $ext)echo (extension_loaded($ext)?"OK ":"LIPSESTE ").$ext."\n";
foreach(['memory_limit','max_execution_time','max_input_time','upload_max_filesize','post_max_size','max_file_uploads'] as $name)echo $name.'='.ini_get($name)."\n";
$root=dirname(__DIR__);
foreach(['storage','bootstrap/cache','storage/framework/cache','storage/framework/sessions','storage/framework/views'] as $dir)echo (is_dir("$root/$dir")&&is_writable("$root/$dir")?'OK ':'VERIFICA ').$dir."\n";
echo "Verifica separat valorile PHP web/FPM in cPanel; CLI poate avea alte setari. Nu publica phpinfo.\n";
exit(PHP_VERSION_ID<80200||$missing?1:0);
