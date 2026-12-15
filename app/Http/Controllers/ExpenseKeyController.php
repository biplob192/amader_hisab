<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseKeyController extends Controller
{
    private const PAYERS = ['Father', 'Mother', 'Sister', 'Brother', 'Myself', 'Wife'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', 'in:active,inactive'],
            'total_min' => ['nullable', 'numeric', 'min:0'],
            'per_page' => ['nullable', 'integer', Rule::in([5, 10, 25, 50])],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
        ]);
        $filters = array_filter($filters, fn ($value) => filled($value));
        $perPage = (int) ($filters['per_page'] ?? 5);

        $expenseKeys = ExpenseKey::query()
            ->withSum('expenses', 'amount')
            ->when(array_key_exists('search', $filters), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status === 'active'))
            ->when($filters['created_from'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->when(array_key_exists('total_min', $filters), fn ($query) => $query->havingRaw('COALESCE(expenses_sum_amount, 0) >= ?', [$filters['total_min']]))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return view('expense-keys.index', [
            'expenseKeys' => $expenseKeys,
            'filters' => $filters,
            'hasFilters' => count(array_diff_key($filters, ['per_page' => true])) > 0,
            'perPage' => $perPage,
        ]);
    }

    public function create(): View
    {
        return view('expense-keys.create');
    }

    public function show(Request $request, ExpenseKey $expenseKey): View
    {
        $filters = $this->validatedExpenseFilters($request);
        $expenses = $this->assignedExpensesQuery($request->user()->id, $expenseKey, $filters);
        $allExpenses = $this->assignedExpensesQuery($request->user()->id, $expenseKey, []);

        return view('expense-keys.show', [
            'expenseKey' => $expenseKey,
            'expenses' => $expenses->latest('spent_on')->latest('id')->paginate(10)->withQueryString(),
            'expenseCount' => (clone $allExpenses)->count(),
            'totalNet' => (float) (clone $allExpenses)->sum(DB::raw('amount - returned_amount')),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
            'payers' => self::PAYERS,
            'filters' => $filters,
        ]);
    }

    public function availableExpenses(Request $request, ExpenseKey $expenseKey): JsonResponse
    {
        $filters = $this->validatedExpenseFilters($request);
        $expenses = $this->availableExpensesQuery($request->user()->id, $expenseKey, $filters)
            ->latest('spent_on')->latest('id')->paginate(10)->withQueryString();

        return response()->json([
            'expensesHtml' => view('expense-keys.partials.available-expenses', compact('expenses', 'expenseKey'))->render(),
            'paginationHtml' => view('expense-keys.partials.available-pagination', compact('expenses'))->render(),
            'total' => $expenses->total(),
        ]);
    }

    public function removeExpense(Request $request, ExpenseKey $expenseKey, Expense $expense): JsonResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 404);
        abort_unless($expense->expense_key_id === $expenseKey->id, 404);

        $expense->update(['expense_key_id' => null]);

        return response()->json([
            'message' => 'Expense removed from this key.',
            'assignedExpensesHtml' => $this->assignedExpensesHtml($request, $expenseKey),
        ] + $this->expenseKeyStats($request->user()->id, $expenseKey));
    }

    public function assignExpenses(Request $request, ExpenseKey $expenseKey): JsonResponse
    {
        $validated = $request->validate([
            'expense_ids' => ['required', 'array', 'min:1', 'max:100'],
            'expense_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $expenseIds = array_map('intval', $validated['expense_ids']);

        $assignedCount = DB::transaction(function () use ($request, $expenseIds, $expenseKey): int {
            $availableCount = Expense::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('id', $expenseIds)
                ->count();

            if ($availableCount !== count($expenseIds)) {
                abort(422, 'One or more selected expenses are no longer available.');
            }

            return Expense::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('id', $expenseIds)
                ->where(function (Builder $query) use ($expenseKey): void {
                    $query->whereNull('expense_key_id')->orWhere('expense_key_id', '!=', $expenseKey->id);
                })
                ->update(['expense_key_id' => $expenseKey->id]);
        });

        return response()->json([
            'message' => $assignedCount.' '.Str::plural('expense', $assignedCount).' assigned to '.$expenseKey->name.'.',
            'assignedExpensesHtml' => $this->assignedExpensesHtml($request, $expenseKey),
            'assignedCount' => $assignedCount,
        ] + $this->expenseKeyStats($request->user()->id, $expenseKey));
    }

    public function store(Request $request): RedirectResponse
    {
        ExpenseKey::create($this->validatedExpenseKey($request));

        return to_route('expense-keys.index')->with('status', 'Expense key added.');
    }

    public function edit(ExpenseKey $expenseKey): View
    {
        return view('expense-keys.edit', ['expenseKey' => $expenseKey]);
    }

    public function update(Request $request, ExpenseKey $expenseKey): RedirectResponse
    {
        $expenseKey->update($this->validatedExpenseKey($request, $expenseKey));

        return to_route('expense-keys.index')->with('status', 'Expense key updated.');
    }

    public function updateStatus(Request $request, ExpenseKey $expenseKey): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'boolean'],
        ]);

        $expenseKey->update(['status' => (bool) $validated['status']]);

        return response()->json([
            'message' => 'Expense key status updated.',
            'status' => $expenseKey->status,
        ]);
    }

    public function destroy(ExpenseKey $expenseKey): RedirectResponse
    {
        $expenseKey->delete();

        return to_route('expense-keys.index')->with('status', 'Expense key deleted.');
    }

    /**
     * @return array{name: string, status: bool}
     */
    private function validatedExpenseKey(Request $request, ?ExpenseKey $expenseKey = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('expense_keys', 'name')->ignore($expenseKey)],
            'status' => ['required', 'boolean'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function validatedExpenseFilters(Request $request): array
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'expense_category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
            'paid_by' => ['nullable', Rule::in(self::PAYERS)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return array_filter($filters, fn ($value) => filled($value));
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Expense>
     */
    private function assignedExpensesQuery(int $userId, ExpenseKey $expenseKey, array $filters): Builder
    {
        return $this->filteredExpenseQuery($userId, $filters)
            ->where('expense_key_id', $expenseKey->id);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Expense>
     */
    private function availableExpensesQuery(int $userId, ExpenseKey $expenseKey, array $filters): Builder
    {
        return $this->filteredExpenseQuery($userId, $filters)
            ->where(function (Builder $query) use ($expenseKey): void {
                $query->whereNull('expense_key_id')->orWhere('expense_key_id', '!=', $expenseKey->id);
            });
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Expense>
     */
    private function filteredExpenseQuery(int $userId, array $filters): Builder
    {
        return Expense::query()->with(['category', 'expenseKey'])
            ->where('user_id', $userId)
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('notes', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('paid_by', 'like', '%'.$search.'%')
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($filters['expense_category_id'] ?? null, fn (Builder $query, string $categoryId) => $query->where('expense_category_id', $categoryId))
            ->when($filters['paid_by'] ?? null, fn (Builder $query, string $paidBy) => $query->where('paid_by', $paidBy))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('spent_on', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('spent_on', '<=', $date));
    }

    private function assignedExpensesHtml(Request $request, ExpenseKey $expenseKey): string
    {
        $filters = $this->validatedExpenseFilters($request);
        $expenses = $this->assignedExpensesQuery($request->user()->id, $expenseKey, $filters)
            ->latest('spent_on')->latest('id')->paginate(10)
            ->setPath(route('expense-keys.show', $expenseKey))
            ->withQueryString();

        return view('expense-keys.partials.assigned-expenses', compact('expenses', 'expenseKey'))->render();
    }

    /**
     * @return array{expenseCount: int, totalNet: float}
     */
    private function expenseKeyStats(int $userId, ExpenseKey $expenseKey): array
    {
        $query = Expense::query()->where('user_id', $userId)->where('expense_key_id', $expenseKey->id);

        return [
            'expenseCount' => (clone $query)->count(),
            'totalNet' => (float) (clone $query)->sum(DB::raw('amount - returned_amount')),
        ];
    }
}
