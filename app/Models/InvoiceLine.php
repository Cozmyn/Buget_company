<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class InvoiceLine extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['invoice_id','description','expense_category_id','department_id','cost_center_id','quantity','vat_basis_points','unit_price_minor','subtotal_minor','tax_minor','total_minor'];
    protected function casts(): array { return [...parent::casts(),'vat_basis_points'=>'integer','unit_price_minor'=>'integer','subtotal_minor'=>'integer','tax_minor'=>'integer','total_minor'=>'integer']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            $invoice=Invoice::find($record->invoice_id);
            if(!$invoice||$invoice->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$invoice);
        });
        static::saving(static function(self $record): void {
        \App\Support\MinorMoney::total($record->getAttributes()['unit_price_minor']??null);
        \App\Support\MinorMoney::total($record->getAttributes()['subtotal_minor']??null);
        \App\Support\MinorMoney::total($record->getAttributes()['tax_minor']??null);
        \App\Support\MinorMoney::total($record->getAttributes()['total_minor']??null);
        if ($record->subtotal_minor!==$record->total_minor-$record->tax_minor) throw new \InvalidArgumentException('Totalul liniei nu corespunde subtotalului și TVA.');
        });
    }
}
