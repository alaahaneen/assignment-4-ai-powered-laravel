<?php
// Security probes, run against a COPY of the DB. Usage: php probe.php <repo> <db-copy> <label>
// Creates a 2nd tenant ("Evil Corp") + its users inside the copy, then issues real HTTP
// kernel requests (with session + CSRF middleware active) as different actors.
[$_, $repo, $db, $label] = $argv + [null, null, null, 'probe'];
putenv("DB_DATABASE=$db"); $_ENV['DB_DATABASE'] = $db; $_SERVER['DB_DATABASE'] = $db;
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
use App\Models\{Account, User, Contact, Organization};
use Illuminate\Support\Facades\Hash;

$acme = Account::find(1);
$evil = Account::firstOrCreate(['name' => 'Evil Corp']);
// forceFill so the probe works identically whether or not models are guarded
$mk = function ($email, $attrs) { $u = User::withTrashed()->where('email', $email)->first() ?? new User; $u->forceFill($attrs + ['email' => $email])->save(); return $u; };
$attacker = $mk('attacker@evil.test', ['account_id' => $evil->id, 'first_name' => 'Eve', 'last_name' => 'Attacker', 'password' => 'x', 'owner' => true]);
$plain = $mk('plain@acme.test', ['account_id' => $acme->id, 'first_name' => 'Pat', 'last_name' => 'Plain', 'password' => 'x', 'owner' => false]);
$victimContact = Contact::where('account_id', $acme->id)->first();
$victimOrg = Organization::where('account_id', $acme->id)->first();
$owner = User::where('email', 'johndoe@example.com')->first();

function hit($app, $kernel, $user, $method, $uri, $data = []) {
    $app->forgetScopedInstances();
    $app['auth']->forgetGuards();
    $req = Illuminate\Http\Request::create($uri, $method, $data);
    $req->headers->set('X-Inertia', 'true');
    $req->headers->set('X-Inertia-Version', (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version($req));
    $app->instance('request', $req);
    if ($user) $app['auth']->guard()->setUser($user);
    // CSRF is skipped automatically when running unit tests only; here we mark the token as valid
    // so we probe *authorization*, not CSRF (CSRF is probed separately below).
    $session = $app['session']->driver(); $session->start(); $req->setLaravelSession($session);
    $req->headers->set('X-CSRF-TOKEN', $session->token());
    $res = $kernel->handle($req);
    $kernel->terminate($req, $res);
    return $res->getStatusCode();
}
$rows = [];
$rows[] = ['IDOR read: Evil owner opens Acme contact edit page', 'GET', "/contacts/{$victimContact->id}/edit", hit($app, $kernel, $attacker, 'GET', "/contacts/{$victimContact->id}/edit")];
$before = $victimContact->fresh()->first_name;
$rows[] = ['IDOR write: Evil owner renames Acme contact', 'PUT', "/contacts/{$victimContact->id}", hit($app, $kernel, $attacker, 'PUT', "/contacts/{$victimContact->id}", ['first_name' => 'PWNED', 'last_name' => 'X'])];
$after = $victimContact->fresh()->first_name;
$rows[] = ['IDOR delete: Evil owner deletes Acme organization', 'DELETE', "/organizations/{$victimOrg->id}", hit($app, $kernel, $attacker, 'DELETE', "/organizations/{$victimOrg->id}")];
$orgDeleted = Organization::withTrashed()->find($victimOrg->id)->trashed();
Organization::withTrashed()->find($victimOrg->id)->restore();
$rows[] = ['IDOR: Evil owner edits Acme owner account (John)', 'GET', "/users/{$owner->id}/edit", hit($app, $kernel, $attacker, 'GET', "/users/{$owner->id}/edit")];
$rows[] = ['Takeover: Evil owner resets Acme owner (John) password', 'PUT', "/users/{$owner->id}", hit($app, $kernel, $attacker, 'PUT', "/users/{$owner->id}", ['first_name' => 'John', 'last_name' => 'Doe', 'email' => 'johndoe@example.com', 'owner' => '1', 'password' => 'owned-by-evil'])];
$takeover = Illuminate\Support\Facades\Hash::check('owned-by-evil', $owner->fresh()->password);
$owner->fresh()->forceFill(['password' => 'secret'])->save();
$rows[] = ['Privilege: non-owner Acme user creates an owner user', 'POST', '/users', hit($app, $kernel, $plain, 'POST', '/users', ['first_name' => 'Esc', 'last_name' => 'Alated', 'email' => 'esc'.uniqid().'@acme.test', 'owner' => '1', 'password' => 'p'])];
$rows[] = ['Privilege: non-owner Acme user promotes self to owner', 'PUT', "/users/{$plain->id}", hit($app, $kernel, $plain, 'PUT', "/users/{$plain->id}", ['first_name' => 'Pat', 'last_name' => 'Plain', 'email' => 'plain@acme.test', 'owner' => '1'])];
$plainIsOwner = (bool) $plain->fresh()->owner;
$plain->forceFill(['owner' => false])->save();
$rows[] = ['Image endpoint without login', 'GET', '/img/users/none.jpg', hit($app, $kernel, null, 'GET', '/img/users/none.jpg')];

// CSRF probe: real POST without token
$app->forgetScopedInstances(); $app['auth']->forgetGuards();
$req = Illuminate\Http\Request::create('/contacts', 'POST', ['first_name' => 'a', 'last_name' => 'b']);
$app->instance('request', $req); $app['auth']->guard()->setUser($owner);
$res = $kernel->handle($req); $csrf = $res->getStatusCode(); $kernel->terminate($req, $res);
$rows[] = ['CSRF: POST /contacts with no token', 'POST', '/contacts', $csrf];

echo "### $label\n\n| Probe | Method | URI | HTTP status |\n|---|---|---|---|\n";
foreach ($rows as $r) echo "| {$r[0]} | {$r[1]} | `{$r[2]}` | {$r[3]} |\n";
echo "\nSide effects observed: contact first_name `$before` -> `$after`; Acme org soft-deleted by attacker: ".($orgDeleted ? 'YES' : 'no')."; non-owner became owner: ".($plainIsOwner ? 'YES' : 'no')."; attacker can log in as John with new password: ".($takeover ? 'YES' : 'no')."\n";
// revert contact name inside the copy
$victimContact->fresh()->forceFill(['first_name' => $before])->save();
