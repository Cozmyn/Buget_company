<?php
namespace App\Models;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
abstract class CompanyRecord extends Model
{
    use BelongsToCompany, \Illuminate\Database\Eloquent\Factories\HasFactory;
    protected $guarded=['id','company_id'];
    protected function casts(): array { return ['company_id'=>'integer']; }
}
