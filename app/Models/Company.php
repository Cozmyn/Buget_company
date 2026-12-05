<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class Company extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;
    protected $attributes=['statistical_basis'=>'gross'];
    protected $fillable=['name','tax_id','address','income_recognition','statistical_basis'];
}
