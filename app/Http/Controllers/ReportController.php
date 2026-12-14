<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function annual(Request $request): View
    {
        $year = (int) ($request->validate([
            'year' => ['nullable', 'integer', 'between:1900,2100'],
        ])['year'] ?? now()->year);
        $previousYear = $year - 1;
        $userId = $request->user()->id;
        $start = Carbon::createFromDate($year, 1, 1)->startOfYear()->toDateString();
        $end = Carbon::createFromDate($year, 12, 31)->endOfYear()->toDateString();
        $previousStart = Carbon::createFromDate($previousYear, 1, 1)->startOfYear()->toDateString();
        $previousEnd = Carbon::createFromDate($previousYear, 12, 31)->endOfYear()->toDateString();

        $current = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$start, $end])
            ->selectRaw('expense_category_id, SUM(amount - returned_amount) as total')->groupBy('expense_category_id')->with('category')->get()->keyBy('expense_category_id');
        $previous = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$previousStart, $previousEnd])
            ->selectRaw('expense_category_id, SUM(amount - returned_amount) as total')->groupBy('expense_category_id')->pluck('total', 'expense_category_id');

        $categories = ExpenseCategory::query()->orderBy('name')->get()->map(function ($category) use ($current, $previous) {
            $amount = (float) ($current->get($category->id)?->total ?? 0);
            $priorAmount = (float) ($previous->get($category->id) ?? 0);

            return (object) [
                'category' => $category,
                'amount' => $amount,
                'previous' => $priorAmount,
                'change' => $priorAmount > 0 ? (($amount - $priorAmount) / $priorAmount) * 100 : null,
            ];
        })->filter(fn (object $row): bool => $row->amount > 0 || $row->previous > 0)->sortByDesc('amount')->values();

        $currentMonthly = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$start, $end])
            ->selectRaw('MONTH(spent_on) as month_number, SUM(amount - returned_amount) as total')
            ->groupBy('month_number')->pluck('total', 'month_number');
        $previousMonthly = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$previousStart, $previousEnd])
            ->selectRaw('MONTH(spent_on) as month_number, SUM(amount - returned_amount) as total')
            ->groupBy('month_number')->pluck('total', 'month_number');
        $monthlySpending = collect(range(1, 12))->map(function (int $monthNumber) use ($year, $previousYear, $currentMonthly, $previousMonthly): object {
            $monthDate = Carbon::createFromDate($year, $monthNumber, 1);
            $previousMonthDate = Carbon::createFromDate($previousYear, $monthNumber, 1);
            $amount = (float) ($currentMonthly->get($monthNumber) ?? 0);
            $previousAmount = (float) ($previousMonthly->get($monthNumber) ?? 0);
            $daysInMonth = $year === now()->year && $monthNumber === (int) now()->format('n')
                ? (int) now()->format('j')
                : (int) $monthDate->daysInMonth;
            $daysInPreviousMonth = $previousYear === now()->year && $monthNumber === (int) now()->format('n')
                ? (int) now()->format('j')
                : (int) $previousMonthDate->daysInMonth;

            return (object) [
                'name' => $monthDate->format('F'),
                'number' => $monthNumber,
                'amount' => $amount,
                'averagePerDay' => $amount / $daysInMonth,
                'previous' => $previousAmount,
                'previousAveragePerDay' => $previousAmount / $daysInPreviousMonth,
            ];
        });
        $currentMonthsWithSpending = max(1, $monthlySpending->filter(fn (object $month): bool => $month->amount > 0)->count());
        $previousMonthsWithSpending = max(1, $monthlySpending->filter(fn (object $month): bool => $month->previous > 0)->count());

        return view('reports.annual', [
            'year' => $year,
            'previousYear' => $previousYear,
            'categories' => $categories,
            'total' => $categories->sum('amount'),
            'previousTotal' => $categories->sum('previous'),
            'averagePerMonth' => $categories->sum('amount') / $currentMonthsWithSpending,
            'previousAveragePerMonth' => $categories->sum('previous') / $previousMonthsWithSpending,
            'highest' => $categories->first(),
            'previousHighest' => $categories->sortByDesc('previous')->first(),
            'monthlySpending' => $monthlySpending,
            'maxMonthlyTotal' => max(1, (float) $monthlySpending->max('amount'), (float) $monthlySpending->max('previous')),
        ]);
    }

    public function index(Request $request): View
    {
        $month = $this->selectedMonth($request);

        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $previousStart = $month->copy()->subMonth()->startOfMonth()->toDateString();
        $previousEnd = $month->copy()->subMonth()->endOfMonth()->toDateString();
        $previousMonth = $month->copy()->subMonth();
        $userId = $request->user()->id;

        $current = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$start, $end])
            ->selectRaw('expense_category_id, SUM(amount - returned_amount) as total')->groupBy('expense_category_id')->with('category')->get()->keyBy('expense_category_id');
        $previous = Expense::query()->where('user_id', $userId)->whereBetween('spent_on', [$previousStart, $previousEnd])
            ->selectRaw('expense_category_id, SUM(amount - returned_amount) as total')->groupBy('expense_category_id')->pluck('total', 'expense_category_id');

        $categories = ExpenseCategory::query()->orderBy('name')->get()->map(function ($category) use ($current, $previous) {
            $amount = (float) ($current->get($category->id)?->total ?? 0);
            $priorAmount = (float) ($previous->get($category->id) ?? 0);

            return (object) [
                'category' => $category,
                'amount' => $amount,
                'previous' => $priorAmount,
                'change' => $priorAmount > 0 ? (($amount - $priorAmount) / $priorAmount) * 100 : null,
            ];
        })->filter(fn (object $row): bool => $row->amount > 0 || $row->previous > 0)->sortByDesc('amount')->values();

        $daily = Expense::where('user_id', $userId)->whereBetween('spent_on', [$start, $end])
            ->selectRaw('DATE(spent_on) as day, SUM(amount - returned_amount) as total')->groupBy('day')->orderBy('day')->get();

        $dailyExpenses = Expense::query()->with('category')->where('user_id', $userId)->whereBetween('spent_on', [$start, $end])->orderBy('spent_on')->orderBy('id')->get()->groupBy(fn (Expense $expense) => $expense->spent_on->toDateString());
        $categoryExpenses = $dailyExpenses->flatten(1)->groupBy('expense_category_id');
        $currentDays = $month->format('Y-m') === now()->format('Y-m')
            ? (int) now()->format('j')
            : (int) $month->copy()->endOfMonth()->format('j');
        $previousDays = $previousMonth->format('Y-m') === now()->format('Y-m')
            ? (int) now()->format('j')
            : (int) $previousMonth->copy()->endOfMonth()->format('j');

        return view('reports.index', [
            'month' => $month,
            'categories' => $categories,
            'total' => $categories->sum('amount'),
            'previousTotal' => $categories->sum('previous'),
            'averagePerDay' => $categories->sum('amount') / $currentDays,
            'previousAveragePerDay' => $categories->sum('previous') / $previousDays,
            'daily' => $daily,
            'dailyExpenses' => $dailyExpenses,
            'categoryExpenses' => $categoryExpenses,
            'highest' => $categories->first(),
            'previousHighest' => $categories->sortByDesc('previous')->first(),
        ]);
    }

    public function expensesPdf(Request $request): Response
    {
        $month = $this->selectedMonth($request);
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $expenses = Expense::query()
            ->with('category')
            ->where('user_id', $request->user()->id)
            ->whereBetween('spent_on', [$start, $end])
            ->orderBy('spent_on')
            ->orderBy('id')
            ->get();

        return Pdf::loadView('reports.expenses-pdf', [
            'month' => $month,
            'expenses' => $expenses,
            'total' => $expenses->sum('net_amount'),
        ])->stream('Expenses-'.$month->format('F-Y').'.pdf');
    }

    private function selectedMonth(Request $request): Carbon
    {
        $requestedMonth = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return $requestedMonth ? Carbon::createFromFormat('Y-m', $requestedMonth)->startOfMonth() : now()->startOfMonth();
    }
}
