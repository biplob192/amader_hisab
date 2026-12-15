<aside class="sidebar">
    <a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark">a.</span><span>amader<span class="brand-weight">hisab</span></span></a>
    <button class="sidebar-toggle" type="button" aria-expanded="false" aria-controls="main-navigation" aria-label="Open navigation menu">
        <span></span>
        <span></span>
        <span></span>
    </button>
    <div class="sidebar-label">YOUR HOUSEHOLD</div>
    <nav class="side-nav" id="main-navigation" aria-label="Main navigation">
        <a class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">&#9638;</span> Overview</a>
        <a class="nav-item {{ request()->routeIs('expenses.*') ? 'active' : '' }}" href="{{ route('expenses.index') }}"><span aria-hidden="true">&#8597;</span> Expenses</a>
        <a class="nav-item {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}"><span aria-hidden="true">&#8803;</span> Reports</a>
        <div class="nav-group {{ request()->routeIs('settings.*') || request()->routeIs('database-restore.*') || request()->routeIs('categories.*') || request()->routeIs('expense-keys.*') ? 'is-active' : '' }}">
            <button class="nav-item nav-group-toggle {{ request()->routeIs('settings.*') || request()->routeIs('database-restore.*') || request()->routeIs('categories.*') || request()->routeIs('expense-keys.*') ? 'active' : '' }}" type="button" aria-expanded="{{ request()->routeIs('settings.*') || request()->routeIs('database-restore.*') || request()->routeIs('categories.*') || request()->routeIs('expense-keys.*') ? 'true' : 'false' }}" aria-controls="settings-submenu">
                <span aria-hidden="true">&#9881;</span> Settings <span class="nav-group-arrow" aria-hidden="true">&#9656;</span>
            </button>
            <div class="nav-submenu {{ request()->routeIs('settings.*') || request()->routeIs('database-restore.*') || request()->routeIs('categories.*') || request()->routeIs('expense-keys.*') ? 'is-open' : '' }}" id="settings-submenu" aria-label="Settings" @if (! request()->routeIs('settings.*') && ! request()->routeIs('database-restore.*') && ! request()->routeIs('categories.*') && ! request()->routeIs('expense-keys.*')) hidden @endif>
                <a class="nav-subitem {{ request()->routeIs('settings.dashboard') ? 'active' : '' }}" href="{{ route('settings.dashboard') }}">Dashboard</a>
                <a class="nav-subitem {{ request()->routeIs('settings.index') ? 'active' : '' }}" href="{{ route('settings.index') }}">Database Backup</a>
                <a class="nav-subitem {{ request()->routeIs('database-restore.*') ? 'active' : '' }}" href="{{ route('database-restore.index') }}">Database Restore</a>
                <a class="nav-subitem {{ request()->routeIs('categories.*') ? 'active' : '' }}" href="{{ route('categories.index') }}">Categories</a>
                <a class="nav-subitem {{ request()->routeIs('expense-keys.*') ? 'active' : '' }}" href="{{ route('expense-keys.index') }}">Expense Keys</a>
            </div>
        </div>
    </nav>
    <div class="sidebar-bottom">
        <div class="profile-row">
            <div class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
            <div class="profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit" aria-label="Log out">&#8599;<span class="logout-label">Logout</span></button></form>
        </div>
    </div>
</aside>
