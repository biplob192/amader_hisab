@extends('layouts.authenticated')
@section('title', 'Annual reports')
@section('page-content')
    <header class="dashboard-header">
        <div><span class="eyebrow login-eyebrow">FAMILY FINANCES</span>
            <h1>Annual spending report</h1>
            <p>Review yearly spending and compare it with the previous year.</p>
        </div>
        <div class="header-actions">
            <form method="GET" action="{{ route('reports.annual') }}" class="month-form"><label for="year">Report year</label><input id="year" type="number" name="year" min="1900" max="2100" value="{{ $year }}" onchange="this.form.submit()"></form>
            <a class="primary-action" href="{{ route('reports.index') }}">Monthly view</a>
        </div>
    </header>

    <section class="report-summary annual-report-summary">
        <div><span class="banner-eyebrow">TOTAL SPENDING · {{ $year }}</span><strong>&#2547; {{ number_format($total, 2) }}</strong><small>Previous year: &#2547; {{ number_format($previousTotal, 2) }}</small></div>
        <div>
            <span class="banner-eyebrow">HIGHEST CATEGORY</span>
            <strong class="report-top-category">{{ $highest && $highest->amount > 0 ? $highest->category->name : 'No spending yet' }}</strong>
            <small>
                @if ($highest && $highest->amount > 0)
                    ৳ {{ number_format($highest->amount, 2) }} in {{ $year }}
                @else
                    Add expenses to compare
                @endif
            </small>
            <small>
                @if ($previousHighest && $previousHighest->previous > 0)
                    {{ $previousYear }}: {{ $previousHighest->category->name }} · ৳ {{ number_format($previousHighest->previous, 2) }}
                @else
                    {{ $previousYear }}: No spending yet
                @endif
            </small>
        </div>
        <div><span class="banner-eyebrow">AVG/MONTH</span><strong>&#2547; {{ number_format($averagePerMonth, 2) }}</strong><small>Previous year: &#2547; {{ number_format($previousAveragePerMonth, 2) }}</small></div>
    </section>

    <section class="activity-card report-card">
        <div class="activity-heading">
            <div><h2>Category comparison</h2><p>{{ $year }} compared with {{ $previousYear }}</p></div>
            <span class="activity-count">{{ $year }} vs {{ $previousYear }}</span>
        </div>
        @php($maxCategoryValue = max(1, (float) $categories->max('amount'), (float) $categories->max('previous')))
        <div class="category-report-list">
            @forelse($categories as $row)
                <div class="category-report-row">
                    <div class="category-report-heading"><span class="category-label"><i style="--category-color:{{ $row->category->color }}"></i>{{ $row->category->name }}</span><strong>৳ {{ number_format($row->amount, 2) }}</strong></div>
                    <div class="annual-comparison-track"><i class="annual-current-bar" style="--bar-width:{{ ($row->amount / $maxCategoryValue) * 100 }}%;--category-color:{{ $row->category->color }}"></i></div>
                    <div class="category-report-meta"><span>{{ $previousYear }}: ৳ {{ number_format($row->previous, 2) }}</span>
                        @if ($row->change !== null)
                            <span class="{{ $row->change > 0 ? 'trend-up' : ($row->change < 0 ? 'trend-down' : '') }}">{{ $row->change > 0 ? '↑' : ($row->change < 0 ? '↓' : '→') }} {{ number_format(abs($row->change), 1) }}% {{ $row->change > 0 ? 'more' : ($row->change < 0 ? 'less' : 'unchanged') }}</span>
                        @elseif($row->amount > 0)
                            <span class="trend-new">New this year</span>
                        @else
                            <span>No expenses</span>
                        @endif
                    </div>
                    <div class="annual-comparison-track annual-previous-track"><i class="annual-previous-bar" style="--bar-width:{{ ($row->previous / $maxCategoryValue) * 100 }}%;--category-color:{{ $row->category->color }}"></i></div>
                </div>
            @empty
                <div class="empty-state"><strong>No categories yet</strong><p>Default categories will appear after setup.</p></div>
            @endforelse
        </div>
    </section>

    <section class="activity-card payer-report">
        <div class="activity-heading">
            <div><h2>Monthly spending</h2><p>Compare each month across both years.</p></div>
            <span class="activity-count">{{ $year }} vs {{ $previousYear }}</span>
        </div>
        <div class="annual-monthly-report">
            {{-- <div class="annual-month-legend"><span><i class="annual-legend-current"></i>{{ $year }}</span><span><i class="annual-legend-previous"></i>{{ $previousYear }}</span></div> --}}
            @foreach($monthlySpending as $month)
                <div class="annual-month-row">
                    <div class="annual-month-links">
                        <a class="annual-month-name" href="{{ route('reports.index', ['month' => sprintf('%04d-%02d', $year, $month->number)]) }}">{{ $month->name }}</a>
                        <a class="text-link annual-month-print-link" href="{{ route('reports.expenses-pdf', ['month' => sprintf('%04d-%02d', $year, $month->number)]) }}" target="_blank" rel="noopener">Print preview <svg class="new-tab-icon" aria-hidden="true" viewBox="0 0 16 16" focusable="false"><path d="M9 2h5v5M14 2 7 9"/><path d="M12 9v4H3V4h4"/></svg></a>
                    </div>
                    <div class="annual-month-comparison">
                        <div class="annual-month-value-row"><span>Avg/day: ৳ {{ number_format($month->averagePerDay, 2) }}</span><span>Total: ৳ {{ number_format($month->amount, 2) }}</span></div>
                        <div class="annual-month-bars">
                            <span class="annual-month-bar-track"><i class="annual-current-bar" style="--bar-width:{{ ($month->amount / $maxMonthlyTotal) * 100 }}%"></i></span>
                            <span class="annual-month-bar-track"><i class="annual-previous-bar" style="--bar-width:{{ ($month->previous / $maxMonthlyTotal) * 100 }}%"></i></span>
                        </div>
                        <div class="annual-month-value-row annual-month-previous-values"><span>Prev avg/day: ৳ {{ number_format($month->previousAveragePerDay, 2) }}</span><span>Prev total: ৳ {{ number_format($month->previous, 2) }}</span></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endsection
