<?php
namespace App\Models;
final class Customer extends CompanyRecord
{
    protected $fillable=['name','tax_id','active'];
    protected function casts(): array { return [...parent::casts(),'active'=>'boolean']; }
}
