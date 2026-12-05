<?php
namespace App\Models;
final class Supplier extends CompanyRecord
{
    protected $fillable=['name','tax_id','active'];
}
