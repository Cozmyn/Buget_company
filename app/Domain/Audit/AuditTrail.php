<?php
namespace App\Domain\Audit;
use App\Models\AuditLog;
use App\Support\CompanyContext;
use Illuminate\Support\Facades\Auth;
final class AuditTrail
{
    public function record(string $entity,int $id,string $event,array $before,array $after): void {
        app(CompanyContext::class)->requireId();
        foreach(array_unique([...array_keys($before),...array_keys($after)]) as $field) {
            if(in_array($field,['id','company_id','created_at','updated_at','password','remember_token','attachment_path','path'],true)) continue;
            $old=$before[$field]??null; $new=$after[$field]??null;
            if($old===$new) continue;
            AuditLog::create(['user_id'=>Auth::id(),'entity'=>$entity,'entity_id'=>$id,'event'=>$event,'field'=>$field,
                'old_value'=>$this->value($old),'new_value'=>$this->value($new)]);
        }
    }
    private function value(mixed $value): ?string {
        if($value===null) return null;
        return is_scalar($value)?(is_bool($value)?($value?'1':'0'):(string)$value):json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
}
