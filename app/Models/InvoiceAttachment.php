<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class InvoiceAttachment extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['invoice_id','path','original_name','mime_type','size_bytes'];
    protected function casts(): array { return [...parent::casts(),'size_bytes'=>'integer']; }
    protected static function booted(): void {
        static::forceDeleting(static function(self $record): void {
            $invoice=Invoice::find($record->invoice_id);
            if(!$invoice||$invoice->status!=='draft') throw new \LogicException('Ștergerea fizică este permisă numai în draft.');
            \Illuminate\Support\Facades\Gate::authorize('update',$invoice);
        });
        static::saving(static function(self $record): void {
            app(\App\Domain\Documents\PrivateDocuments::class)->validatePath($record->path);
            \App\Support\MinorMoney::total($record->getAttributes()['size_bytes']??null);

        });
    }
}
