<?php
namespace App\Livewire\Pages;

use App\Domain\Catalogs\CatalogService;
use App\Livewire\Workspace;
use App\Models\Department;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

final class Catalogs extends Workspace
{
    use WithPagination;
    protected const SECTION='nomenclatoare';
    protected const VIEW='livewire.pages.catalogs';
    #[Locked] public string $catalog='expenses';
    #[Locked] public ?int $editingId=null;
    public string $search='';
    public string $status='all';
    public bool $editorOpen=false;
    public array $form=['name'=>'','active'=>true,'parent_id'=>null,'department_id'=>null,'tax_id'=>''];

    public function selectCatalog(string $type): void {
        app(CatalogService::class)->model($type);
        $this->catalog=$type; $this->closeEditor(); $this->search=''; $this->status='all'; $this->resetPage();
    }
    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedStatus(): void {
        $this->validateOnly('status',['status'=>'required|in:all,active,inactive']);
        $this->resetPage();
    }
    public function newRecord(): void {
        Gate::authorize('manage-company');
        $this->closeEditor(); $this->editorOpen=true;
    }
    public function edit(int $id): void {
        Gate::authorize('manage-company');
        $model=app(CatalogService::class)->model($this->catalog);
        $record=$model::query()->find($id);
        abort_unless($record,404);
        Gate::authorize('update',$record);
        $this->resetValidation(); $this->editingId=$id;
        $this->form=['name'=>$record->name,'active'=>(bool)$record->active,'parent_id'=>$record->parent_id,
            'department_id'=>$record->department_id,'tax_id'=>$record->tax_id??''];
        $this->editorOpen=true;
    }
    public function closeEditor(): void {
        $this->editorOpen=false; $this->editingId=null; $this->reset('form'); $this->resetValidation();
    }
    public function save(): void {
        Gate::authorize('manage-company');
        $this->validate([
            'form.name'=>'required|string|max:255','form.active'=>'required|boolean',
            'form.parent_id'=>'nullable|integer|min:1','form.department_id'=>'nullable|integer|min:1',
            'form.tax_id'=>'nullable|string|max:30',
        ]);
        app(CatalogService::class)->save($this->catalog,$this->editingId,$this->form);
        $this->closeEditor();
        $this->dispatch('toast',message:'Înregistrarea a fost salvată.');
    }
    protected function pageData(): array {
        $service=app(CatalogService::class);
        $model=$service->model($this->catalog);
        $categories=in_array($this->catalog,['expenses','incomes'],true);
        $parents=$categories?$model::query()->whereNull('parent_id')->orderBy('name')->get():collect();
        $departments=$this->catalog==='centers'?Department::orderBy('name')->get():collect();
        return [
            'catalogs'=>CatalogService::CATALOGS,'rows'=>$service->rows($this->catalog,mb_substr($this->search,0,100),$this->status)->paginate(25),
            'categories'=>$categories,'parents'=>$parents,'departments'=>$departments,
            'partners'=>in_array($this->catalog,['suppliers','customers'],true),
            'canManage'=>Gate::allows('manage-company'),
        ];
    }
}
