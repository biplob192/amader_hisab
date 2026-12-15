<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PDO;
use RuntimeException;
use Throwable;

class SettingController extends Controller
{
    private const BACKUP_DIRECTORY_KEY = 'database_backup_directory';

    private const DASHBOARD_SETTINGS_KEY = 'dashboard_settings';

    private const DASHBOARD_FEATURES = [
        'summary_cards' => 'Summary cards',
        'spending_trend' => 'Spending trend',
        'recent_activity' => 'Recent activity',
        'category_breakdown' => 'Category breakdown',
    ];

    public function index(): View
    {
        $backupDirectory = Setting::query()->where('key', self::BACKUP_DIRECTORY_KEY)->value('value');

        return view('settings.index', [
            'backupDirectory' => $backupDirectory,
            'backups' => $this->recentBackups($backupDirectory),
        ]);
    }

    public function restorePage(): View
    {
        $backupDirectory = Setting::query()->where('key', self::BACKUP_DIRECTORY_KEY)->value('value');
        $driver = config('database.connections.'.config('database.default').'.driver');
        $extension = $driver === 'sqlite' ? 'sqlite' : 'sql';
        $backups = array_values(array_filter(
            $this->availableBackups($backupDirectory),
            fn (array $backup): bool => strtolower(pathinfo($backup['name'], PATHINFO_EXTENSION)) === $extension,
        ));

        return view('settings.database-restore', [
            'backupDirectory' => $backupDirectory,
            'backups' => $backups,
            'supportedDriver' => in_array($driver, ['mysql', 'mariadb', 'sqlite'], true),
            'supportsSqlUpload' => in_array($driver, ['mysql', 'mariadb'], true),
        ]);
    }

    public function restore(Request $request): RedirectResponse
    {
        $directory = Setting::query()->where('key', self::BACKUP_DIRECTORY_KEY)->value('value');
        $driver = config('database.connections.'.config('database.default').'.driver');
        $extension = $driver === 'sqlite' ? 'sqlite' : 'sql';
        $backups = array_values(array_filter(
            $this->availableBackups($directory),
            fn (array $backup): bool => strtolower(pathinfo($backup['name'], PATHINFO_EXTENSION)) === $extension,
        ));
        $validated = $request->validate([
            'backup_file' => ['nullable', 'string', Rule::in(array_column($backups, 'name'))],
            'backup_upload' => ['nullable', 'file', 'extensions:sql'],
            'confirm_restore' => ['accepted'],
        ]);

        $hasUploadedBackup = $request->hasFile('backup_upload');
        $hasSelectedBackup = filled($validated['backup_file'] ?? null);

        if ($hasUploadedBackup === $hasSelectedBackup) {
            return back()->withErrors([
                'backup_file' => 'Choose an existing backup or upload a SQL file.',
            ])->withInput();
        }

        $realDirectory = is_string($directory) ? realpath($directory) : false;

        if ($realDirectory === false || ! is_dir($realDirectory) || ! is_readable($realDirectory)) {
            return to_route('database-restore.index')->with('error', 'The configured backup folder is no longer available.');
        }

        if ($hasUploadedBackup && ! in_array($driver, ['mysql', 'mariadb'], true)) {
            return back()->withErrors([
                'backup_upload' => 'SQL uploads can only be restored to a MySQL or MariaDB connection.',
            ]);
        }

        if ($hasUploadedBackup && ! is_writable($realDirectory)) {
            return to_route('database-restore.index')->with('error', 'The configured backup folder must be writable to save the uploaded SQL backup.');
        }

        if ($hasUploadedBackup) {
            $uploadedFile = $request->file('backup_upload');
            $readableName = Str::slug(pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME));
            $filename = now()->format('M-d-Y_H-i-s-u').'-AmaderHisab-Uploaded-'.($readableName !== '' ? $readableName.'-' : '').Str::lower(Str::random(8)).'.sql';

            try {
                $storedFile = $uploadedFile->move($realDirectory, $filename);
                $backupPath = $storedFile->getRealPath() ?: false;
            } catch (Throwable $exception) {
                report($exception);

                return to_route('database-restore.index')->with('error', 'The uploaded SQL file could not be saved in the configured backup folder.');
            }
        } else {
            $backupPath = realpath($realDirectory.DIRECTORY_SEPARATOR.$validated['backup_file']);
        }

