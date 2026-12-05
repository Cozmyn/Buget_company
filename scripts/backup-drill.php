<?php
// Dedicated synthetic CI databases and directories only.
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$phase=$argv[1]??'';$root=$argv[2]??'';
if(!$app->environment('testing')||!in_array($phase,['seed','verify'],true)
    ||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='buget_backup_'.($phase==='seed'?'source':'restore')
    ||!is_dir($root)||!str_starts_with(realpath($root),realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR))
    throw new LogicException('Drill permis numai în bazele CI și directoarele temporare dedicate.');
config(['filesystems.disks.private_documents.root'=>realpath($root)]);
$disk=\Illuminate\Support\Facades\Storage::disk('private_documents');
$auth=\Illuminate\Support\Facades\Auth::class;
$context=app(\App\Support\CompanyContext::class);
$fail=static function(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);};
foreach(['a','b'] as $i=>$suffix){
    $email='backup-'.$suffix.'@example.test';$value=123456+$i*100;
    if($phase==='seed'){
        $u=app(\App\Actions\Fortify\CreateNewUser::class)->create(['name'=>'Backup test','company_name'=>'Backup '.$suffix,'statistical_basis'=>'gross','email'=>$email,'password'=>'CI-only-Test-2026!','password_confirmation'=>'CI-only-Test-2026!']);
        $auth::setUser($u);
        $d=\App\Models\Department::create(['name'=>'Test']);
        $c=\App\Models\CostCenter::create(['name'=>'Test','department_id'=>$d->id]);
        $cat=\App\Models\IncomeCategory::where('name','Vânzări servicii')->firstOrFail();
        $path='companies/'.$context->requireId().'/'.\Illuminate\Support\Str::uuid().'.pdf';
        $disk->put($path,'Synthetic backup drill '.$suffix);
        \App\Models\Income::create(['department_id'=>$d->id,'cost_center_id'=>$c->id,'income_category_id'=>$cat->id,'source'=>'manual','date'=>now()->toDateString(),'description'=>'Synthetic backup drill','amount_minor'=>$value,'tax_minor'=>0,'status'=>'finalized','recurring_monthly'=>false,'attachment_path'=>$path]);
    }else{
        $u=\App\Models\User::where('email',$email)->firstOrFail();$auth::setUser($u);
        $fail(\App\Models\Income::count()===1,'Tenant isolation after restore');
        $r=\App\Models\Income::firstOrFail();
        $fail($r->amount_minor===$value,'Restored amount');
        $fail($disk->get($r->attachment_path)==='Synthetic backup drill '.$suffix,'Restored private bytes');
        $p=new \App\Support\Period(now()->year);
        $fail(app(\App\Domain\Income\IncomeStatistics::class)->forPeriod($p)['actual']===$value,'Restored statistical total');
    }
}
$a=app(\App\Domain\Operations\IntegrityAudit::class);
$fail($a->documents()['issues']===0,'Document audit');
$fail($a->documents()['checked']===2,'Document reference count');
$fail($a->finance()['issues']===0,'Financial audit');
echo "Backup drill ".$phase.": 2 companies, exact amounts and private document bytes verified.\n";
