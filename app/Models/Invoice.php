<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class Invoice extends CompanyRecord
{
    use SoftDeletes;
    protected $attributes=['document_type'=>'normal','exchange_rate_micros'=>1000000];
    protected $fillable=['document_type','exchange_rate_micros','original_invoice_id','supplier_id','supplier_tax_id','number','invoice_date','due_date','currency','subtotal_minor','tax_minor','total_minor','status'];
    protected function casts(): array { return [...parent::casts(),'exchange_rate_micros'=>'integer','subtotal_minor'=>'integer','tax_minor'=>'integer','total_minor'=>'integer','invoice_date'=>'date','due_date'=>'date']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            if($record->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$record);
        });
        static::saving(static function(self $record): void {
            \App\Domain\Finance\DocumentType::from($record->document_type);
        \App\Support\MinorMoney::total($record->getAttributes()['subtotal_minor']??null);
        \App\Support\MinorMoney::total($record->getAttributes()['tax_minor']??null);
        \App\Support\MinorMoney::total($record->getAttributes()['total_minor']??null);
        if (!in_array($record->status,['draft','finalized','partially_paid','paid','fully_credited','cancelled'],true)) throw new \InvalidArgumentException('Stare factură invalidă.');
        \App\Domain\Expenses\InvoiceMath::validateRate($record->currency,$record->exchange_rate_micros);
        if ($record->subtotal_minor!==$record->total_minor-$record->tax_minor) throw new \InvalidArgumentException('Totalul facturii nu corespunde subtotalului și TVA.');
        });
    }
}
