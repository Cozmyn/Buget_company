<?php
namespace App\Models;

final class BudgetMonthLock extends CompanyRecord
{
    protected $fillable=['budget_year_id','month','closed'];
    protected function casts(): array { return [...parent::casts(),'closed'=>'boolean','month'=>'integer']; }
    protected static function booted(): void {
        static::saving(static function(self $record): void {
            if ((int)$record->month<1 || (int)$record->month>12) throw new \InvalidArgumentException('Lună invalidă.');
        });
    }
}
