<?php
use App\Livewire\Workspace;
use Illuminate\Support\Facades\Route;
Route::redirect('/', '/panou-general');
Route::middleware('auth')->group(function () {
    Route::get('/{section}', Workspace::class)
        ->whereIn('section', array_keys(Workspace::SECTIONS))->name('workspace');
});
