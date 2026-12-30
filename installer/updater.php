<?php

/*
 * Page that installs an update, started from Verwaltung → Updates. Runs without the app, see
 * App\Installation\Updater. Included by raumteiler-update.php in the web folder, which sets $home.
 */

use App\Installation\Updater;

ini_set('display_errors', '0');
@set_time_limit(300);
ignore_user_abort(true);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

require_once __DIR__.'/../app/Installation/Updater.php';

// One request at a time, even if the page is open twice
$lock = fopen($home.'/shared/.update-lock', 'c');
flock($lock, LOCK_EX);

$updater = Updater::load($home);
if ($updater === null) {
    header('Location: /admin/updates');
    exit;
}

$cookie = $_COOKIE['raumteiler_update'] ?? '';
$allowed = is_string($cookie) && hash_equals($updater->token(), $cookie);
if (! $allowed && is_string($_POST['code'] ?? null)) {
    if ($allowed = $updater->isCode($_POST['code'])) {
        setcookie('raumteiler_update', $updater->token(), [
            'path' => $_SERVER['SCRIPT_NAME'], 'httponly' => true, 'samesite' => 'Strict', 'secure' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    } else {
        sleep(1);
    }
}

// Other websites can't send this header, so this also protects against forged requests
if (isset($_SERVER['HTTP_X_RAUMTEILER_UPDATE'])) {
    header('Content-Type: application/json');
    if (! $allowed) {
        http_response_code(403);
        exit('{}');
    }
    try {
        match ($_SERVER['HTTP_X_RAUMTEILER_UPDATE']) {
            'works' => $updater->run(true),
            'broken' => $updater->run(false),
            'close' => $updater->close(),
            default => $updater->run(),
        };
        exit(json_encode($updater->status()));
    } catch (Throwable $e) {
        http_response_code(500);
        exit(json_encode(['error' => $e->getMessage()]));
    }
}

$status = $updater->status();
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Update – Raumteiler</title>
<style>
:root { --bg: #fafafa; --card: #fff; --text: #0a0a0a; --muted: #666; --border: #e2e2e2; --primary: #4f46e5; --bad: #b91c1c; --bad-soft: #fef2f2; color-scheme: light dark; }
@media (prefers-color-scheme: dark) { :root { --bg: #0a0a0a; --card: #141414; --text: #fafafa; --muted: #a3a3a3; --border: #303030; --primary: #6366f1; --bad: #fca5a5; --bad-soft: #450a0a; } }
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.55 Inter, system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 36rem; margin: 0 auto; padding: 2rem 1rem; }
header { display: flex; align-items: center; gap: .6rem; font-weight: 600; margin-bottom: 1.5rem; }
header svg { width: 2rem; height: 2rem; }
.card { background: var(--card); border: 1px solid var(--border); border-radius: .75rem; padding: 1.5rem; }
h1 { font-size: 1.5rem; line-height: 1.25; margin: 0 0 1rem; }
p { margin: 0 0 1rem; overflow-wrap: anywhere; }
progress { width: 100%; height: .75rem; accent-color: var(--primary); }
.hint { color: var(--muted); font-size: .9rem; margin: 0; }
.error { background: var(--bad-soft); color: var(--bad); border-radius: .5rem; padding: .75rem 1rem; }
input { display: block; width: 100%; margin: .3rem 0 1rem; padding: .55rem .7rem; font: inherit; color: inherit; background: var(--card); border: 1px solid var(--border); border-radius: .5rem; }
button, .button { display: inline-block; font: inherit; font-weight: 500; padding: .6rem 1.1rem; border: 0; border-radius: .5rem; background: var(--primary); color: #fff; text-decoration: none; cursor: pointer; }
:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
</style>
</head>
<body><main>
<header><svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#4f46e5"/><path d="M7 15.5 16 8l9 7.5V25a1 1 0 0 1-1 1h-5v-6h-6v6H8a1 1 0 0 1-1-1z" fill="#fff"/></svg>Raumteiler</header>
<div class="card">
<?php if (! $allowed) { ?>
    <h1>Hier läuft ein Update</h1>
    <?php if (isset($_POST['code'])) { ?><p class="error" role="alert">Der Code stimmt nicht.</p><?php } ?>
    <p>Du hast es nicht in diesem Browser gestartet. Um es fortzusetzen, gib den Wert <code>code</code> aus der Datei <code>shared/update.json</code> im App-Ordner ein. Du findest sie mit deinem FTP-Programm.</p>
    <form method="post"><label>Code<input name="code" autocomplete="off" required></label><button>Fortsetzen</button></form>
<?php } else { ?>
    <h1 id="title">Update auf Version <?= htmlspecialchars($status['to']) ?></h1>
    <div id="work"><p id="text" role="status"><?= htmlspecialchars($status['text']) ?></p><progress id="bar" max="100" value="<?= $status['percent'] ?>"></progress>
        <p class="hint">Bitte lass diese Seite geöffnet, bis das Update fertig ist.</p></div>
    <div id="stuck" hidden><p class="error" role="alert"></p><button type="button">Noch einmal versuchen</button></div>
    <div id="done" hidden><p>Raumteiler läuft jetzt in Version <?= htmlspecialchars($status['to']) ?>.</p><a class="button" href="/admin/updates">Zurück zu Raumteiler</a></div>
    <div id="failed" hidden><p>Es läuft weiter Version <?= htmlspecialchars($status['from']) ?>, eure Daten sind unverändert. Das war der Grund:</p><p class="error" role="alert"></p><a class="button" href="/admin/updates">Zurück zu Raumteiler</a></div>
    <script>
        const $ = (id) => document.getElementById(id);
        const wait = (ms) => new Promise((done) => setTimeout(done, ms));
        const send = async (action) => {
            const response = await fetch(location.pathname, { method: 'POST', headers: { 'X-Raumteiler-Update': action } });
            const text = await response.text();
            let data = {};
            try { data = JSON.parse(text); } catch { /* fatal error or time limit: the next request notices */ }
            if (!data.step) throw new Error(data.error ?? 'Der Server hat nicht richtig geantwortet.');
            return data;
        };
        // Two pages that need the new version, one of them the database
        const works = async () => {
            for (let i = 0; i < 3; i++) {
                const ok = await Promise.all(['/up', '/login'].map((url) => fetch(url, { cache: 'no-store' }).then((r) => r.ok, () => false)));
                if (ok.every(Boolean)) return true;
                await wait(2000);
            }
            return false;
        };
        const run = async () => {
            $('stuck').hidden = true;
            $('work').hidden = false;
            let failures = 0;
            let action = 'next';
            for (;;) {
                let status;
                try {
                    status = await send(action);
                    failures = 0;
                } catch (e) {
                    if (++failures < 3) { action = 'next'; await wait(2000); continue; }
                    $('work').hidden = true;
                    $('stuck').hidden = false;
                    $('stuck').querySelector('p').textContent = e.message;
                    return;
                }
                $('text').textContent = status.text;
                $('bar').value = status.percent;
                if (status.step === 'done' || status.step === 'failed') {
                    $('work').hidden = true;
                    $(status.step).hidden = false;
                    if (status.step === 'failed') {
                        $('title').textContent = 'Das Update hat nicht geklappt';
                        $('failed').querySelector('.error').textContent = status.error;
                    }
                    send('close').catch(() => {});
                    return;
                }
                action = status.step === 'check' ? ((await works()) ? 'works' : 'broken') : 'next';
            }
        };
        $('stuck').querySelector('button').onclick = run;
        run();
    </script>
<?php } ?>
</div>
</main></body></html>
