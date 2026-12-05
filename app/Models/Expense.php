<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class Expense extends CompanyRecord
{
    use SoftDeletes;
    protected $attributes=['document_type'=>'normal'];
    protected $fillable=['document_type','original_expense_id','department_id','cost_center_id','expense_category_id','supplier_id','date','year','month','description','amount_minor','tax_minor','status','attachment_path'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer','tax_minor'=>'integer','date'=>'date']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            if($record->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$record);
        });
        static::saving(static function(self $record): void {
            app(\App\Domain\Documents\PrivateDocuments::class)->validatePath($record->attachment_path);
            \App\Domain\Finance\DocumentType::from($record->document_type);
            \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
            \App\Support\MinorMoney::total($record->getAttributes()['tax_minor']??0);
            if(($record->tax_minor??0)>$record->amount_minor) throw new \InvalidArgumentException('TVA depășește totalul brut.');
            new \App\Support\Period((int)$record->year,(int)$record->month);
        });
    }
}
