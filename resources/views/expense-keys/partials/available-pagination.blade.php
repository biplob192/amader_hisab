@if ($expenses->hasPages())
    <div class="expense-key-pagination">
        <span>Showing {{ $expenses->firstItem() }}–{{ $expenses->lastItem() }} of {{ $expenses->total() }}</span>
        <div>
            <a class="page-control {{ $expenses->onFirstPage() ? 'disabled' : '' }}" href="{{ $expenses->previousPageUrl() ?: '#' }}" @if ($expenses->onFirstPage()) aria-disabled="true" tabindex="-1" @endif data-available-page>Previous</a>
            <a class="page-control {{ $expenses->hasMorePages() ? '' : 'disabled' }}" href="{{ $expenses->nextPageUrl() ?: '#' }}" @unless ($expenses->hasMorePages()) aria-disabled="true" tabindex="-1" @endunless data-available-page>Next</a>
        </div>
    </div>
@else
    <div class="expense-key-pagination"><span>{{ $expenses->total() }} {{ \Illuminate\Support\Str::plural('available expense', $expenses->total()) }}</span></div>
@endif
