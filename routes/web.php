<?php
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\RequireCompany;
use App\Livewire\Pages\{Dashboard, BudgetGrid, IncomeList, InvoiceList, Reports, Catalogs, Settings};
Route::redirect('/', '/panou-general');
Route::middleware(['auth',RequireCompany::class])->group(function () {
    Route::get('/documente/{type}/{id}', \App\Http\Controllers\PrivateDocumentController::class)
        ->whereIn('type',['venit','cheltuiala','plata','factura'])->whereNumber('id')->name('documents.download');
    Route::get('/panou-general', Dashboard::class)->name('workspace.panou-general');
    Route::get('/buget', BudgetGrid::class)->name('workspace.buget');
    Route::get('/venituri', IncomeList::class)->name('workspace.venituri');
    Route::get('/cheltuieli', InvoiceList::class)->name('workspace.cheltuieli');
    Route::get('/rapoarte/export/{format}', \App\Http\Controllers\ReportExportController::class)->whereIn('format',['xlsx','pdf','csv'])->middleware('throttle:financial-exports')->name('reports.export');
    Route::get('/rapoarte', Reports::class)->name('workspace.rapoarte');
    Route::get('/nomenclatoare', Catalogs::class)->name('workspace.nomenclatoare');
    Route::get('/setari', Settings::class)->name('workspace.setari');
});
