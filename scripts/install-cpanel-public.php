<?php
/**
 * One-time installer for cPanel accounts where the document root must be
 * $HOME/public_html/buget. Run from the extracted PRIVATE application.
 * No Composer, Node, database access, or secrets required.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (PHP_VERSION_ID < 80200) { fwrite(STDERR,"PHP 8.2+ necesar.\n"); exit(1); }

function failInstall(string $message): never {
    throw new RuntimeException($message);
}
function inside(string $path,string $root): bool {
    return $path===$root || str_starts_with($path,$root.DIRECTORY_SEPARATOR);
}
function copyAssets(string $source,string $target): void {
    if(is_link($source)||!is_dir($source))failInstall('Directorul build trebuie să fie un director real.');
    if(!mkdir($target,0755))failInstall('Nu se poate crea directorul temporar de assets.');
    foreach(new FilesystemIterator($source,FilesystemIterator::SKIP_DOTS) as $entry){
        $name=$entry->getFilename();$dest=$target.'/'.$name;
        if(str_starts_with($name,'.')||$entry->isLink())failInstall('Fișier ascuns sau symlink în build.');
        if($entry->isDir()){copyAssets($entry->getPathname(),$dest);continue;}
        if(!$entry->isFile()||!preg_match('/\.(?:js|mjs|css|json|map|woff2?|ttf|otf|eot|svg|png|jpe?g|gif|webp|ico|avif|wasm|txt)$/iD',$name))
            failInstall('Tip de asset neacceptat: '.$name);
        if(!copy($entry->getPathname(),$dest)||!chmod($dest,0644))failInstall('Copiere asset nereușită.');
    }
}
function removeStage(string $path): void {
    if(is_link($path)||is_file($path)){@unlink($path);return;}
    if(!is_dir($path))return;
    foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry)removeStage($entry->getPathname());
    @rmdir($path);
}
function writeInstallFile(string $path,string $bytes,int $mode=0644): void {
    if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,$mode))failInstall('Nu se poate scrie fișierul de instalare.');
}

$stage=null;$configTmp=null;$target=null;$original=null;$originalMode=0644;$published=[];$configured=false;$configPath=null;$backupMade=null;
try{
    if($argc!==1)failInstall('Utilizare: php scripts/install-cpanel-public.php (fără argumente).');
    $home=realpath((string)getenv('HOME'));
    $base=realpath(dirname(__DIR__));
    if(!$home||!$base||$home==='/')failInstall('HOME sau directorul aplicației nu este valid.');
    $publicHtml=$home.'/public_html';
    if(!is_dir($publicHtml)||is_link($publicHtml)||realpath($publicHtml)!==$publicHtml)
        failInstall('HOME/public_html trebuie să existe și să fie un director real.');
    if(!inside($base,$home)||inside($base,$publicHtml)||inside($publicHtml,$base))
        failInstall('Aplicația trebuie extrasă în afara public_html, de exemplu HOME/apps/buget.');
    if(!is_file($base.'/artisan')||!is_file($base.'/vendor/autoload.php')||!is_file($base.'/public/build/manifest.json'))
        failInstall('Extrage mai întâi pachetul complet verificat (vendor și build incluse).');
    $configPath=$base.'/bootstrap/public-path.php';
    if(file_exists($configPath)||is_link($configPath))failInstall('Aplicația are deja director public configurat. Scriptul este numai pentru o instalare nouă.');

    $target=$publicHtml.'/buget';
    if(is_link($target))failInstall('Directorul buget este un symlink; nu se modifică.');
    if(!is_dir($target)&&!mkdir($target,0755))failInstall('Nu se poate crea public_html/buget.');
    if(realpath($target)!==$target)failInstall('Directorul public nu este cel așteptat.');
    foreach(new FilesystemIterator($target,FilesystemIterator::SKIP_DOTS) as $entry){
        $name=$entry->getFilename();
        if($entry->isLink())failInstall('Directorul public conține un symlink.');
        if($name==='.htaccess'&&$entry->isFile())continue;
        if($name==='.well-known'&&$entry->isDir())continue; // cPanel/AutoSSL, untouched
        if($name==='cgi-bin'&&$entry->isDir()&&(new FilesystemIterator($entry->getPathname(),FilesystemIterator::SKIP_DOTS))->valid()===false)continue;
        failInstall('Directorul public nu este gol ('.$name.'). Nu suprascriem un site existent. Mută numai pagina implicită după verificare.');
    }
    $htaccess=$target.'/.htaccess';
    if(is_file($htaccess)){
        $original=file_get_contents($htaccess);$originalMode=fileperms($htaccess)&0777;
        if($original===false)failInstall('Nu se poate citi .htaccess existent.');
        if(str_contains($original,'# BEGIN Buget Company'))failInstall('Directorul public este deja configurat.');
    }
    $rules=file_get_contents($base.'/public/.htaccess');
    if($rules===false)failInstall('Regulile Apache din pachet lipsesc.');

    // Only public assets and the generated front controller go into the web root.
    $stage=$target.'/.buget-stage-'.bin2hex(random_bytes(8));
    if(!mkdir($stage,0700))failInstall('Nu se poate crea zona temporară.');
    copyAssets($base.'/public/build',$stage.'/build');
    $index=<<<'FRONT'
<?php
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));
$base = __PRIVATE_APP__;
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) { require $maintenance; }
require $base.'/vendor/autoload.php';
$app = require_once $base.'/bootstrap/app.php';
if ($app->publicPath() !== __DIR__) { http_response_code(503); exit('Configurare publică incompletă.'); }
$app->handleRequest(Request::capture());
FRONT;
    writeInstallFile($stage.'/index.php',str_replace('__PRIVATE_APP__',var_export($base,true),$index)."\n");
    writeInstallFile($stage.'/.htaccess',($original!==null?rtrim($original)."\n\n":'')."# BEGIN Buget Company\n".$rules."\n# END Buget Company\n",$originalMode);
    $configTmp=$base.'/bootstrap/.public-path-'.bin2hex(random_bytes(8)).'.tmp';
    writeInstallFile($configTmp,"<?php\nreturn ".var_export($target,true).";\n",0600);

    // Keep an exact copy of cPanel's handler file outside the web root.
    if($original!==null){
        $backup=$base.'/storage/app/cpanel-public-htaccess-original.txt';
        if(file_exists($backup)||is_link($backup))failInstall('Există deja o copie a .htaccess; verifică instalarea.');
        writeInstallFile($backup,$original,0600);$backupMade=$backup;
    }
    if(!rename($stage.'/build',$target.'/build'))failInstall('Publicarea assets a eșuat.');
    $published[]='build';
    if(!rename($stage.'/index.php',$target.'/index.php'))failInstall('Publicarea index.php a eșuat.');
    $published[]='index.php';
    if(!rename($stage.'/.htaccess',$htaccess))failInstall('Publicarea .htaccess a eșuat.');
    $published[]='.htaccess';
    if(!rename($configTmp,$configPath))failInstall('Configurarea Laravel a eșuat.');
    $configured=true;
    echo "Director public configurat: ".$target."\n";
    echo "Aplicație privată: ".$base."\n";
    echo "Continuă cu .env, migrațiile și app:preflight. Nu folosi storage:link.\n";
}catch(Throwable $e){
    // Revert only files published by this invocation, not other website content.
    if($configured&&$configPath)@unlink($configPath);
    if($target)foreach(array_reverse($published) as $name){
        if($name==='.htaccess'&&$original!==null){
            @file_put_contents($target.'/'.$name,$original,LOCK_EX);@chmod($target.'/'.$name,$originalMode);
        }else removeStage($target.'/'.$name);
    }
    if($backupMade)@unlink($backupMade);
    if($stage)removeStage($stage);
    if($configTmp&&is_file($configTmp))@unlink($configTmp);
    fwrite(STDERR,"Instalare oprită: ".$e->getMessage()."\n");
    exit(1);
}finally{
    if($stage)removeStage($stage);
    if($configTmp&&is_file($configTmp))@unlink($configTmp);
}
