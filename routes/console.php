<?php
use App\Domain\Documents\OrphanDocuments;
use Illuminate\Support\Facades\Artisan;

Artisan::command('documents:prune-orphans {--apply : Șterge efectiv fișierele nereferențiate} {--hours=24 : Vechime minimă în ore (cel puțin 24)}',function(){
    $count=app(OrphanDocuments::class)->sweep((bool)$this->option('apply'),max(24,(int)$this->option('hours')));
    $this->info(($this->option('apply')?'Fișiere eliminate: ':'Simulare, fișiere orfane eligibile: ').$count);
})->purpose('Curăță documentele private fără referințe, fără a afecta istoricul.');
