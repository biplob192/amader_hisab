<?php

namespace App\Http\Controllers;

use App\Models\ExpenseKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseKeyController extends Controller
{
    public function index(): View
    {
        return view('expense-keys.index', [
            'expenseKeys' => ExpenseKey::query()
                ->withSum('expenses', 'amount')
                ->orderBy('name')
                ->paginate(10),
        ]);
    }

    public function create(): View
    {
        return view('expense-keys.create');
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
}
