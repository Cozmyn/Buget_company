<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class InvoiceLineAllocation extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['invoice_line_id','year','month','amount_minor','net_amount_minor'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer','net_amount_minor'=>'integer']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            $invoice=Invoice::find(InvoiceLine::withTrashed()->find($record->invoice_line_id)?->invoice_id);
            if(!$invoice||$invoice->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$invoice);
        });
        static::saving(static function(self $record): void {
        \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
        if(!array_key_exists('net_amount_minor',$record->getAttributes())){
            $line=InvoiceLine::findOrFail($record->invoice_line_id);
            if($line->tax_minor!==0) throw new \LogicException('Alocările cu TVA trebuie să includă suma netă.');
            $record->net_amount_minor=$record->amount_minor;
        }
        \App\Support\MinorMoney::total($record->getAttributes()['net_amount_minor']);
        if($record->net_amount_minor>$record->amount_minor) throw new \InvalidArgumentException('Alocarea netă depășește alocarea brută.');
        new \App\Support\Period((int)$record->year,(int)$record->month);
        });
    }
}
