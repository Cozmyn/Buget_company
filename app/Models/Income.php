<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class Income extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['department_id','cost_center_id','income_category_id','customer_id','source','invoice_number','date','received_date','year','month','description','amount_minor','tax_minor','status','recurring_monthly','attachment_path'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer','tax_minor'=>'integer','date'=>'date','received_date'=>'date','recurring_monthly'=>'boolean']; }
    protected static function booted(): void {
        static::forceDeleting(static function(){ throw new \LogicException('Ștergerea fizică nu este permisă.'); });
        static::saving(static function(self $record): void {
            \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
            \App\Support\MinorMoney::total($record->getAttributes()['tax_minor']??0);
            if (($record->year===null)!==($record->month===null)) throw new \InvalidArgumentException('Perioada venitului este incompletă.');
            if ($record->year!==null) new \App\Support\Period((int)$record->year,(int)$record->month);
        });
    }
}
