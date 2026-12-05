<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class Company extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;
    protected $attributes=['statistical_basis'=>'gross'];
    protected static function booted(): void {
        static::saved(function(self $company): void {
            if($company->wasRecentlyCreated||$company->wasChanged(['statistical_basis','income_recognition']))
                app(\App\Domain\Finance\CompanyFinanceRules::class)->forget((int)$company->id);
        });
    }
    protected $fillable=['name','tax_id','address','income_recognition','statistical_basis'];
}