        if ($backupPath === false || dirname($backupPath) !== $realDirectory || ! is_file($backupPath) || ! is_readable($backupPath)) {
            return to_route('database-restore.index')->with('error', 'The selected backup file is no longer available in the configured backup folder.');
        }

        try {
            $connectionName = (string) config('database.default');
            $connectionConfig = (array) config("database.connections.{$connectionName}");

            if (($connectionConfig['driver'] ?? null) === 'sqlite') {
                $this->restoreSqliteDatabase($connectionName, $connectionConfig, $backupPath);
            } elseif (in_array($connectionConfig['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                $this->restoreMysqlDatabase($connectionName, $connectionConfig, $backupPath, $realDirectory);
            } else {
                throw new RuntimeException('Database restore currently supports MySQL, MariaDB, and file-based SQLite databases.');
            }
        } catch (Throwable $exception) {
            report($exception);

            return to_route('database-restore.index')->with('error', $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'The database could not be restored. Check the application log for details.');
        }

        return to_route('database-restore.index', ['restored' => '1']);
    }

    public function dashboard(): View
    {
        return view('settings.DashboardSettings', [
            'dashboardFeatures' => $this->dashboardFeatures(),
            'featureLabels' => self::DASHBOARD_FEATURES,
        ]);
    }

    public function updateDashboardFeature(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'feature' => ['required', 'string', 'in:'.implode(',', array_keys(self::DASHBOARD_FEATURES))],
            'enabled' => ['required', 'boolean'],
        ]);
        $settings = $this->dashboardSettings();

        foreach (array_keys(self::DASHBOARD_FEATURES) as $feature) {
            if (! is_bool($settings[$feature] ?? null)) {
                $settings[$feature] = true;
            }
        }

        $settings[$validated['feature']] = (bool) $validated['enabled'];

        Setting::query()->updateOrCreate(
            ['key' => self::DASHBOARD_SETTINGS_KEY],
            ['value' => json_encode($settings, JSON_THROW_ON_ERROR)],
        );

        return response()->json([
            'message' => self::DASHBOARD_FEATURES[$validated['feature']].' preference saved.',
            'features' => $this->dashboardFeatures(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardSettings(): array
    {
        $storedSettings = Setting::query()->where('key', self::DASHBOARD_SETTINGS_KEY)->value('value');
        $decodedSettings = is_string($storedSettings) ? json_decode($storedSettings, true) : null;

        return is_array($decodedSettings) ? $decodedSettings : [];
    }

    /**
     * @return array<string, bool>
     */
    private function dashboardFeatures(): array
    {
        $storedSettings = $this->dashboardSettings();
        $features = array_fill_keys(array_keys(self::DASHBOARD_FEATURES), true);

        foreach ($features as $feature => $enabled) {
            if (is_bool($storedSettings[$feature] ?? null)) {
                $features[$feature] = $storedSettings[$feature];
            }
        }

        return $features;
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup_directory' => ['required', 'string', 'max:1000'],
        ]);

        $directory = realpath($validated['backup_directory']);

        if ($directory === false || ! is_dir($directory) || ! is_writable($directory)) {
            return back()->withInput()->withErrors([
                'backup_directory' => 'Choose an existing folder that the application can write to.',
            ]);
        }

        Setting::query()->updateOrCreate(
            ['key' => self::BACKUP_DIRECTORY_KEY],
            ['value' => $directory],
        );

        return to_route('settings.index')->with('status', 'Backup folder saved.');
    }

    public function openBackupFolder(): JsonResponse
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return response()->json(['message' => 'Opening the backup folder in Explorer is available only on Windows.'], 422);
        }

        $directory = Setting::query()->where('key', self::BACKUP_DIRECTORY_KEY)->value('value');
        $realDirectory = is_string($directory) ? realpath($directory) : false;

        if ($realDirectory === false || ! is_dir($realDirectory)) {
            return response()->json(['message' => 'Save an existing backup folder before opening it in Explorer.'], 422);
        }

        $windowsDirectory = getenv('WINDIR');
        $explorer = is_string($windowsDirectory) && $windowsDirectory !== ''
            ? $windowsDirectory.DIRECTORY_SEPARATOR.'explorer.exe'
            : 'explorer.exe';

