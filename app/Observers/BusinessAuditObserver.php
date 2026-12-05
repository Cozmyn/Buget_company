<?php
namespace App\Observers;
use App\Domain\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;
final class BusinessAuditObserver
{
    public function created(Model $model): void {
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'created',[],$model->getAttributes());
    }
    public function updated(Model $model): void {
        $changes=$model->getChanges();
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'updated',array_intersect_key($model->getRawOriginal(),$changes),$changes);
    }
    public function deleted(Model $model): void {
        app(AuditTrail::class)->record($model->getTable(),(int)$model->getKey(),'deleted',[],['deleted_at'=>$model->getAttributes()['deleted_at']??now()->toDateTimeString()]);
    }
}
