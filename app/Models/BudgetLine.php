<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class BudgetLine extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['budget_year_id','month','department_id','cost_center_id','expense_category_id','income_category_id','amount_minor'];
    protected function casts(): array { return [...parent::casts(),'amount_minor'=>'integer']; }
    protected static function booted(): void {
        static::forceDeleting(static function(){ throw new \LogicException('Ștergerea fizică nu este permisă.'); });
        static::saving(static function(self $record): void {
        \App\Support\MinorMoney::total($record->getAttributes()['amount_minor']??null);
        if ((($record->expense_category_id===null)===($record->income_category_id===null))) throw new \InvalidArgumentException('Alege exact o categorie de venit sau de cheltuială.');
        if ((int)$record->month<1 || (int)$record->month>12) throw new \InvalidArgumentException('Lună invalidă.');
        });
    }
}
