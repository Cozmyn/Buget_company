<?php
namespace App\Domain\Operations;

use Illuminate\Support\Facades\{Cache,DB,Schema};
use Illuminate\Support\Str;

final class ProductionReadiness
{
    public function checks(bool $production): array {
        $checks=[];
        $add=function(string $name,bool $ok,string $detail='')use(&$checks){$checks[]=['name'=>$name,'ok'=>$ok,'detail'=>$detail];};
        $add('PHP 8.2+ / 64 bit',PHP_VERSION_ID>=80200&&PHP_INT_SIZE===8,PHP_VERSION);
        foreach(['ctype','curl','dom','fileinfo','filter','gd','hash','iconv','mbstring','openssl','pdo','pdo_mysql','session','simplexml','tokenizer','xml','xmlreader','xmlwriter','zip'] as $ext)
            $add('ext-'.$ext,extension_loaded($ext));
        $key=(string)config('app.key');
        if(str_starts_with($key,'base64:'))$key=base64_decode(substr($key,7),true);
        $add('APP_KEY',is_string($key)&&\Illuminate\Encryption\Encrypter::supported($key,(string)config('app.cipher')));
        foreach(['app/private/documents','framework/cache/data','framework/sessions','framework/views','logs'] as $path)
            $add('storage/'.$path,is_dir(storage_path($path))&&is_writable(storage_path($path)));
        $add('bootstrap/cache',is_dir(base_path('bootstrap/cache'))&&is_writable(base_path('bootstrap/cache')));
        $root=realpath((string)config('filesystems.disks.private_documents.root'));
        $public=realpath(public_path());
        $add('Disc documente în afara public/',is_string($root)&&is_string($public)&&$root!==$public&&!str_starts_with($root,$public.DIRECTORY_SEPARATOR));
        $appRoot=realpath(base_path());
        $add('Codul aplicației în afara document root',is_string($appRoot)&&is_string($public)&&$appRoot!==$public&&!str_starts_with($appRoot,$public.DIRECTORY_SEPARATOR));
        $add('Document root cu index.php și .htaccess',is_file(public_path('index.php'))&&is_file(public_path('.htaccess')));
        $linked=realpath(public_path('storage'));
        $add('Fără symlink public către documente private',!$linked||!$root||($root!==$linked&&!str_starts_with($root,$linked.DIRECTORY_SEPARATOR)&&!str_starts_with($linked,$root.DIRECTORY_SEPARATOR)));
        $manifest=public_path('build/manifest.json');$assets=is_file($manifest)?json_decode(file_get_contents($manifest),true):null;
        $ok=is_array($assets)&&isset($assets['resources/css/app.css'],$assets['resources/js/app.js'])&&!is_file(public_path('hot'));
        if($ok)foreach($assets as $entry)if(!isset($entry['file'])||!is_file(public_path('build/'.$entry['file']))){$ok=false;break;}
        $add('Frontend compilat, fără Vite hot', $ok);
        try{
            $driver=DB::connection()->getDriverName();DB::connection()->getPdo();
            $add('Conexiune DB',true,$driver);
            if($production){
                $version=$driver==='mysql'?(string)DB::selectOne('SELECT VERSION() AS version')->version:'';
                // CI tests MySQL 8, not MariaDB. Do not silently certify another engine.
                $add('MySQL 8.x (motor validat)', $driver==='mysql'&&!str_contains(strtolower($version),'mariadb')&&preg_match('/^8\./',$version)===1,$version);
            }
            $migrated=Schema::hasTable('migrations');
            $known=$migrated?DB::table('migrations')->pluck('migration')->all():[];
            $expected=array_map(fn($f)=>basename($f,'.php'),glob(database_path('migrations/*.php'))?:[]);
            $add('Migrații aplicate',$migrated&&!array_diff($expected,$known));
            if($production&&Schema::hasTable('users'))
                $add('Fără cont demonstrativ',!DB::table('users')->where('email','demo@example.test')->exists());
        }catch(\Throwable){$add('Conexiune/migrații DB',false,'Verifică baza și permisiunile.');}
        try{
            $lock=Cache::lock('readiness:'.Str::uuid(),10);$obtained=$lock->get();
            if($obtained)$lock->release();$add('Cache lock funcțional',$obtained);
        }catch(\Throwable){$add('Cache lock funcțional',false);}
        if($production){
            $add('APP_ENV=production / APP_DEBUG=false',app()->environment('production')&&!config('app.debug'));
            $add('APP_URL HTTPS',str_starts_with((string)config('app.url'),'https://'));
            $add('Cookie securizat și sesiune criptată',config('session.secure')===true&&config('session.encrypt')===true&&config('session.http_only')===true);
            $add('Fără Redis/worker: file + file + sync',config('session.driver')==='file'&&config('cache.default')==='file'&&config('queue.default')==='sync');
            $add('SMTP configurat (nu dovedește livrarea)',config('mail.default')==='smtp'
                &&filled(config('mail.mailers.smtp.host'))&&filled(config('mail.mailers.smtp.username'))
                &&filled(config('mail.mailers.smtp.password'))&&filter_var(config('mail.from.address'),FILTER_VALIDATE_EMAIL)!==false);
        }
        return $checks;
    }
}
