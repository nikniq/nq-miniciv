<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/** Admin: read-only server health and the most recent log entries. */
class AdminSystemController extends Controller
{
    /** How much of the end of the log to read. */
    private const LOG_TAIL_BYTES = 512 * 1024;

    public function index(Request $request): View
    {
        $level = in_array($request->query('level'), ['all', 'error', 'warning'], true) ? $request->query('level') : 'error';

        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());

        $info = [
            'Environment' => app()->environment().(config('app.debug') ? ' · debug ON' : ''),
            'PHP' => PHP_VERSION,
            'Laravel' => app()->version(),
            'Database' => config('database.default').' · '.$this->databaseSize(),
            'Queue' => config('queue.default').$this->queueCounts(),
            'Cache store' => config('cache.default'),
            'Session driver' => config('session.driver'),
            'Disk free' => $free && $total ? $this->bytes($free).' of '.$this->bytes($total).' ('.round($free / $total * 100).'% free)' : 'unknown',
            'Memory limit' => ini_get('memory_limit'),
            'Server time' => now()->toDayDateTimeString().' ('.config('app.timezone').')',
        ];
        $warnings = array_values(array_filter([
            app()->isProduction() && config('app.debug') ? 'APP_DEBUG is on in production: error pages show stack traces and secrets.' : null,
            $free && $total && $free / $total < 0.1 ? 'Less than 10% disk space left.' : null,
            ! is_writable(storage_path('logs')) ? 'storage/logs is not writable.' : null,
        ]));

        [$file, $entries, $counts] = $this->logEntries($level);

        return view('admin.system', compact('info', 'warnings', 'file', 'entries', 'counts', 'level'));
    }

    private function databaseSize(): string
    {
        try {
            $conn = DB::connection();
            if ($conn->getDriverName() === 'sqlite') {
                $path = $conn->getDatabaseName();

                return is_file($path) ? $this->bytes(filesize($path)) : 'in memory';
            }
            if (in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
                $b = (int) DB::selectOne('select sum(data_length + index_length) as b from information_schema.tables where table_schema = ?', [$conn->getDatabaseName()])->b;

                return $this->bytes($b);
            }
            if ($conn->getDriverName() === 'pgsql') {
                return $this->bytes((int) DB::selectOne('select pg_database_size(current_database()) as b')->b);
            }
        } catch (\Throwable) {
        }

        return 'size unknown';
    }

    private function queueCounts(): string
    {
        try {
            $parts = [];
            if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
                $parts[] = DB::table('jobs')->count().' waiting';
            }
            if (Schema::hasTable('failed_jobs')) {
                $parts[] = DB::table('failed_jobs')->count().' failed';
            }

            return $parts ? ' · '.implode(', ', $parts) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** The newest log file's recent entries, newest first. */
    private function logEntries(string $level): array
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $file = $files[0] ?? null;
        if (! $file) {
            return [null, [], []];
        }

        $size = filesize($file);
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - self::LOG_TAIL_BYTES));
        $text = stream_get_contents($fh);
        fclose($fh);

        preg_match_all('/^\[(\d{4}-\d\d-\d\d[ T][\d:.+-]+)\] (\w+)\.(\w+): (.*?)(?=^\[\d{4}-\d\d-\d\d[ T]|\z)/ms', $text, $m, PREG_SET_ORDER);
        $rank = ['debug' => 0, 'info' => 1, 'notice' => 2, 'warning' => 3, 'error' => 4, 'critical' => 5, 'alert' => 6, 'emergency' => 7];
        $min = ['all' => 0, 'warning' => 3, 'error' => 4][$level];
        $counts = [];
        $entries = [];
        foreach (array_reverse($m) as $e) {
            $lvl = strtolower($e[3]);
            $counts[$lvl] = ($counts[$lvl] ?? 0) + 1;
            if (($rank[$lvl] ?? 0) < $min || count($entries) >= 100) {
                continue;
            }
            $body = rtrim($e[4]);
            $nl = strpos($body, "\n");
            $entries[] = [
                'time' => $e[1],
                'level' => $lvl,
                'message' => mb_strimwidth($nl === false ? $body : substr($body, 0, $nl), 0, 400, '…'),
                'detail' => $nl === false ? null : mb_strimwidth(substr($body, $nl + 1), 0, 6000, "\n…"),
            ];
        }

        return [['name' => basename($file), 'size' => $this->bytes($size), 'modified' => date('Y-m-d H:i', filemtime($file))], $entries, $counts];
    }

    private function bytes(int|float $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $u) {
            if ($b < 1024 || $u === 'TB') {
                return ($u === 'B' ? $b : round($b, 1)).' '.$u;
            }
            $b /= 1024;
        }
    }
}
