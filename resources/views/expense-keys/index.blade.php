@extends('layouts.authenticated')
@section('title', 'Expense Keys')
@section('page-content')
    <header class="dashboard-header">
        <div><span class="eyebrow login-eyebrow">FAMILY FINANCES</span><h1>Expense Keys</h1><p>Manage the keys available for household expenses.</p></div>
        <a class="primary-action" href="{{ route('expense-keys.create') }}"><span aria-hidden="true">&#43;</span> Add expense key</a>
    </header>
    @if (session('status'))<div hidden data-swal-toast="success">{{ session('status') }}</div>@endif
    <section class="expense-filter-card">
        <form method="GET" action="{{ route('expense-keys.index') }}" class="expense-filter-form">
            <div class="expense-search-field"><label for="expense-key-search">Search</label><input id="expense-key-search" class="text-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Expense key name"></div>
            <div class="form-field"><label for="expense-key-status-filter">Status</label><select id="expense-key-status-filter" class="text-input" name="status"><option value="">All statuses</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select></div>
            <div class="form-field"><label for="expense-key-total-min">Minimum total expense</label><input id="expense-key-total-min" class="text-input" type="number" min="0" step="0.01" name="total_min" value="{{ $filters['total_min'] ?? '' }}" placeholder="৳ 0.00"></div>
            <div class="form-field"><label for="expense-key-per-page">Records per page</label><select id="expense-key-per-page" class="text-input" name="per_page"><option value="5" @selected($perPage === 5)>5</option><option value="10" @selected($perPage === 10)>10</option><option value="25" @selected($perPage === 25)>25</option><option value="50" @selected($perPage === 50)>50</option></select></div>
            <div class="filter-actions"><button class="primary-action" type="submit">Apply Filters</button><button class="advanced-filter-trigger" type="button" data-open-expense-filters aria-haspopup="dialog" aria-controls="expense-advanced-filters">Advanced Filter</button><button class="clear-filters reset-filter-button" type="button" data-reset-expense-filters data-reset-url="{{ route('expense-keys.index') }}">Reset Filters</button></div>
            <dialog class="expense-filter-drawer" id="expense-advanced-filters" aria-labelledby="expense-key-filter-title">
                <div class="expense-filter-drawer-content">
                    <header class="expense-filter-drawer-header"><div><span class="eyebrow login-eyebrow">REFINE RESULTS</span><h2 id="expense-key-filter-title">Advanced filters</h2><p>Combine these with the filters on the expense keys page.</p></div><button class="expense-filter-close" type="button" data-close-expense-filters aria-label="Close advanced filters">&times;</button></header>
                    <div class="expense-filter-drawer-fields">
                        <div class="form-field"><label for="expense-key-created-from">Created from</label><input id="expense-key-created-from" class="text-input" type="date" name="created_from" value="{{ $filters['created_from'] ?? '' }}"></div>
                        <div class="form-field"><label for="expense-key-created-to">Created to</label><input id="expense-key-created-to" class="text-input" type="date" name="created_to" value="{{ $filters['created_to'] ?? '' }}"></div>
                    </div>
                    <footer class="expense-filter-drawer-actions"><button class="clear-filters reset-filter-button" type="button" data-reset-expense-filters data-reset-url="{{ route('expense-keys.index') }}">Reset Filters</button><button class="primary-action" type="submit">Apply Filters</button></footer>
                </div>
            </dialog>
        </form>
    </section>
    <section class="activity-card expense-table-card">
        <div class="activity-heading"><div><h2>All expense keys</h2><p>{{ $expenseKeys->total() }} {{ \Illuminate\Support\Str::plural('key', $expenseKeys->total()) }}</p></div></div>
        @if ($expenseKeys->isEmpty())
            <div class="empty-state"><div class="empty-icon" aria-hidden="true">&#128273;</div><strong>{{ $hasFilters ? 'No matching expense keys' : 'No expense keys yet' }}</strong><p>{{ $hasFilters ? 'Try changing or clearing your filters.' : 'Add an expense key to get started.' }}</p>@if ($hasFilters)<a class="add-transaction" href="{{ route('expense-keys.index') }}">Clear filters</a>@else<a class="add-transaction" href="{{ route('expense-keys.create') }}">Add expense key</a>@endif</div>
        @else
            <div class="table-scroll"><table class="expense-table"><thead><tr><th>NAME</th><th>STATUS</th><th class="align-right">TOTAL EXPENSE</th><th></th></tr></thead><tbody>
                @foreach ($expenseKeys as $expenseKey)
                    <tr>
                        <td><strong><a class="expense-description-link" href="{{ route('expense-keys.show', $expenseKey) }}">{{ $expenseKey->name }}</a></strong></td>
                        <td>
                            <form class="expense-key-status-form" method="POST" action="{{ route('expense-keys.status', $expenseKey) }}" data-expense-key-status-form>
                                @csrf
                                <label class="toggle-switch-label" for="expense-key-status-{{ $expenseKey->id }}">
                                    <span class="visually-hidden">{{ $expenseKey->name }} status</span>
                                    <input class="toggle-switch-input" id="expense-key-status-{{ $expenseKey->id }}" name="status" type="checkbox" value="1" role="switch" @checked($expenseKey->status)>
                                    <span class="toggle-switch-track" aria-hidden="true"><span></span></span>
                                </label>
                                <span class="dashboard-option-status expense-key-status-label" data-status-label @if (! $expenseKey->status) style="background:#f1f2f1;color:#788178" @endif>{{ $expenseKey->status ? 'Active' : 'Inactive' }}</span>
                            </form>
                        </td>
                        <td class="align-right"><strong>৳ {{ number_format((float) ($expenseKey->expenses_sum_amount ?? 0), 2) }}</strong></td>
                        <td class="expense-actions"><a class="edit-expense-link" href="{{ route('expense-keys.edit', $expenseKey) }}" aria-label="Edit {{ $expenseKey->name }}">Edit</a><form method="POST" action="{{ route('expense-keys.destroy', $expenseKey) }}" data-swal-confirm="Delete expense key" data-swal-title="Delete this expense key?" data-swal-text="This expense key will be permanently deleted." data-swal-icon="warning">@csrf @method('DELETE')<button class="delete-button" type="submit" aria-label="Delete {{ $expenseKey->name }}">&#215;</button></form></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            @php
                $startPage = max(1, $expenseKeys->currentPage() - 2);
                $endPage = min($expenseKeys->lastPage(), $expenseKeys->currentPage() + 2);
            @endphp
            <div class="pagination-wrap">
                <span class="pagination-summary">Showing {{ $expenseKeys->firstItem() }}–{{ $expenseKeys->lastItem() }} of {{ $expenseKeys->total() }}</span>
                <nav class="simple-pagination" aria-label="Expense key pages">
                    <a class="page-control {{ $expenseKeys->onFirstPage() ? 'disabled' : '' }}" href="{{ $expenseKeys->previousPageUrl() ?: '#' }}" @if ($expenseKeys->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>&#8592; <span>Previous</span></a>
                    @if ($startPage > 1)<a class="page-number" href="{{ $expenseKeys->url(1) }}">1</a>@if ($startPage > 2)<span class="page-ellipsis">&#8230;</span>@endif @endif
                    @foreach (range($startPage, max($startPage, $endPage)) as $page)
                        <a class="page-number {{ $page === $expenseKeys->currentPage() ? 'current' : '' }}" href="{{ $expenseKeys->url($page) }}" @if ($page === $expenseKeys->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                    @endforeach
                    @if ($endPage < $expenseKeys->lastPage())@if ($endPage < $expenseKeys->lastPage() - 1)<span class="page-ellipsis">&#8230;</span>@endif<a class="page-number" href="{{ $expenseKeys->url($expenseKeys->lastPage()) }}">{{ $expenseKeys->lastPage() }}</a>@endif
                    <a class="page-control {{ $expenseKeys->hasMorePages() ? '' : 'disabled' }}" href="{{ $expenseKeys->nextPageUrl() ?: '#' }}" @unless ($expenseKeys->hasMorePages()) aria-disabled="true" tabindex="-1" @endunless><span>Next</span> &#8594;</a>
                </nav>
            </div>
        @endif
    </section>
@endsection
