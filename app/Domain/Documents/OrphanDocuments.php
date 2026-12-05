<?php
namespace App\Domain\Documents;

use App\Models\Company;
use Illuminate\Support\Facades\{DB,Storage};

/** Trusted maintenance. Never remove a file still referenced, even by a soft-deleted record. */
final class OrphanDocuments
{
    private function valid(int $company,string $path): bool {
        return preg_match('~\Acompanies/'.$company.'/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(pdf|jpg|jpeg|png|webp)\z~D',$path)===1;
    }
    private function referenced(string $path): bool {
        foreach(['invoice_attachments'=>'path','invoice_payments'=>'attachment_path','expenses'=>'attachment_path','incomes'=>'attachment_path'] as $table=>$field)
            if(DB::table($table)->where($field,$path)->exists()) return true;
        return false;
    }
    public function remove(int $company,string $path,bool $apply=true,?int $olderThan=null): bool {
        if(!$this->valid($company,$path)) return false;
        return DB::transaction(function() use($company,$path,$apply,$olderThan){
            if(!Company::whereKey($company)->lockForUpdate()->exists()) return false;
            $disk=Storage::disk(PrivateDocuments::DISK);
            if(!$disk->exists($path)||($olderThan!==null&&$disk->lastModified($path)>$olderThan)||$this->referenced($path)) return false;
            if($apply) return $disk->delete($path);
            return true;
        });
    }
    public function afterCommit(int $company,?string $path): void {
        if($path===null) return;
        DB::afterCommit(function()use($company,$path){
            try {$this->remove($company,$path);} catch(\Throwable $e){report($e);}
        });
    }
    public function sweep(bool $apply=false,int $hours=24): int {
        $cutoff=now()->subHours(max(24,$hours))->timestamp;$count=0;
        Company::query()->select('id')->chunkById(100,function($companies)use($apply,$cutoff,&$count){
            foreach($companies as $company) foreach(Storage::disk(PrivateDocuments::DISK)->files('companies/'.$company->id) as $path)
                if($this->remove((int)$company->id,$path,$apply,$cutoff)) ++$count;
        });
        return $count;
    }
}
