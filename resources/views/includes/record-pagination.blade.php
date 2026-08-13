@if ($paginator->hasPages())
<footer class="record-pagination-bar" aria-label="Record table pagination">
    <div class="record-pagination-summary">
        Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }} records
    </div>
    <div class="record-pagination-links">{{ $paginator->onEachSide(2)->links() }}</div>
</footer>
@elseif ($paginator->total())
<footer class="record-pagination-bar is-single-page">
    <div class="record-pagination-summary">Showing {{ $paginator->total() }} {{ $paginator->total() === 1 ? 'record' : 'records' }}</div>
</footer>
@endif
