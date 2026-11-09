@if ($paginator->hasPages())
    <style>
        .inventory-pagination { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; margin-top:16px; font-size:.875rem; }
        .inventory-pagination-actions { display:flex; flex-wrap:wrap; gap:8px; }
        .inventory-pagination-actions button:disabled { opacity:.55; cursor:not-allowed; }
    </style>
    <nav class="inventory-pagination" aria-label="{{ $label }}" wire:key="inventory-pagination-{{ $paginator->getPageName() }}">
        <span role="status">Trang {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        <div class="inventory-pagination-actions">
            <button type="button" class="inventory-alert-link" @disabled($paginator->onFirstPage())
                wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">
                Trang trước
            </button>
            <button type="button" class="inventory-alert-link" @disabled(! $paginator->hasMorePages())
                wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">
                Trang sau
            </button>
        </div>
    </nav>
@endif
