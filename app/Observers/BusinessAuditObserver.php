<?php
namespace App\Observers;
use App\Domain\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;
final class BusinessAuditObserver
{
    /** Audit dates according to their business meaning rather than DB timestamp formatting. */
    private function normalized(Model $model,array $values): array {
        foreach($values as $field=>$value){
            $cast=$model->getCasts()[$field]??null;
            if($cast==='date'&&is_string($value)&&preg_match('/\A\d{4}-\d{2}-\d{2}(?:[ T].*)?\z/',$value))$values[$field]=substr($value,0,10);
        }
        return $values;
    }
    public function created(Model $model): void {
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'created',[],$this->normalized($model,$model->getAttributes()));
    }
    public function updated(Model $model): void {
        $changes=$model->getChanges();
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'updated',$this->normalized($model,array_intersect_key($model->getRawOriginal(),$changes)),$this->normalized($model,$changes));
    }
    public function deleted(Model $model): void {
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'deleted',[],['deleted_at'=>$model->getAttributes()['deleted_at']??now()->toDateTimeString()]);
    }
}
