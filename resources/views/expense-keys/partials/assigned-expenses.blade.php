<div class="activity-heading">
    <div>
        <h2>Assigned expenses</h2>
        <p>{{ $expenses->total() }} {{ \Illuminate\Support\Str::plural('expense', $expenses->total()) }}</p>
    </div>
</div>
@if ($expenses->isEmpty())
    <div class="empty-state">
        <div class="empty-icon" aria-hidden="true">&#8373;</div>
        <strong>No matching expenses</strong>
        <p>Assign expenses to this key, or adjust your search and filters.</p>
    </div>
@else
    <div class="table-scroll">
        <table class="expense-table">
            <thead><tr><th>DESCRIPTION</th><th>CATEGORY</th><th>PAID BY</th><th>DATE</th><th class="align-right">NET EXPENSE</th><th>EXPENSE KEY</th><th></th></tr></thead>
            <tbody>
                @foreach ($expenses as $expense)
                    <tr>
                        <td><strong>@if (filled($expense->description))<a class="expense-description-link" href="{{ route('expenses.show', $expense) }}">{{ $expense->notes ?: $expense->category->name }}</a>@else{{ $expense->notes ?: $expense->category->name }}@endif</strong>@if (filled($expense->description))<small>{{ \Illuminate\Support\Str::limit($expense->description, 90) }}</small>@endif</td>
                        <td><span class="category-label"><i style="--category-color:{{ $expense->category->color }}"></i>{{ $expense->category->name }}</span></td>
                        <td><span class="payer-chip">{{ $expense->paid_by }}</span></td>
                        <td>{{ $expense->spent_on->format('M j, Y') }}</td>
                        <td class="align-right"><strong>৳ {{ number_format($expense->net_amount, 2) }}</strong><small>Given {{ number_format($expense->amount, 2) }} · Returned {{ number_format($expense->returned_amount, 2) }}</small></td>
                        <td>{{ $expense->expenseKey?->name ?? 'Unassigned' }}</td>
                        <td class="expense-actions">
                            <a class="edit-expense-link" href="{{ route('expenses.edit', $expense) }}" aria-label="Edit expense">Edit</a>
                            <form method="POST" action="{{ route('expense-keys.expenses.remove', [$expenseKey, $expense]) }}" data-remove-expense-form>
                                @csrf
                                <button class="delete-button expense-key-remove-button" type="submit" aria-label="Remove {{ $expense->notes ?: 'expense' }} from {{ $expenseKey->name }}">Remove</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="expense-key-pagination">
        <span>Showing {{ $expenses->firstItem() }}–{{ $expenses->lastItem() }} of {{ $expenses->total() }}</span>
        <div>
            <a class="page-control {{ $expenses->onFirstPage() ? 'disabled' : '' }}" href="{{ $expenses->previousPageUrl() ?: '#' }}" @if ($expenses->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>Previous</a>
            <a class="page-control {{ $expenses->hasMorePages() ? '' : 'disabled' }}" href="{{ $expenses->nextPageUrl() ?: '#' }}" @unless ($expenses->hasMorePages()) aria-disabled="true" tabindex="-1" @endunless>Next</a>
        </div>
    </div>
@endif
