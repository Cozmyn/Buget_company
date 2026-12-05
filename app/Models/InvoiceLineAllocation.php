<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class InvoiceLineAllocation extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['invoice_line_id','year','month','amount_minor'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer']; }
    protected static function booted(): void {
        static::forceDeleting(static function(){ throw new \LogicException('Ștergerea fizică nu este permisă.'); });
        static::saving(static function(self $record): void {
        \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
        new \App\Support\Period((int)$record->year,(int)$record->month);
        });
    }
}
