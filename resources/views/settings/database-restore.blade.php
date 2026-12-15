@extends('layouts.authenticated')
@section('title', 'Database Restore')
@section('page-content')
    <header class="dashboard-header">
        <div><span class="eyebrow login-eyebrow">FAMILY FINANCES</span><h1>Database Restore</h1><p>Restore a saved backup to the database configured for this application.</p></div>
    </header>
    @if (session('status'))<div hidden data-swal-toast="success">{{ session('status') }}</div>@endif
    @if (request()->query('restored') === '1')<div hidden data-swal-toast="success">Database restored successfully.</div>@endif
    @if (session('error'))<div hidden data-swal-toast="error">{{ session('error') }}</div>@endif

    <section class="settings-card database-restore-warning">
        <div class="settings-card-heading"><span class="settings-icon database-restore-icon" aria-hidden="true">&#9888;</span><div><h2>Restore replaces current data</h2><p>All existing data in the configured database will be removed and replaced with the selected backup.</p></div></div>
        <p class="settings-help">Target connection: <strong>{{ strtoupper((string) config('database.default')) }}</strong> from the active application configuration. A pre-restore safety backup is created automatically for MySQL and MariaDB.</p>
    </section>

    <section class="settings-card">
        <div class="settings-card-heading"><span class="settings-icon settings-backup-icon" aria-hidden="true">&#8635;</span><div><h2>Choose a backup</h2><p>Select a saved backup or upload a manual SQL backup.</p></div></div>
        @if (! $supportedDriver)
            <p class="database-restore-message">Restore is available for MySQL, MariaDB, and file-based SQLite connections.</p>
        @elseif (! is_string($backupDirectory) || ! is_dir($backupDirectory))
            <p class="database-restore-message">Set a valid backup folder in <a href="{{ route('settings.index') }}">Database Backup</a> before restoring.</p>
        @elseif (count($backups) === 0 && ! $supportsSqlUpload)
            <p class="database-restore-message">No compatible backups were found in the configured backup folder.</p>
        @else
            <form method="POST" action="{{ route('database-restore.store') }}" class="database-restore-form" enctype="multipart/form-data">
                @csrf
                <div class="database-restore-source-options {{ $supportsSqlUpload ? 'has-sql-upload' : '' }}">
                    <div class="form-field"><label for="backup_file">Existing backup <span class="optional-label">OPTIONAL</span></label><select class="text-input" id="backup_file" name="backup_file"><option value="">Select a saved backup</option>@foreach ($backups as $backup)<option value="{{ $backup['name'] }}" @selected(old('backup_file') === $backup['name'])>{{ $backup['name'] }} — {{ \Illuminate\Support\Carbon::createFromTimestamp($backup['created_at'], config('app.timezone'))->format('M j, Y · g:i A') }} ({{ $backup['size'] >= 1048576 ? number_format($backup['size'] / 1048576, 1).' MB' : number_format($backup['size'] / 1024, 1).' KB' }})</option>@endforeach</select>@error('backup_file')<span class="field-error">{{ $message }}</span>@enderror</div>
                    @if ($supportsSqlUpload)
                        <div class="form-field"><label for="backup_upload">Manual SQL backup <span class="optional-label">OPTIONAL</span><span class="database-restore-help-icon" role="img" tabindex="0" aria-label="The uploaded file will be copied into the configured backup folder." title="The uploaded file will be copied into the configured backup folder.">&#9432;</span></label><input class="text-input database-restore-file-input" id="backup_upload" name="backup_upload" type="file" accept=".sql">@error('backup_upload')<span class="field-error">{{ $message }}</span>@enderror</div>
                    @endif
                </div>
                <label class="database-restore-confirm"><input type="checkbox" name="confirm_restore" value="1" data-restore-confirmation @checked(old('confirm_restore')) required><span>I understand this will replace the current database with the selected backup.</span></label>
                @error('confirm_restore')<span class="field-error">{{ $message }}</span>@enderror
                <button class="primary-action database-restore-submit" type="submit" data-restore-submit disabled>Restore selected backup</button>
            </form>
        @endif
    </section>

    <div class="database-restore-back-link"><a class="clear-filters reset-filter-button" href="{{ route('settings.index') }}">Back to Database Backup</a></div>
@endsection
