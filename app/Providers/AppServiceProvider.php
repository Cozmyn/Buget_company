<?php
namespace App\Providers;
use App\Models\{BudgetYear,BudgetLine,BudgetMonthLock,Department,CostCenter,IncomeCategory,ExpenseCategory,Supplier,Customer,Invoice,InvoiceLine,InvoiceLineAllocation,Income,Expense,InvoicePayment,InvoiceAttachment,User};
use App\Observers\BusinessAuditObserver;
use App\Policies\CompanyRecordPolicy;
use App\Support\CompanyContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->scoped(\App\Domain\Finance\CompanyFinanceRules::class);
    }
    public function boot(): void {
        \Illuminate\Support\Facades\RateLimiter::for('financial-exports',function(\Illuminate\Http\Request $request){
            $company=app(CompanyContext::class)->requireId();
            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1,(int)config('exports.user_per_minute',6)))->by('user:'.$request->user()->id),
                \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1,(int)config('exports.company_per_minute',15)))->by('company:'.$company),
            ];
        });
        \Livewire\Livewire::addPersistentMiddleware([\App\Http\Middleware\RequireCompany::class]);
        Gate::define('manage-company',fn(User $user)=>$user->id===auth()->id() && app(CompanyContext::class)->isAdmin());
        Gate::define('manage-budget',fn(User $user)=>$user->id===auth()->id() && app(CompanyContext::class)->isAdmin());
        Gate::define('record-finance',fn(User $user)=>$user->id===auth()->id() && app(CompanyContext::class)->id()!==null);
        foreach([BudgetYear::class,BudgetLine::class,BudgetMonthLock::class,Department::class,CostCenter::class,IncomeCategory::class,ExpenseCategory::class,Supplier::class,Customer::class,Invoice::class,InvoiceLine::class,InvoiceLineAllocation::class,Income::class,Expense::class,InvoicePayment::class,InvoiceAttachment::class] as $model) {
            $model::observe(BusinessAuditObserver::class);
            Gate::policy($model,in_array($model,[Invoice::class,InvoiceLine::class,InvoiceLineAllocation::class,Income::class,Expense::class,InvoicePayment::class,InvoiceAttachment::class],true)?\App\Policies\FinancialRecordPolicy::class:CompanyRecordPolicy::class);
        }
    }
}
