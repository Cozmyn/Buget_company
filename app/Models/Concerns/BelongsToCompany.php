<?php
namespace App\Models\Concerns;
use App\Support\CompanyContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Eloquent defense in depth. Raw DB queries require explicit tenant constraints. */
trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void {
        static::addGlobalScope('company', static function(Builder $query): void {
            $id=app(CompanyContext::class)->id();
            if ($id===null) { $query->whereRaw('1 = 0'); return; }
            $query->where($query->getModel()->qualifyColumn('company_id'),$id);
        });
        static::creating(static function($model): void {
            $id=app(CompanyContext::class)->requireId();
            if ($model->company_id!==null && (int)$model->company_id!==$id) {
                throw new AuthorizationException('Compania nu poate fi schimbată.');
            }
            $model->company_id=$id;
        });
        static::updating(static function($model): void { $model->assertCompanyOwnership(); });
        static::deleting(static function($model): void { $model->assertCompanyOwnership(); });
    }
    protected function assertCompanyOwnership(): void {
        $id=app(CompanyContext::class)->requireId();
        if ((int)$this->getRawOriginal('company_id')!==$id || (int)$this->company_id!==$id) {
            throw new AuthorizationException('Nu ai acces la această înregistrare.');
        }
    }
}
