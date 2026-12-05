<?php
namespace App\Domain\Finance;

use App\Domain\Documents\PrivateDocuments;
use App\Models\{Company,CompanyRecord,Department,CostCenter,IncomeCategory,ExpenseCategory};
use App\Support\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Gate,Storage};
use Illuminate\Validation\ValidationException;

/** Shared, fail-closed boundary for all interactive financial writes. */
abstract class FinancialWriteService
{
    abstract protected function errorKey(): string;

    final protected function fail(string $message): never {
        throw ValidationException::withMessages([$this->errorKey()=>$message]);
    }

    final protected function transaction(callable $fn): mixed {
        Gate::authorize('record-finance');
        $company=app(CompanyContext::class)->requireId();
        $paths=[];
        try {
            return DB::transaction(function()use($fn,$company,&$paths){
                Company::whereKey($company)->lockForUpdate()->firstOrFail();
                Gate::authorize('record-finance');
                abort_unless(app(CompanyContext::class)->requireId()===$company,403);
                app(CompanyFinanceRules::class)->forget($company);
                return $fn($paths);
            });
        }catch(\Throwable $e){
            // Only paths allocated by this write are removed; existing documents
            // are retired through OrphanDocuments::afterCommit, never on rollback.
            foreach($paths as $path){
                try{Storage::disk(PrivateDocuments::DISK)->delete($path);}
                catch(\Throwable $cleanup){report($cleanup);}
            }
            throw $e;
        }
    }

    final protected function store(?UploadedFile $file,array &$paths): ?string {
        if(!$file)return null;
        $path=app(PrivateDocuments::class)->store($file);
        $paths[]=$path;
        return $path;
    }

    /** @template T of CompanyRecord @param class-string<T> $model @return T */
    final protected function scopedRecord(string $model,int $id): CompanyRecord {
        if(!is_subclass_of($model,CompanyRecord::class))throw new \LogicException('Model financiar invalid.');
        $record=$model::find($id);
        abort_unless($record,404);
        Gate::authorize('update',$record);
        return $record;
    }

    final protected function activeDimensions(array $data,string $kind): array {
        [$model,$key]=match($kind){
            'income'=>[IncomeCategory::class,'income_category_id'],
            'expense'=>[ExpenseCategory::class,'expense_category_id'],
            default=>throw new \LogicException('Tip categorie invalid.'),
        };
        $d=Department::where('active',true)->find($data['department_id']??null);
        $c=CostCenter::where('active',true)->where('department_id',$d?->id)->find($data['cost_center_id']??null);
        $cat=$model::where('active',true)->find($data[$key]??null);
        if(!$d||!$c||!$cat||$model::where('parent_id',$cat->id)->exists()||($cat->parent_id&&!$model::where('active',true)->whereKey($cat->parent_id)->exists()))
            $this->fail('Selectează o categorie finală și dimensiuni active din companie.');
        return ['department_id'=>$d->id,'cost_center_id'=>$c->id,$key=>$cat->id];
    }
}
