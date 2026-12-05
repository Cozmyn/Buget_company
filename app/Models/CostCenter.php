<?php
namespace App\Models;
final class CostCenter extends CompanyRecord
{
    protected $fillable=['name','department_id','active'];
}
