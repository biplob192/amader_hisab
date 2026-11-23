@extends('layouts.authenticated')

@section('title', 'Dashboard settings')

@section('page-content')
    <header class="dashboard-header">
        <div>
            <span class="eyebrow login-eyebrow">PERSONALIZE YOUR SPACE</span>
            <h1>Dashboard settings</h1>
            <p>Choose what you want to see when you open your household dashboard.</p>
        </div>
    </header>

    <section class="settings-card dashboard-settings-intro">
        <div class="settings-card-heading">
            <span class="settings-icon" aria-hidden="true">&#9638;</span>
            <div>
                <h2>Make your dashboard yours</h2>
                <p>Arrange the information that matters most to your household.</p>
            </div>
        </div>
        <div class="dashboard-settings-grid">
            @foreach ($featureLabels as $feature => $label)
            <article class="dashboard-option-card">
                <div class="dashboard-option-icon" aria-hidden="true">&#9635;</div>
                <div><h3>{{ $label }}</h3><p>{{ ['summary_cards' => 'Show the key expense totals at a glance.', 'spending_trend' => 'Show the daily and monthly expense charts.', 'recent_activity' => 'Show the latest household transactions.', 'category_breakdown' => 'Show expense totals grouped by category and payer.'][$feature] }}</p></div>
                <form class="dashboard-feature-form" method="POST" action="{{ route('settings.dashboard.update') }}" data-dashboard-feature-form>
                    @csrf
                    <input type="hidden" name="feature" value="{{ $feature }}">
                    <label class="toggle-switch-label" for="dashboard-feature-{{ $feature }}"><span class="visually-hidden">{{ $label }}</span>
                        <input class="toggle-switch-input" id="dashboard-feature-{{ $feature }}" name="enabled" type="checkbox" value="1" role="switch" @checked($dashboardFeatures[$feature])>
                        <span class="toggle-switch-track" aria-hidden="true"><span></span></span>
                    </label>
                    <span class="dashboard-feature-status" aria-live="polite">{{ $dashboardFeatures[$feature] ? 'On' : 'Off' }}</span>
                </form>
            </article>
            @endforeach
        </div>
        <p class="settings-help dashboard-settings-note">Dashboard preferences will be saved together as JSON in your settings.</p>
    </section>
@endsection
