<?php
// Read-only measurement harness. Usage: php bench.php <repo> <db-copy> <label>
// Boots the app in-process against a COPY of the sqlite DB, logs in as the demo
// user and measures each route: status, time (p50/max of warm runs), queries,
// DB ms, peak memory, payload size. No application code is modified.
[$_, $repo, $db, $label] = $argv + [null, null, null, 'run'];
putenv("DB_DATABASE=$db"); $_ENV['DB_DATABASE'] = $db; $_SERVER['DB_DATABASE'] = $db;
putenv('APP_ENV=local'); putenv('APP_DEBUG=false');
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

$routes = ['/', '/organizations', '/organizations?search=a', '/organizations/1/edit', '/organizations/create',
    '/contacts', '/contacts?search=a', '/contacts/1/edit', '/contacts/create', '/users', '/users/1/edit', '/reports'];
$runs = 7;
$out = [];
foreach ($routes as $uri) {
    $times = []; $q = 0; $dbms = 0.0; $size = 0; $status = 0; $shapes = [];
    for ($i = 0; $i < $runs; $i++) {
        $app->forgetScopedInstances();
        $app['auth']->forgetGuards();
        $queries = [];
        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::enableQueryLog();
        $req = Illuminate\Http\Request::create($uri, 'GET');
        $req->headers->set('X-Inertia', 'true');
        $req->headers->set('X-Inertia-Version', (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version($req));
        $user = App\Models\User::where('email', 'johndoe@example.com')->first();
        Illuminate\Support\Facades\DB::flushQueryLog();
        $app->instance('request', $req);
        $app['auth']->guard()->setUser($user);
        $t = hrtime(true);
        $res = $kernel->handle($req);
        $times[] = (hrtime(true) - $t) / 1e6;
        $log = Illuminate\Support\Facades\DB::getQueryLog();
        $q = count($log); $dbms = array_sum(array_column($log, 'time'));
        $shapes = array_count_values(array_map(fn ($l) => preg_replace('/\d+/', 'N', $l['query']), $log));
        $status = $res->getStatusCode(); $size = strlen((string) $res->getContent());
        $kernel->terminate($req, $res);
    }
    array_shift($times); sort($times);
    $out[] = ['route' => $uri, 'status' => $status, 'p50_ms' => round($times[intdiv(count($times), 2)], 2), 'max_ms' => round(max($times), 2),
        'queries' => $q, 'db_ms' => round($dbms, 2), 'max_repeat' => max($shapes ?: [0]), 'kb' => round($size / 1024, 1)];
}
$peak = round(memory_get_peak_usage(true) / 1048576, 1);
echo "### $label  (warm p50 of ".($runs - 1)." runs, peak mem $peak MB)\n\n| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |\n|---|---|---|---|---|---|---|---|\n";
foreach ($out as $r) echo "| `{$r['route']}` | {$r['status']} | {$r['p50_ms']} | {$r['max_ms']} | {$r['queries']} | {$r['db_ms']} | {$r['max_repeat']} | {$r['kb']} |\n";
file_put_contents(dirname(__FILE__)."/$label.json", json_encode($out, JSON_PRETTY_PRINT));
