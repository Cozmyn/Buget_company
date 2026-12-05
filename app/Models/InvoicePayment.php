<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class InvoicePayment extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['invoice_id','date','amount_minor','method','account','note','attachment_path'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer','date'=>'date']; }
    protected static function booted(): void {
        static::forceDeleting(static function(){ throw new \LogicException('Ștergerea fizică nu este permisă.'); });
        static::saving(static function(self $record): void {
            app(\App\Domain\Documents\PrivateDocuments::class)->validatePath($record->attachment_path);
            \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);

        });
    }
}
