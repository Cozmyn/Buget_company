<?php
namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
final class BudgetYear extends CompanyRecord
{
    use SoftDeletes;
    protected $fillable=['year'];
    protected static function booted(): void {
        static::forceDeleting(static function(){ throw new \LogicException('Ștergerea fizică nu este permisă.'); });
        static::saving(static function(self $record): void {
        new \App\Support\Period((int)$record->year,null);
        });
    }
}
