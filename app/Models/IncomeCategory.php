<?php
namespace App\Models;
final class IncomeCategory extends CompanyRecord
{
    protected $fillable=['name','parent_id','active'];
}
