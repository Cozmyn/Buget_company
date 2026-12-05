@props(['paginator'])
@if($paginator->total()>0)
    <nav class="list-pagination" aria-label="Paginare">
        <p>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} din {{ $paginator->total() }}</p>
        <div class="pagination-actions">
            <button type="button" class="secondary-button" wire:click="previousPage" @disabled($paginator->onFirstPage()) aria-label="Pagina anterioară"><x-icon name="chevron-left"/></button>
            <span>Pagina {{ $paginator->currentPage() }} din {{ $paginator->lastPage() }}</span>
            <button type="button" class="secondary-button" wire:click="nextPage" @disabled(!$paginator->hasMorePages()) aria-label="Pagina următoare"><x-icon name="chevron-right"/></button>
        </div>
    </nav>
@endif
