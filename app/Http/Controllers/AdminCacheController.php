<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

/** Admin cache monitoring: the app cache store, its entries, framework caches and OPcache. */
class AdminCacheController extends Controller
{
    public function index(Request $request): View
    {
        $storeName = config('cache.default');
        $driver = config("cache.stores.{$storeName}.driver");
        $prefix = (string) config('cache.prefix');
        $q = trim((string) $request->query('q'));

        $summary = ['Store' => $storeName, 'Driver' => $driver, 'Prefix' => $prefix !== '' ? $prefix : '—'];
        $entries = null;

        if ($driver === 'database') {
            $table = config("cache.stores.{$storeName}.table", 'cache');
            $conn = DB::connection(config("cache.stores.{$storeName}.connection"));
            $now = time();
            $summary['Entries'] = $conn->table($table)->count();
            $summary['Expired (not yet purged)'] = $conn->table($table)->where('expiration', '<=', $now)->count();
            $summary['Total size'] = $this->bytes((int) $conn->table($table)->sum(DB::raw('length(value)')));
            $summary['Locks held'] = $conn->table(config("cache.stores.{$storeName}.lock_table", 'cache_locks'))->count();
            $entries = $conn->table($table)
                ->select('key', 'expiration', DB::raw('length(value) as size'))
                ->when($q !== '', fn ($w) => $w->where('key', 'like', "%{$q}%"))
                ->orderByDesc('size')
                ->paginate(50)
                ->withQueryString()
                ->through(fn ($r) => (object) [
                    'key' => $prefix !== '' && str_starts_with($r->key, $prefix) ? substr($r->key, strlen($prefix)) : $r->key,
                    'size' => $this->bytes((int) $r->size),
                    'expires' => $r->expiration >= 9999999999 ? 'never' : ($r->expiration <= $now ? 'expired' : now()->setTimestamp($r->expiration)->diffForHumans()),
                ]);
        } elseif ($driver === 'file') {
            $path = config("cache.stores.{$storeName}.path");
            $files = File::isDirectory($path) ? File::allFiles($path) : [];
            $summary['Files'] = count($files);
            $summary['Total size'] = $this->bytes(array_sum(array_map(fn ($f) => $f->getSize(), $files)));
        }

        // Round-trip health check.
        $probe = 'admin-cache-probe';
        $t = microtime(true);
        $ok = false;
        try {
            Cache::put($probe, $token = bin2hex(random_bytes(4)), 30);
            $ok = Cache::get($probe) === $token;
            Cache::forget($probe);
        } catch (\Throwable) {
        }
        $summary['Health'] = ($ok ? 'OK' : 'FAILING').' · '.round((microtime(true) - $t) * 1000, 1).' ms round-trip';

        $framework = [
            'Config' => app()->configurationIsCached(),
            'Routes' => app()->routesAreCached(),
            'Events' => app()->eventsAreCached(),
        ];
        $viewPath = config('view.compiled');
        $views = File::isDirectory($viewPath) ? File::files($viewPath) : [];
        $compiledViews = ['count' => count($views), 'size' => $this->bytes(array_sum(array_map(fn ($f) => $f->getSize(), $views)))];

        $opcache = null;
        if (function_exists('opcache_get_status') && ($s = @opcache_get_status(false))) {
            $mem = $s['memory_usage'];
            $st = $s['opcache_statistics'];
            $opcache = [
                'Enabled' => $s['opcache_enabled'] ? 'yes' : 'no',
                'Memory used' => $this->bytes($mem['used_memory']).' of '.$this->bytes($mem['used_memory'] + $mem['free_memory'] + $mem['wasted_memory']),
                'Wasted' => round($mem['current_wasted_percentage'], 1).'%',
                'Cached scripts' => $st['num_cached_scripts'],
                'Hit rate' => round($st['opcache_hit_rate'], 1).'%',
                'Restarts (oom/manual)' => $st['oom_restarts'].'/'.$st['manual_restarts'],
            ];
        }

        return view('admin.cache', compact('summary', 'entries', 'q', 'framework', 'compiledViews', 'opcache', 'driver'));
    }

    public function forget(Request $request): RedirectResponse
    {
        $key = (string) $request->validate(['key' => 'required|string|max:255'])['key'];
        Cache::forget($key);

        return back()->with('status', "Forgot cache key {$key}.");
    }

    public function purgeExpired(): RedirectResponse
    {
        $store = config('cache.default');
        if (config("cache.stores.{$store}.driver") !== 'database') {
            return back()->withErrors(['admin' => 'Purging expired entries is only supported for the database store.']);
        }
        $n = DB::connection(config("cache.stores.{$store}.connection"))
            ->table(config("cache.stores.{$store}.table", 'cache'))
            ->where('expiration', '<=', time())->delete();

        return back()->with('status', "Purged {$n} expired entries.");
    }

    public function clear(Request $request): RedirectResponse
    {
        $what = $request->validate(['what' => 'required|in:app,views,framework,opcache'])['what'];
        $message = match ($what) {
            'app' => tap('Application cache flushed.', fn () => Cache::flush()),
            'views' => tap('Compiled views cleared.', fn () => Artisan::call('view:clear')),
            'framework' => tap('Config, route and event caches cleared.', function () {
                Artisan::call('config:clear');
                Artisan::call('route:clear');
                Artisan::call('event:clear');
            }),
            'opcache' => function_exists('opcache_reset') && @opcache_reset() ? 'OPcache reset.' : 'OPcache is not available.',
        };

        return back()->with('status', $message);
    }

    private function bytes(int|float $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $u) {
            if ($b < 1024 || $u === 'GB') {
                return ($u === 'B' ? $b : round($b, 1)).' '.$u;
            }
            $b /= 1024;
        }
    }
}
