<?php
use App\Domain\Documents\OrphanDocuments;
use Illuminate\Support\Facades\Artisan;

Artisan::command('documents:prune-orphans {--apply : Șterge efectiv fișierele nereferențiate} {--hours=24 : Vechime minimă în ore (cel puțin 24)}',function(){
    $count=app(OrphanDocuments::class)->sweep((bool)$this->option('apply'),max(24,(int)$this->option('hours')));
    $this->info(($this->option('apply')?'Fișiere eliminate: ':'Simulare, fișiere orfane eligibile: ').$count);
})->purpose('Curăță documentele private fără referințe, fără a afecta istoricul.');


Artisan::command('app:preflight {--production : Verifică și configurația de producție}',function(){
    $checks=app(\App\Domain\Operations\ProductionReadiness::class)->checks((bool)$this->option('production')||app()->environment('production'));
    $this->table(['Verificare','Rezultat','Detalii'],array_map(fn($c)=>[$c['name'],$c['ok']?'OK':'EROARE',$c['detail']],$checks));
    $this->warn('CLI nu verifică limitele PHP-FPM, SMTP real, HTTPS public sau document root configurat în cPanel.');
    return count(array_filter($checks,fn($c)=>!$c['ok']))?1:0;
})->purpose('Verifică instalarea, fără afișarea secretelor.');

Artisan::command('documents:audit',function(){
    $r=app(\App\Domain\Operations\IntegrityAudit::class)->documents();
    $this->info('Referințe verificate: '.$r['checked'].'; probleme: '.$r['issues']);
    if($r['examples'])$this->table(['Tip','Tabel','ID','Companie'],array_map('array_values',$r['examples']));
    return $r['issues']?1:0;
})->purpose('Verifică referințele către fișiere private, inclusiv istoricul; nu repară și nu șterge.');

Artisan::command('finance:audit',function(){
    $r=app(\App\Domain\Operations\IntegrityAudit::class)->finance();
    $this->info('Înregistrări verificate: '.$r['checked'].'; probleme: '.$r['issues']);
    if($r['examples'])$this->table(['Tip','Tabel','ID','Companie'],array_map('array_values',$r['examples']));
    return $r['issues']?1:0;
})->purpose('Verifică datele de încasare, totalurile facturilor și alocările brute/nete, fără a scrie.');

Artisan::command('company:create-admin',function(){
    if(!$this->input->isInteractive()){$this->error('Comanda necesită terminal interactiv. Nu transmite parole ca argumente.');return 1;}
    $company=$this->ask('Denumire companie');$name=$this->ask('Nume administrator');
    $email=$this->ask('E-mail');$basis=$this->choice('Baza statistică TVA (gross = inclusiv TVA, net = fără TVA)',['gross','net']);
    $password=$this->secret('Parolă (minimum 12 caractere)');$confirmation=$this->secret('Confirmă parola');
    if(!$this->confirm('Creezi o companie NOUĂ cu baza '.$basis.'?',false))return 1;
    try{
        $u=app(\App\Actions\Fortify\CreateNewUser::class)->create(['name'=>$name,'company_name'=>$company,'statistical_basis'=>$basis,'email'=>$email,'password'=>$password,'password_confirmation'=>$confirmation]);
    }catch(\Illuminate\Validation\ValidationException $e){foreach($e->errors() as $messages)foreach($messages as $m)$this->error($m);return 1;}
    $this->info('Administrator creat: ID '.$u->id.'. Conectează-te prin HTTPS.');return 0;
})->purpose('Creează o companie și primul administrator fără înregistrare publică.');