        try {
            $process = proc_open([$explorer, $realDirectory], [
                0 => ['file', 'NUL', 'r'],
                1 => ['file', 'NUL', 'w'],
                2 => ['file', 'NUL', 'w'],
            ], $pipes, null, null, ['bypass_shell' => true]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Windows Explorer could not be opened.'], 500);
        }

        if (! is_resource($process)) {
            return response()->json(['message' => 'Windows Explorer could not be opened.'], 500);
        }

        proc_close($process);

        return response()->json(['message' => 'Backup folder opened in Windows Explorer.']);
    }

    public function backup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup_name' => ['nullable', 'string', 'max:120'],
        ]);

        $directory = Setting::query()->where('key', self::BACKUP_DIRECTORY_KEY)->value('value');
        $realDirectory = is_string($directory) ? realpath($directory) : false;

        if ($realDirectory === false || ! is_dir($realDirectory) || ! is_writable($realDirectory)) {
            return to_route('settings.index')->with('error', 'Save an existing writable backup folder before creating a backup.');
        }

        $readableName = Str::of($validated['backup_name'] ?: 'DB Backup')
            ->replaceMatches('/[^\pL\pN _-]+/u', '')
            ->trim()
            ->replaceMatches('/\s+/', '-')
            ->value();
        $readableName = $readableName !== '' ? $readableName : 'Database-backup';
        $connection = config('database.default');
        $connectionConfig = config("database.connections.{$connection}");
        $extension = ($connectionConfig['driver'] ?? null) === 'sqlite' ? 'sqlite' : 'sql';
        $filename = now()->format('M-d-Y_H-i-s-u').'-AmaderHisab-'.$readableName.'.'.$extension;
        $backupPath = $realDirectory.DIRECTORY_SEPARATOR.$filename;

        try {
            $this->writeDatabaseBackup($connectionConfig, $backupPath);
        } catch (Throwable $exception) {
            report($exception);

            return to_route('settings.index')->with('error', $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'The database backup could not be created. Check the application log for details.');
        }

        return to_route('settings.index')->with('status', "Database backup created: {$filename}");
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    private function writeDatabaseBackup(array $connectionConfig, string $backupPath): void
    {
        $driver = $connectionConfig['driver'] ?? null;

        if ($driver === 'sqlite') {
            $databasePath = $connectionConfig['database'] ?? null;

            if (! is_string($databasePath) || $databasePath === ':memory:' || str_starts_with($databasePath, 'file:')) {
                throw new RuntimeException('File backups require a SQLite database stored on disk.');
            }

            $pdo = DB::connection()->getPdo();

            $pdo->exec('VACUUM INTO '.$pdo->quote($backupPath));

            return;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Manual backups currently support MySQL, MariaDB, and file-based SQLite databases.');
        }

        if (! function_exists('proc_open')) {
            throw new RuntimeException('The PHP proc_open function is required to create MySQL backups.');
        }

        $binary = $this->findDumpUtility($driver);
        $currentEnvironment = getenv();
        $environment = is_array($currentEnvironment)
            ? array_filter($currentEnvironment, fn (string $value, string $key): bool => in_array(strtolower($key), ['path', 'systemroot', 'windir', 'temp', 'tmp'], true), ARRAY_FILTER_USE_BOTH)
            : [];
        $environment['MYSQL_PWD'] = (string) ($connectionConfig['password'] ?? '');
        $databaseName = (string) ($connectionConfig['database'] ?? '');

        if ($databaseName === '') {
            throw new RuntimeException('Set a database name in the active database connection before creating a backup.');
        }

        $arguments = [$binary, '--single-transaction', '--quick', '--routines', '--triggers'];

        if (filled($connectionConfig['unix_socket'] ?? null)) {
            $arguments[] = '--socket='.(string) $connectionConfig['unix_socket'];
        } else {
            $arguments[] = '--host='.(string) ($connectionConfig['host'] ?? '127.0.0.1');
            $arguments[] = '--port='.(string) ($connectionConfig['port'] ?? 3306);
        }

        $arguments[] = '--user='.(string) ($connectionConfig['username'] ?? '');
        $arguments[] = $databaseName;
        $output = fopen($backupPath, 'xb');

        if ($output === false) {
            throw new RuntimeException('The backup file could not be created in the selected folder.');
        }

        try {
            $process = proc_open($arguments, [
                0 => ['pipe', 'r'],
                1 => $output,
                2 => ['pipe', 'w'],
            ], $pipes, null, $environment);
        } catch (Throwable $exception) {
            fclose($output);
            unlink($backupPath);

            throw new RuntimeException('The database dump utility could not be started. Check that the MySQL or MariaDB client is installed.', previous: $exception);
        }

        if (! is_resource($process)) {
            fclose($output);
            unlink($backupPath);
            throw new RuntimeException('The database dump utility could not be started. Install MySQL or MariaDB command-line tools and make sure they are on PATH.');
        }

        fclose($pipes[0]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        fclose($output);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            unlink($backupPath);
            $message = trim((string) $errorOutput);
            throw new RuntimeException($message !== '' ? 'Database backup failed: '.$message : 'Database backup failed. Check that the database dump utility is installed and configured.');
        }

        clearstatcache(true, $backupPath);

        if (filesize($backupPath) === false || filesize($backupPath) === 0) {
            unlink($backupPath);
            throw new RuntimeException('The database dump utility returned an empty backup file.');
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    private function restoreSqliteDatabase(string $connectionName, array $connectionConfig, string $backupPath): void
    {
        $configuredPath = $connectionConfig['database'] ?? null;

        if (! is_string($configuredPath) || $configuredPath === ':memory:' || str_starts_with($configuredPath, 'file:')) {
            throw new RuntimeException('Restore requires a file-based SQLite database.');
        }

        $databasePath = realpath($configuredPath);

        if ($databasePath === false || ! is_file($databasePath) || ! is_writable($databasePath) || ! is_writable(dirname($databasePath))) {
            throw new RuntimeException('The configured SQLite database file must exist and be writable before it can be restored.');
        }

        $temporaryPath = $databasePath.'.restore-'.Str::uuid();
        $rollbackPath = $databasePath.'.before-restore-'.Str::uuid();

        if (! copy($backupPath, $temporaryPath)) {
            throw new RuntimeException('The selected SQLite backup could not be copied for restore.');
        }

        $databasePermissions = fileperms($databasePath);

        if ($databasePermissions === false || ! chmod($temporaryPath, $databasePermissions & 0777)) {
            @unlink($temporaryPath);

            throw new RuntimeException('The SQLite database permissions could not be preserved for restore.');
        }

        try {
            $backupConnection = new PDO('sqlite:'.$temporaryPath);
            $integrityResult = $backupConnection->query('PRAGMA integrity_check')?->fetchColumn();
            $backupConnection = null;

            if ($integrityResult !== 'ok') {
                throw new RuntimeException('The selected SQLite backup failed its integrity check.');
            }

            DB::purge($connectionName);

            if (! rename($databasePath, $rollbackPath)) {
                throw new RuntimeException('The current SQLite database could not be moved aside for restore.');
            }

            try {
                if (! rename($temporaryPath, $databasePath)) {
                    throw new RuntimeException('The selected SQLite backup could not be installed.');
                }

                $restoredIntegrity = DB::reconnect($connectionName)->getPdo()->query('PRAGMA quick_check')->fetchColumn();

                if ($restoredIntegrity !== 'ok') {
                    throw new RuntimeException('The restored SQLite database failed its integrity check.');
                }
            } catch (Throwable $exception) {
                DB::purge($connectionName);
                @unlink($databasePath);

                if (! rename($rollbackPath, $databasePath)) {
                    throw new RuntimeException('Restore failed and the original SQLite database could not be put back. The original file remains at '.$rollbackPath, previous: $exception);
                }

                DB::reconnect($connectionName);

                throw $exception;
            }

            @unlink($rollbackPath);
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    private function restoreMysqlDatabase(string $connectionName, array $connectionConfig, string $backupPath, string $backupDirectory): void
    {
        if (! function_exists('proc_open')) {
            throw new RuntimeException('The PHP proc_open function is required to restore MySQL backups.');
        }

        $safetyFilename = now()->format('M-d-Y_H-i-s-u').'-AmaderHisab-Pre-Restore-DB-Backup.sql';
        $safetyPath = $backupDirectory.DIRECTORY_SEPARATOR.$safetyFilename;

        $this->writeDatabaseBackup($connectionConfig, $safetyPath);

        try {
            $this->clearMysqlDatabase($connectionName, (string) ($connectionConfig['database'] ?? ''));
            $this->importMysqlDump($connectionConfig, $backupPath);
            DB::purge($connectionName);
            DB::reconnect($connectionName);
        } catch (Throwable $exception) {
            report($exception);

            try {
                $this->clearMysqlDatabase($connectionName, (string) ($connectionConfig['database'] ?? ''));
                $this->importMysqlDump($connectionConfig, $safetyPath);
                DB::purge($connectionName);
                DB::reconnect($connectionName);
            } catch (Throwable $recoveryException) {
                report($recoveryException);
                DB::purge($connectionName);

                throw new RuntimeException('Restore failed and automatic recovery was not successful. The pre-restore backup is available at '.$safetyPath, previous: $exception);
            }

            throw new RuntimeException('The selected backup could not be restored. The original database was recovered from the safety backup.', previous: $exception);
        }
    }

    private function clearMysqlDatabase(string $connectionName, string $databaseName): void
    {
        if ($databaseName === '') {
            throw new RuntimeException('Set a database name in the active database connection before restoring.');
        }

        $pdo = DB::connection($connectionName)->getPdo();
        $quoteIdentifier = fn (string $identifier): string => '`'.str_replace('`', '``', $identifier).'`';
        $objects = $pdo->query('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach (['VIEW', 'BASE TABLE'] as $type) {
                foreach ($objects as $object) {
                    if ($object['TABLE_TYPE'] === $type) {
                        $pdo->exec('DROP '.($type === 'VIEW' ? 'VIEW' : 'TABLE').' IF EXISTS '.$quoteIdentifier((string) $object['TABLE_NAME']));
                    }
                }
            }

            $routines = $pdo->query('SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_ASSOC);

            foreach ($routines as $routine) {
                $pdo->exec('DROP '.strtoupper((string) $routine['ROUTINE_TYPE']).' IF EXISTS '.$quoteIdentifier((string) $routine['ROUTINE_NAME']));
            }

            $events = $pdo->query('SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);

            foreach ($events as $event) {
                $pdo->exec('DROP EVENT IF EXISTS '.$quoteIdentifier((string) $event));
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    private function importMysqlDump(array $connectionConfig, string $dumpPath): void
    {
        if (! is_file($dumpPath) || ! is_readable($dumpPath) || filesize($dumpPath) === false || filesize($dumpPath) === 0) {
            throw new RuntimeException('The selected MySQL backup is empty or cannot be read.');
        }

        $binary = $this->findMysqlClient();
        $databaseName = (string) ($connectionConfig['database'] ?? '');

        if ($databaseName === '') {
            throw new RuntimeException('Set a database name in the active database connection before restoring.');
        }

        $arguments = [$binary];

        if (filled($connectionConfig['unix_socket'] ?? null)) {
            $arguments[] = '--protocol=SOCKET';
            $arguments[] = '--socket='.(string) $connectionConfig['unix_socket'];
        } else {
            $arguments[] = '--host='.(string) ($connectionConfig['host'] ?? '127.0.0.1');
            $arguments[] = '--port='.(string) ($connectionConfig['port'] ?? 3306);
        }

        $arguments[] = '--user='.(string) ($connectionConfig['username'] ?? '');
        $arguments[] = $databaseName;

        $currentEnvironment = getenv();
        $environment = is_array($currentEnvironment)
            ? array_filter($currentEnvironment, fn (string $value, string $key): bool => in_array(strtolower($key), ['path', 'systemroot', 'windir', 'temp', 'tmp'], true), ARRAY_FILTER_USE_BOTH)
            : [];
        $environment['MYSQL_PWD'] = (string) ($connectionConfig['password'] ?? '');
        $process = proc_open($arguments, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, $environment, ['bypass_shell' => true]);

        if (! is_resource($process)) {
            throw new RuntimeException('The MySQL client could not be started to import the selected backup.');
        }

        $input = fopen($dumpPath, 'rb');

        if ($input === false) {
            fclose($pipes[0]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            throw new RuntimeException('The selected MySQL backup could not be opened.');
        }

        stream_copy_to_stream($input, $pipes[0]);
        fclose($input);
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $message = trim((string) $errorOutput);

            throw new RuntimeException($message !== '' ? 'Database import failed: '.$message : 'Database import failed. Check the application log for details.');
        }
    }

    private function findMysqlClient(): string
    {
        $extension = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $binaryNames = ['mysql'.$extension, 'mariadb'.$extension];
        $candidates = [];
        $pathEnvironment = getenv('PATH');

        foreach (explode(PATH_SEPARATOR, is_string($pathEnvironment) ? $pathEnvironment : '') as $directory) {
            if ($directory === '') {
                continue;
            }

            foreach ($binaryNames as $binaryName) {
                $candidate = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$binaryName;

                if (is_file($candidate)) {
                    $candidates[] = realpath($candidate) ?: $candidate;
                }
            }
        }

        $laragonBinDirectory = dirname(base_path(), 2).DIRECTORY_SEPARATOR.'bin';

        foreach (['mysql', 'mariadb'] as $databaseDirectory) {
            foreach ($binaryNames as $binaryName) {
                $pattern = $laragonBinDirectory.DIRECTORY_SEPARATOR.$databaseDirectory.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.$binaryName;

                foreach (glob($pattern) ?: [] as $candidate) {
                    if (is_file($candidate)) {
                        $candidates[] = realpath($candidate) ?: $candidate;
                    }
                }
            }
        }

        if ($candidates === []) {
            throw new RuntimeException('Could not find the MySQL client. Add mysql to PATH or install the MySQL command-line tools.');
        }

        return $candidates[0];
    }

    private function findDumpUtility(string $driver): string
    {
        $extension = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $binaryNames = $driver === 'mariadb'
            ? ['mariadb-dump'.$extension, 'mysqldump'.$extension]
            : ['mysqldump'.$extension, 'mariadb-dump'.$extension];
        $candidates = [];
        $pathEnvironment = getenv('PATH');

        foreach (explode(PATH_SEPARATOR, is_string($pathEnvironment) ? $pathEnvironment : '') as $directory) {
            if ($directory === '') {
                continue;
            }

            foreach ($binaryNames as $binaryName) {
                $candidate = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$binaryName;

                if (is_file($candidate)) {
                    $candidates[] = realpath($candidate) ?: $candidate;
                }
            }
        }

        $laragonBinDirectory = dirname(base_path(), 2).DIRECTORY_SEPARATOR.'bin';

        foreach (['mysql', 'mariadb'] as $databaseDirectory) {
            foreach ($binaryNames as $binaryName) {
                $pattern = $laragonBinDirectory.DIRECTORY_SEPARATOR.$databaseDirectory.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.$binaryName;

                foreach (glob($pattern) ?: [] as $candidate) {
                    if (is_file($candidate)) {
                        $candidates[] = realpath($candidate) ?: $candidate;
                    }
                }
            }
        }

        $candidates = array_values(array_unique($candidates));

        if ($candidates === []) {
            throw new RuntimeException('Could not find the MySQL dump utility. Add mysqldump to PATH or install the MySQL command-line tools.');
        }

        $serverVersion = (string) DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
        preg_match_all('/(\d+)\.(\d+)/', $serverVersion, $versionMatches, PREG_SET_ORDER);
        $serverVersionParts = $versionMatches === [] ? null : end($versionMatches);

        if (is_array($serverVersionParts)) {
            foreach ($candidates as $candidate) {
                if (preg_match('/[\\\\\/](?:mysql|mariadb)-(\d+)\.(\d+)/i', $candidate, $candidateVersion)
                    && $candidateVersion[1] === $serverVersionParts[1]
                    && $candidateVersion[2] === $serverVersionParts[2]) {
                    return $candidate;
                }
            }
        }

        return $candidates[0];
    }

    /**
     * @return array<int, array{name: string, size: int, created_at: int}>
     */
    private function recentBackups(mixed $directory): array
    {
        return array_slice($this->availableBackups($directory), 0, 10);
    }

    /**
     * @return array<int, array{name: string, size: int, created_at: int}>
     */
    private function availableBackups(mixed $directory): array
    {
        if (! is_string($directory) || ! is_dir($directory) || ! is_readable($directory)) {
            return [];
        }

        $files = [];

        foreach (scandir($directory) ?: [] as $filename) {
            $isLegacyBackup = str_starts_with($filename, 'AmaderHisab-');
            $isTimestampedBackup = preg_match('/^[A-Z][a-z]{2}-\d{1,2}-\d{4}_\d{2}-\d{2}-\d{2}-\d{6}-AmaderHisab-.+\.(sql|sqlite)$/i', $filename) === 1;

            if ((! $isLegacyBackup && ! $isTimestampedBackup) || ! preg_match('/\.(sql|sqlite)$/i', $filename)) {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$filename;

            if (! is_file($path) || is_link($path)) {
                continue;
            }

            $files[] = [
                'name' => $filename,
                'size' => (int) filesize($path),
                'created_at' => (int) filemtime($path),
            ];
        }

        usort($files, fn (array $left, array $right): int => $right['created_at'] <=> $left['created_at']);

        return $files;
    }
}
