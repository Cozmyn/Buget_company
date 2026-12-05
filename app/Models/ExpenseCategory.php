<?php
namespace App\Models;
final class ExpenseCategory extends CompanyRecord
{
    protected $fillable=['name','parent_id','active'];
}
