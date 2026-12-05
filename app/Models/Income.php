<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class Income extends CompanyRecord
{
    use SoftDeletes;
    protected $attributes=['document_type'=>'normal'];
    protected $fillable=['document_type','original_income_id','recurrence_source_id','recurrence_month','department_id','cost_center_id','income_category_id','customer_id','source','invoice_number','date','received_date','description','amount_minor','tax_minor','status','recurring_monthly','attachment_path'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer','tax_minor'=>'integer','date'=>'date','received_date'=>'date','recurring_monthly'=>'boolean','recurrence_month'=>'date']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            if($record->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$record);
        });
        static::saving(static function(self $record): void {
            if($record->received_date&&(!$record->exists||$record->isDirty(['date','received_date'])))
                \App\Domain\Income\IncomeReceiptDate::validate($record->date->toDateString(),$record->received_date->toDateString());
            app(\App\Domain\Documents\PrivateDocuments::class)->validatePath($record->attachment_path);
            \App\Domain\Finance\DocumentType::from($record->document_type);
            \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
            \App\Support\MinorMoney::total($record->getAttributes()['tax_minor']??0);
            if(($record->tax_minor??0)>$record->amount_minor) throw new \InvalidArgumentException('TVA depășește totalul brut.');
        });
    }
}
