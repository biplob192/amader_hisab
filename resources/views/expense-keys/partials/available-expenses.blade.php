@forelse ($expenses as $expense)
    <tr>
        <td><input class="available-expense-checkbox" type="checkbox" value="{{ $expense->id }}" aria-label="Select {{ $expense->notes ?: 'expense' }}"></td>
        <td><strong>{{ $expense->notes ?: $expense->category->name }}</strong>@if (filled($expense->description))<small>{{ \Illuminate\Support\Str::limit($expense->description, 80) }}</small>@endif</td>
        <td><span class="category-label"><i style="--category-color:{{ $expense->category->color }}"></i>{{ $expense->category->name }}</span></td>
        <td>{{ $expense->paid_by }}</td>
        <td>{{ $expense->spent_on->format('M j, Y') }}</td>
        <td class="align-right"><strong>৳ {{ number_format($expense->net_amount, 2) }}</strong></td>
        <td>{{ $expense->expenseKey?->name ?? 'Unassigned' }}</td>
    </tr>
@empty
    <tr><td colspan="7"><div class="empty-state"><strong>No available expenses</strong><p>Try changing your search or filters.</p></div></td></tr>
@endforelse
