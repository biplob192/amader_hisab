@extends('layouts.authenticated')
@section('title', $expenseKey->name)
@section('page-content')
    <header class="dashboard-header">
        <div>
            <span class="eyebrow login-eyebrow">FAMILY FINANCES · EXPENSE KEY</span>
            <h1>{{ $expenseKey->name }}</h1>
            <p>Review and manage expenses assigned to this key.</p>
        </div>
        <div class="header-actions">
            <a class="text-link" href="{{ route('expense-keys.index') }}">← All expense keys</a>
            <button class="primary-action" type="button" data-open-expense-modal>＋ Bulk assign expenses</button>
        </div>
    </header>

    <div class="expense-key-summary">
        <div><span>ASSIGNED EXPENSES</span><strong data-expense-count>{{ $expenseCount }}</strong></div>
        <div><span>TOTAL NET EXPENSE</span><strong data-expense-total>৳ {{ number_format($totalNet, 2) }}</strong></div>
        <div>
            <span>STATUS</span>
            <form class="expense-key-status-form" method="POST" action="{{ route('expense-keys.status', $expenseKey) }}" data-expense-key-status-form>
                @csrf
                <label class="toggle-switch-label" for="expense-key-status-{{ $expenseKey->id }}">
                    <span class="visually-hidden">{{ $expenseKey->name }} status</span>
                    <input class="toggle-switch-input" id="expense-key-status-{{ $expenseKey->id }}" name="status" type="checkbox" value="1" role="switch" @checked($expenseKey->status)>
                    <span class="toggle-switch-track" aria-hidden="true"><span></span></span>
                </label>
                <span class="dashboard-option-status expense-key-status-label" data-status-label @if (! $expenseKey->status) style="background:#f1f2f1;color:#788178" @endif>{{ $expenseKey->status ? 'Active' : 'Inactive' }}</span>
            </form>
        </div>
    </div>

    @if (session('status'))<div hidden data-swal-toast="success">{{ session('status') }}</div>@endif

    <section class="expense-filter-card">
        <form method="GET" action="{{ route('expense-keys.show', $expenseKey) }}" class="expense-filter-form">
            <div class="expense-search-field"><label for="assigned-search">Search</label><input id="assigned-search" class="text-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Description, category, or payer"></div>
            <div class="form-field"><label for="assigned-category">Category</label><select id="assigned-category" class="text-input" name="expense_category_id"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(($filters['expense_category_id'] ?? '') == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="assigned-payer">Paid by</label><select id="assigned-payer" class="text-input" name="paid_by"><option value="">Everyone</option>@foreach ($payers as $payer)<option value="{{ $payer }}" @selected(($filters['paid_by'] ?? '') === $payer)>{{ $payer }}</option>@endforeach</select></div>
            <div class="form-field"><label for="assigned-from">From date</label><input id="assigned-from" class="text-input" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></div>
            <div class="form-field"><label for="assigned-to">To date</label><input id="assigned-to" class="text-input" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></div>
            <div class="filter-actions"><button class="primary-action" type="submit">Apply</button><a class="clear-filters" href="{{ route('expense-keys.show', $expenseKey) }}">Clear</a></div>
        </form>
    </section>

    <section class="activity-card expense-table-card" id="assigned-expenses-content" aria-live="polite">
        @include('expense-keys.partials.assigned-expenses', ['expenses' => $expenses, 'expenseKey' => $expenseKey])
    </section>

    <dialog class="expense-key-modal" aria-labelledby="bulk-assign-title" data-expense-key-modal data-available-url="{{ route('expense-keys.available-expenses', $expenseKey) }}" data-assign-url="{{ route('expense-keys.expenses.assign', $expenseKey) }}">
        <div class="expense-key-modal-header">
            <div><span class="eyebrow login-eyebrow">{{ $expenseKey->name }}</span><h2 id="bulk-assign-title">Bulk assign expenses</h2><p>Select expenses to assign to this key.</p></div>
            <button class="modal-close" type="button" aria-label="Close" data-close-expense-modal>×</button>
        </div>
        <form class="expense-filter-form expense-key-available-filters" data-available-filters>
            <div class="expense-search-field"><label for="available-search">Search</label><input id="available-search" class="text-input" type="search" name="search" placeholder="Description, category, or payer"></div>
            <div class="form-field"><label for="available-category">Category</label><select id="available-category" class="text-input" name="expense_category_id"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="available-payer">Paid by</label><select id="available-payer" class="text-input" name="paid_by"><option value="">Everyone</option>@foreach ($payers as $payer)<option value="{{ $payer }}">{{ $payer }}</option>@endforeach</select></div>
            <div class="form-field"><label for="available-from">From date</label><input id="available-from" class="text-input" type="date" name="date_from"></div>
            <div class="form-field"><label for="available-to">To date</label><input id="available-to" class="text-input" type="date" name="date_to"></div>
            <button class="primary-action" type="submit">Search</button>
        </form>
        <div class="expense-key-available-summary"><label><input type="checkbox" data-select-all-expenses> Select all on this page</label><span><strong data-selected-expense-count>0</strong> selected</span></div>
        <div class="table-scroll expense-key-available-table-wrap" data-available-loading>
            <table class="expense-table"><thead><tr><th></th><th>DESCRIPTION</th><th>CATEGORY</th><th>PAID BY</th><th>DATE</th><th class="align-right">NET AMOUNT</th><th>CURRENT KEY</th></tr></thead><tbody data-available-expenses><tr><td colspan="7" class="expense-key-loading">Loading available expenses…</td></tr></tbody></table>
        </div>
        <div data-available-pagination></div>
        <form class="expense-key-assign-actions" data-bulk-assign-form>
            @csrf
            <button class="cancel-action" type="button" data-close-expense-modal>Cancel</button>
            <button class="primary-action" type="submit">Assign Selected Expenses</button>
        </form>

        <dialog class="expense-key-confirmation" aria-labelledby="assign-confirmation-title" data-assign-confirmation>
            <span class="eyebrow login-eyebrow">CONFIRM ASSIGNMENT</span>
            <h2 id="assign-confirmation-title">Assign selected expenses?</h2>
            <p>Any existing Expense Key assignment on these expenses will be replaced.</p>
            <div class="expense-key-confirm-actions">
                <button class="cancel-action" type="button" data-cancel-assign>Cancel</button>
                <button class="primary-action" type="button" data-confirm-assign>Assign expenses</button>
            </div>
        </dialog>
    </dialog>
@endsection
