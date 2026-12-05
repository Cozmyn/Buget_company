<?php
namespace App\Models;
final class AuditLog extends CompanyRecord
{
    protected $fillable=['user_id','entity','entity_id','event','field','old_value','new_value'];
    protected static function booted(): void {
        static::updating(static function(){ throw new \LogicException('Istoricul este imuabil.'); });
        static::deleting(static function(){ throw new \LogicException('Istoricul este imuabil.'); });
    }
}
