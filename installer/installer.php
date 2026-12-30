<?php

use App\Installation\EnvFile;
use App\Installation\Webspace;

/*
 * Raumteiler installer. Upload this file to the empty web folder of your domain and open it in the browser.
 *
 * deploy/package.sh fills in the values below. The checksum ties this file to exactly one package, so a
 * damaged or replaced ZIP is noticed.
 *
 * Important: only use syntax of PHP 7.0 here. On hosts with an old version, this file has to run far enough
 * to say so. Everything that needs the app is in App\Installation.
 *
 * Files while it runs, all deleted at the end:
 *   raumteiler-code.php            access code, next to this file
 *   <home>/shared/installer.json   answers so far
 */

const RT_VERSION = '@VERSION@';
const RT_SHA256 = '@SHA256@';
const RT_PACKAGE_URL = '@PACKAGE_URL@';
const RT_PHP = '@PHP@';
const RT_EXTENSIONS = '@EXTENSIONS@';

const RT_STEPS = [
    'server' => 'Server', 'database' => 'Datenbank', 'house' => 'Haus', 'mail' => 'E-Mail',
    'admin' => 'Dein Konto', 'demo' => 'Demo-Daten',
];

/** A problem the user can solve, shown as it is. */
class RtProblem extends Exception {}

ini_set('display_errors', '0');
error_reporting(E_ALL);
if (function_exists('set_time_limit')) {
    @set_time_limit(300);
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

try {
    rt_run();
} catch (RtProblem $e) {
    rt_page('Das hat nicht geklappt', rt_error($e->getMessage()).rt_retry());
} catch (Throwable $e) {
    rt_page('Das hat nicht geklappt', rt_error('Unerwarteter Fehler: '.$e->getMessage()).rt_retry());
}

function rt_run()
{
    if (rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') !== '') {
        throw new RtProblem('Raumteiler braucht eine eigene Domain oder Subdomain und läuft nicht in einem Unterordner. Lass die Domain bei deinem Hoster direkt auf den Ordner zeigen, in dem die installer.php liegt.');
    }
    foreach (rt_homes() as $home) {
        if (is_file($home.'/current') && rt_belongs_here($home)) {
            rt_page('Raumteiler ist schon installiert', '<p>Lösch die Datei <code>'.rt_h(basename(__FILE__)).'</code> bitte vom Webspace.</p><p><a class="button" href="/">Zur Startseite</a></p>');

            return;
        }
    }

    $access = rt_access();
    if ($access === null) {
        return;
    }

    $state = rt_load($access);
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && ! hash_equals(rt_token($access, 'form'), rt_input('token'))) {
        throw new RtProblem('Das Formular ist abgelaufen. Lade die Seite neu.');
    }

    $step = isset($_GET['step']) ? (string) $_GET['step'] : '';
    if ($step === 'unpack' && ! isset($state['release'])) {
        rt_unpack($access);

        return;
    }

    $keys = array_keys(RT_STEPS);
    $reached = isset($state['reached']) ? (int) $state['reached'] : 0;
    $index = array_search($step, $keys, true);
    if ($index === false || $index > $reached) {
        $index = $reached;
    }
    // Later steps need the unpacked version
    if (! isset($state['release'])) {
        $index = 0;
    }

    $function = 'rt_step_'.$keys[$index];
    $errors = [];
    if ($post) {
        try {
            $answers = $function($access, $state, true);
            if ($answers === null) {
                return;
            }
            $state = array_merge($state, $answers);
            $state['reached'] = max($reached, $index + 1);
            rt_save($access, $state);
            header('Location: ?step='.$keys[$index + 1], true, 303);

            return;
        } catch (RtProblem $e) {
            $errors[] = $e->getMessage();
        }
    }
    $body = $function($access, $state, false);
    rt_page(RT_STEPS[$keys[$index]], implode('', array_map('rt_error', $errors)).$body, $keys[$index], $reached);
}

// --- Access: only somebody who can read files on the server may continue ------------------------------------

/** Null if the page asking for the code has been sent. */
function rt_access()
{
    $file = __DIR__.'/raumteiler-code.php';
    if (! is_file($file)) {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= ($i === 4 || $i === 8 ? '-' : '').$letters[random_int(0, 31)];
        }
        // The browser never shows the content, because PHP stops at once
        if (@file_put_contents($file, "<?php exit; /*\n\nDein Code für den Raumteiler-Installer:\n\n    {$code}\n\n*/\n", LOCK_EX) === false) {
            throw new RtProblem('Der Installer darf in diesen Ordner nicht schreiben: '.__DIR__.' – Gib dem Ordner per FTP Schreibrechte (meist 755, bei manchen Hostern 775).');
        }
    }
    if (! preg_match('/^    ([A-Z0-9-]{14})$/m', (string) file_get_contents($file), $match)) {
        throw new RtProblem('Die Datei raumteiler-code.php ist beschädigt. Lösch sie und lade diese Seite neu.');
    }
    $access = ['code' => $match[1]];

    if (isset($_COOKIE['raumteiler_installer']) && hash_equals(rt_token($access, 'cookie'), (string) $_COOKIE['raumteiler_installer'])) {
        return $access;
    }

    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['code'])) {
        $given = preg_replace('/[^A-Z0-9]/', '', strtoupper(rt_input('code')));
        if (hash_equals(str_replace('-', '', $access['code']), $given)) {
            // Written by hand, because setcookie() knows SameSite only since PHP 7.3
            header('Set-Cookie: raumteiler_installer='.rt_token($access, 'cookie').'; Path=/; HttpOnly; SameSite=Strict'.(rt_https() ? '; Secure' : ''));
            header('Location: ?', true, 303);

            return null;
        }
        sleep(1);
        $error = rt_error('Der Code stimmt nicht.');
    }

    rt_page('Willkommen bei Raumteiler', $error.'
        <p>In wenigen Minuten ist die Raumbuchung für euer Vereinsheim startklar.</p>
        <p>Damit niemand anderes die Installation übernimmt, liegt neben der <code>'.rt_h(basename(__FILE__)).'</code> jetzt die Datei <code>raumteiler-code.php</code>. Öffne sie mit deinem FTP-Programm und gib den Code daraus ein.</p>
        <form method="post">'.rt_field('code', 'Code', '', 'placeholder="XXXX-XXXX-XXXX" autocomplete="off" autocapitalize="characters" autofocus required').'<button>Weiter</button></form>
        <p class="hint">Du brauchst außerdem die Zugangsdaten einer MySQL- oder MariaDB-Datenbank und, falls vorhanden, eines E-Mail-Postfachs.</p>');

    return null;
}

function rt_token($access, $purpose)
{
    return hash_hmac('sha256', $purpose, $access['code']);
}

// --- Step 1: server and package -----------------------------------------------------------------------------

function rt_step_server($access, $state, $post)
{
    if (isset($state['release'])) {
        if ($post) {
            if (rt_input('protected') !== '1') {
                throw new RtProblem('Der Schutz des App-Ordners ist noch nicht bestätigt.');
            }

            return ['protected' => true];
        }

        return rt_protection($access, $state);
    }

    $checks = rt_checks();
    $failed = array_filter($checks, function ($check) {
        return $check[0] === 'bad';
    });
    if ($post) {
        if ($failed) {
            throw new RtProblem('Dein Server erfüllt noch nicht alle Voraussetzungen.');
        }
        header('Location: ?step=unpack', true, 303);

        return null;
    }

    $list = '';
    foreach ($checks as $check) {
        $list .= '<li class="'.$check[0].'"><strong>'.rt_h($check[1]).'</strong><span>'.rt_h($check[2]).'</span></li>';
    }

    return '<p>Das hat der Installer über deinen Webspace herausgefunden:</p><ul class="checks">'.$list.'</ul>'
        .($failed
            ? '<p>Bitte behebe die markierten Punkte und prüfe dann erneut.</p><p><a class="button" href="?">Erneut prüfen</a></p>'
            : rt_form($access, '', 'Raumteiler '.rt_h(RT_VERSION).' laden und entpacken'));
}

/** @return array list of [ok|warn|bad, title, text] */
function rt_checks()
{
    $checks = [];
    $host = rt_host();
    if ($host !== null) {
        $checks[] = ['ok', 'Hoster', 'Vermutlich '.$host[0]];
    }

    $checks[] = version_compare(PHP_VERSION, RT_PHP, '>=')
        ? ['ok', 'PHP', 'Version '.PHP_VERSION]
        : ['bad', 'PHP', 'Version '.PHP_VERSION.' ist zu alt. Stell in der Verwaltung deines Hosters mindestens PHP '.RT_PHP.' ein, am besten die neueste Version.'];

    $missing = array_filter(array_merge(explode(',', RT_EXTENSIONS), ['pdo_mysql', 'zip']), function ($name) {
        return ! extension_loaded($name);
    });
    $checks[] = $missing
        ? ['bad', 'PHP-Erweiterungen', 'Es fehlen: '.implode(', ', $missing).'. Aktiviere sie in den PHP-Einstellungen deines Hosters oder frag den Support.']
        : ['ok', 'PHP-Erweiterungen', 'Alle vorhanden'];

    $index = __DIR__.'/index.php';
    if (is_file($index) && strpos((string) file_get_contents($index), 'Raumteiler') === false) {
        $checks[] = ['bad', 'Webordner', 'Hier liegt schon eine andere Website (index.php). Nimm einen leeren Ordner.'];
    } else {
        $home = rt_new_home();
        if ($home === null) {
            $checks[] = ['bad', 'Speicherort', 'Kein beschreibbarer Ordner gefunden. Gib dem Ordner '.__DIR__.' per FTP Schreibrechte.'];
        } elseif (rt_inside($home)) {
            $checks[] = ['ok', 'Speicherort', $home.' – im Webordner, der Zugriff von außen wird gesperrt und gleich geprüft'];
        } else {
            $checks[] = ['ok', 'Speicherort', $home.' – außerhalb des Webordners'];
        }
    }

    $checks[] = rt_https()
        ? ['ok', 'HTTPS', 'Aktiv']
        : ['warn', 'HTTPS', 'Du hast diese Seite ohne HTTPS geöffnet. Aktiviere am besten zuerst das SSL-Zertifikat bei deinem Hoster und öffne den Installer dann mit https://. Sonst gehen Passwörter unverschlüsselt durchs Netz, und Passkeys funktionieren nicht.'];

    return $checks;
}

/** One request per few seconds of work, because most hosts stop PHP after 30 seconds. */
function rt_unpack($access)
{
    foreach (rt_checks() as $check) {
        if ($check[0] === 'bad') {
            header('Location: ?', true, 303);

            return;
        }
    }

    $home = rt_new_home();
    $releases = $home.'/releases';
    if (! is_dir($releases) && ! @mkdir($releases, 0755, true)) {
        throw new RtProblem('Der Ordner '.$releases.' konnte nicht angelegt werden.');
    }
    if (! is_file($home.'/.htaccess')) {
        file_put_contents($home.'/.htaccess', "Require all denied\n");
    }
    // Reloading the page must not unpack twice at the same time
    $lock = fopen($releases.'/.lock', 'c');
    flock($lock, LOCK_EX);
    $target = $releases.'/'.RT_VERSION;
    $temporary = $releases.'/.unpack-'.RT_VERSION;
    $package = $releases.'/.package.zip';

    // 1) Get the package, uploaded next to this file or from the internet
    if (! is_dir($target) && ! is_file($package)) {
        if (! isset($_GET['load'])) {
            rt_progress('Das Paket wird geladen …', 5, '?step=unpack&load=1');

            return;
        }
        rt_get_package($package);
        rt_progress('Raumteiler wird entpackt …', 10, '?step=unpack');

        return;
    }

    // 2) Unpack it bit by bit
    if (! is_dir($target)) {
        $zip = new ZipArchive;
        if ($zip->open($package) !== true) {
            @unlink($package);
            throw new RtProblem('Das Paket lässt sich nicht öffnen. Versuch es noch einmal.');
        }
        $total = $zip->numFiles;
        $marker = $releases.'/.unpack-position';
        $position = is_dir($temporary) && is_file($marker) ? (int) file_get_contents($marker) : 0;
        $end = microtime(true) + 6;
        while ($position < $total && microtime(true) < $end) {
            $names = [];
            for ($i = $position; $i < min($position + 100, $total); $i++) {
                $names[] = $zip->getNameIndex($i);
            }
            if (! @$zip->extractTo($temporary, $names)) {
                throw new RtProblem('Beim Entpacken konnte nicht alles gespeichert werden. Ist noch genug Speicherplatz frei?');
            }
            $position += count($names);
            file_put_contents($marker, (string) $position);
        }
        $zip->close();
        if ($position < $total) {
            rt_progress('Raumteiler wird entpackt …', 10 + (int) (85 * $position / $total), '?step=unpack');

            return;
        }
        if (! rename($temporary, $target)) {
            throw new RtProblem('Der Ordner '.$target.' konnte nicht angelegt werden.');
        }
        @unlink($marker);
        @unlink($package);
    }

    // 3) Create the folders around it
    require_once $target.'/app/Installation/Webspace.php';
    $space = Webspace::create($home, __DIR__);
    $state = ['release' => RT_VERSION, 'reached' => 0, 'key' => 'base64:'.base64_encode(random_bytes(32))];
    if (rt_inside($space->home)) {
        file_put_contents($space->home.'/access-test.txt', 'raumteiler-access-test');
    } else {
        $state['protected'] = true;
        $state['reached'] = 1;
    }
    rt_save($access, $state);
    header('Location: ?', true, 303);
}

function rt_get_package($target)
{
    foreach (glob(__DIR__.'/raumteiler-*.zip') ?: [] as $file) {
        if (hash_equals(RT_SHA256, hash_file('sha256', $file))) {
            if (! copy($file, $target)) {
                throw new RtProblem('Das Paket konnte nicht kopiert werden. Ist noch genug Speicherplatz frei?');
            }

            return;
        }
        throw new RtProblem('Die Datei '.basename($file).' ist unvollständig oder gehört zu einer anderen Version. Lade raumteiler-'.RT_VERSION.'.zip noch einmal hoch (im FTP-Programm mit Übertragungsart „Binär“) oder lösch sie, dann holt der Installer das Paket selbst.');
    }

    $temporary = $target.'.part';
    $ok = false;
    if (function_exists('curl_init')) {
        $out = fopen($temporary, 'wb');
        $curl = curl_init(RT_PACKAGE_URL);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $out, CURLOPT_FOLLOWLOCATION => true, CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 240, CURLOPT_USERAGENT => 'Raumteiler-Installer',
        ]);
        $ok = curl_exec($curl);
        unset($curl);
        fclose($out);
    } elseif (ini_get('allow_url_fopen')) {
        $ok = @copy(RT_PACKAGE_URL, $temporary);
    }
    if (! $ok || ! hash_equals(RT_SHA256, hash_file('sha256', $temporary))) {
        @unlink($temporary);
        throw new RtProblem('Der Server konnte das Paket nicht herunterladen. Lade raumteiler-'.RT_VERSION.'.zip selbst herunter und leg es per FTP neben die '.basename(__FILE__).'. Danach geht es hier weiter. Adresse: '.RT_PACKAGE_URL);
    }
    rename($temporary, $target);
}

/** Only the browser can tell reliably what is reachable from outside. */
function rt_protection($access, $state)
{
    if (! empty($state['protected'])) {
        return '<p>Raumteiler '.rt_h(RT_VERSION).' ist entpackt, und der App-Ordner ist geschützt.</p><p><a class="button" href="?step=database">Weiter</a></p>';
    }
    $url = '/'.basename(rt_home($access)).'/access-test.txt';

    return '<div id="wait"><p>Der Installer prüft, ob der App-Ordner von außen gesperrt ist …</p></div>
        <div id="open" hidden>'.rt_error('Der App-Ordner ist im Internet sichtbar. So könnten Fremde eure Zugangsdaten lesen, deshalb geht es hier nicht weiter.').'
            <p>Dein Webserver beachtet die Datei <code>.htaccess</code> nicht. Frag deinen Hoster, wie du sie aktivierst, oder lass die Domain auf einen Unterordner zeigen, zum Beispiel <code>'.rt_h(basename(__DIR__)).'/web</code>. Leg die installer.php dann dort hinein.</p>
            <p><a class="button" href="?">Erneut prüfen</a></p></div>
        <noscript>'.rt_error('Für diese Prüfung muss JavaScript aktiv sein.').'</noscript>
        <form method="post" id="ok"><input type="hidden" name="token" value="'.rt_token($access, 'form').'"><input type="hidden" name="protected" value="1"></form>
        <script>
            fetch('.json_encode($url).' + "?" + Date.now(), {cache: "no-store"})
                .then(function (r) { return r.text(); })
                .then(function (text) {
                    if (text.indexOf("raumteiler-access-test") === -1) { document.getElementById("ok").submit(); return; }
                    document.getElementById("wait").hidden = true;
                    document.getElementById("open").hidden = false;
                })
                .catch(function () { document.querySelector("#wait p").textContent = "Die Prüfung hat nicht geklappt. Lade die Seite neu."; });
        </script>';
}

// --- Step 2: database ---------------------------------------------------------------------------------------

function rt_step_database($access, $state, $post)
{
    if ($post) {
        $db = ['host' => trim(rt_input('host')), 'name' => trim(rt_input('name')), 'user' => trim(rt_input('user')), 'password' => rt_password('password', $state, 'db')];
        rt_check_database($db, $access, $state);

        return ['db' => $db];
    }

    $db = isset($state['db']) ? $state['db'] : ['host' => 'localhost', 'name' => '', 'user' => ''];
    $host = rt_host();

    return '<p>Leg bei deinem Hoster eine neue, leere MySQL- oder MariaDB-Datenbank an und trag die Zugangsdaten ein.</p>'
        .($host !== null ? '<p class="note"><strong>'.rt_h($host[0]).':</strong> '.rt_h($host[1]).'</p>' : '')
        .rt_form($access,
            rt_field('host', 'Datenbank-Server', $db['host'], 'required', 'Oft „localhost“, sonst nennt ihn dein Hoster. Ein abweichender Port kommt mit Doppelpunkt dahinter.')
            .rt_field('name', 'Name der Datenbank', $db['name'], 'required autocomplete="off"')
            .rt_field('user', 'Benutzername', $db['user'], 'required autocomplete="off"')
            .rt_field('password', 'Passwort', '', 'type="password" autocomplete="off"', isset($state['db']) ? 'Leer lassen, um das eingegebene Passwort zu behalten.' : ''),
            'Verbindung testen und weiter');
}

/** "server", "server:3307" or "localhost:/path/to/mysql.sock" */
function rt_database_address($host)
{
    $parts = explode(':', $host, 2);
    $address = ['host' => $parts[0], 'port' => '3306', 'socket' => ''];
    if (isset($parts[1])) {
        $address[$parts[1] !== '' && $parts[1][0] === '/' ? 'socket' : 'port'] = $parts[1];
    }

    return $address;
}

function rt_check_database($db, $access, $state)
{
    $address = rt_database_address($db['host']);
    if (! preg_match('/^[A-Za-z0-9._-]+$/D', $address['host']) || ! ctype_digit($address['port']) || strpos($address['socket'].$db['name'], ';') !== false) {
        throw new RtProblem('Der Datenbank-Server oder der Name der Datenbank ist ungültig.');
    }
    $dsn = $address['socket'] !== '' ? 'unix_socket='.$address['socket'] : 'host='.$address['host'].';port='.$address['port'];
    try {
        $pdo = new PDO('mysql:'.$dsn.';dbname='.$db['name'].';charset=utf8mb4', $db['user'], $db['password'], [
            PDO::ATTR_TIMEOUT => 8, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } catch (PDOException $e) {
        $messages = [
            1045 => 'Benutzername oder Passwort stimmt nicht.', 1044 => 'Dieser Benutzer darf nicht auf die Datenbank zugreifen.',
            1049 => 'Diese Datenbank gibt es nicht. Prüf den Namen.', 2002 => 'Der Datenbank-Server ist nicht erreichbar. Prüf die Adresse.',
        ];
        $code = (int) $e->getCode();
        throw new RtProblem(isset($messages[$code]) ? $messages[$code] : 'Die Verbindung klappt nicht: '.$e->getMessage());
    }

    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $mariadb = stripos($version, 'mariadb') !== false;
    preg_match('/(\d+\.\d+(\.\d+)?)(?=-mariadb)|^\d+\.\d+(\.\d+)?/i', $version, $number);
    if (version_compare($number[0], $mariadb ? '10.3' : '5.7', '<')) {
        throw new RtProblem('Die Datenbank ist zu alt ('.$version.'). Raumteiler braucht mindestens MySQL 5.7 oder MariaDB 10.3.');
    }

    // Our own tables from an interrupted attempt are fine, those of another app are not
    if (! isset($state['installing']) || $state['installing'] !== $db['host'].'/'.$db['name']) {
        $ours = ['migrations'];
        foreach (glob(rt_home($access).'/releases/'.RT_VERSION.'/database/migrations/*.php') as $file) {
            preg_match_all("/Schema::create\\('(\\w+)'/", (string) file_get_contents($file), $match);
            $ours = array_merge($ours, $match[1]);
        }
        $taken = array_intersect($ours, $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        if ($taken) {
            throw new RtProblem('In dieser Datenbank liegen schon Daten einer anderen Anwendung (Tabellen: '.implode(', ', array_slice($taken, 0, 5)).'). Nimm bitte eine leere Datenbank.');
        }
    }

    try {
        $pdo->exec('CREATE TABLE raumteiler_test (id INT)');
        $pdo->exec('DROP TABLE raumteiler_test');
    } catch (PDOException $e) {
        throw new RtProblem('Der Benutzer darf in dieser Datenbank keine Tabellen anlegen und löschen. Gib ihm alle Rechte.');
    }
}

// --- Step 3: house and address ------------------------------------------------------------------------------

function rt_step_house($access, $state, $post)
{
    $regions = rt_setup($access, $state)->regions();
    if ($post) {
        $house = trim(rt_input('house'));
        $url = rtrim(trim(rt_input('url')), '/');
        $region = rt_input('region');
        if ($house === '' || strlen($house) > 200) {
            throw new RtProblem('Gib einen Namen für euer Haus ein (höchstens 200 Zeichen).');
        }
        if (! preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#iD', $url)) {
            throw new RtProblem('Die Adresse muss mit https:// beginnen und darf nur aus der Domain bestehen, zum Beispiel https://raum.example.org.');
        }
        if (! isset($regions[$region])) {
            throw new RtProblem('Wähl ein Bundesland aus.');
        }

        return ['house' => $house, 'url' => $url, 'region' => $region, 'proxy' => rt_behind_proxy()];
    }

    $selected = isset($_POST['region']) ? rt_input('region') : (isset($state['region']) ? $state['region'] : '');
    $options = '<option value="">Bitte wählen</option>';
    foreach ($regions as $key => $name) {
        $options .= '<option value="'.rt_h($key).'"'.($selected === $key ? ' selected' : '').'>'.rt_h($name).'</option>';
    }
    $url = isset($state['url']) ? $state['url'] : (rt_https() ? 'https://' : 'http://').(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '');

    return rt_form($access,
        rt_field('house', 'Name eures Hauses', isset($state['house']) ? $state['house'] : '', 'required maxlength="200" placeholder="z. B. Vereinsheim Musterdorf" autofocus')
        .rt_field('url', 'Adresse im Internet', $url, 'type="url" required', 'Aus deinem Browser übernommen. Prüf vor allem, ob ihr sie mit oder ohne „www“ nutzen wollt: Passkeys sind fest an die Adresse gebunden und funktionieren nach einer Änderung nicht mehr.')
        .'<label>Bundesland<select name="region" required>'.$options.'</select><small>Für Feiertage und Schulferien im Kalender.</small></label>',
        'Weiter');
}

// --- Step 4: e-mail -----------------------------------------------------------------------------------------

function rt_step_mail($access, $state, $post)
{
    if ($post) {
        if (rt_input('action') === 'skip') {
            return ['mail' => null];
        }
        $mail = [
            'host' => trim(rt_input('host')), 'port' => trim(rt_input('port')), 'user' => trim(rt_input('user')),
            'password' => rt_password('password', $state, 'mail'), 'from' => trim(rt_input('from')),
        ];
        $to = trim(rt_input('to'));
        if (! preg_match('/^[A-Za-z0-9.-]+$/D', $mail['host']) || ! ctype_digit($mail['port'])) {
            throw new RtProblem('Der Server oder der Port ist ungültig.');
        }
        if (! filter_var($mail['from'], FILTER_VALIDATE_EMAIL) || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RtProblem('Gib gültige E-Mail-Adressen ein.');
        }
        try {
            rt_setup($access, array_merge($state, ['mail' => $mail]))->sendTestMail($to);
        } catch (Exception $e) {
            throw new RtProblem('Die Testmail konnte nicht verschickt werden. Prüf die Zugangsdaten. Meldung des Servers: '.$e->getMessage());
        }

        return ['mail' => $mail, 'mail_to' => $to];
    }

    $mail = ! empty($state['mail']) ? $state['mail'] : ['host' => '', 'port' => '587', 'user' => '', 'from' => ''];

    return '<p>Raumteiler verschickt Einladungen, Bestätigungen und neue Passwörter per E-Mail. Trag dafür die Daten eines Postfachs ein, am besten eines auf eurer eigenen Domain.</p>'
        .rt_form($access,
            '<div class="row">'.rt_field('host', 'SMTP-Server', $mail['host'], 'required placeholder="smtp.example.org"')
            .rt_field('port', 'Port', $mail['port'], 'required inputmode="numeric"', '587 oder 465').'</div>'
            .rt_field('user', 'Benutzername', $mail['user'], 'autocomplete="off"', 'Meist die E-Mail-Adresse des Postfachs.')
            .rt_field('password', 'Passwort', '', 'type="password" autocomplete="off"', ! empty($state['mail']) ? 'Leer lassen, um das eingegebene Passwort zu behalten.' : '')
            .rt_field('from', 'Absender', $mail['from'], 'type="email" required')
            .rt_field('to', 'Testmail an', isset($state['mail_to']) ? $state['mail_to'] : '', 'type="email" required', 'Deine eigene Adresse. Schau danach auch im Spam-Ordner nach.'),
            'Testmail senden und weiter',
            '<button class="secondary" name="action" value="skip" formnovalidate>Ohne E-Mail weiter</button>');
}

// --- Step 5: first admin ------------------------------------------------------------------------------------

function rt_step_admin($access, $state, $post)
{
    if ($post) {
        $password = rt_input('password');
        $admin = ['name' => trim(rt_input('name')), 'email' => trim(rt_input('email'))];
        $setup = rt_setup($access, $state);
        rt_throw($setup->checkAdmin($admin['name'], $admin['email'], $password));
        if ($password !== rt_input('repeat')) {
            throw new RtProblem('Die beiden Passwörter sind verschieden.');
        }
        $admin['password'] = $setup->hash($password);

        return ['admin' => $admin];
    }

    $admin = isset($state['admin']) ? $state['admin'] : ['name' => '', 'email' => isset($state['mail_to']) ? $state['mail_to'] : ''];

    return ($state['mail'] ? '<p class="note">Die Testmail ist unterwegs an '.rt_h($state['mail_to']).'. Kommt nichts an, geh einen Schritt zurück und prüf die Angaben.</p>' : '')
        .'<p>Mit diesem Konto verwaltest du Räume, Vereine und Mitglieder. Passkeys kannst du später in den Einstellungen einrichten.</p>'
        .rt_form($access,
            rt_field('name', 'Dein Name', $admin['name'], 'required autocomplete="name"')
            .rt_field('email', 'E-Mail-Adresse', $admin['email'], 'type="email" required autocomplete="username"')
            .rt_field('password', 'Passwort', '', 'type="password" required minlength="10" autocomplete="new-password"', 'Mindestens 10 Zeichen mit Groß- und Kleinbuchstaben und einer Zahl.')
            .rt_field('repeat', 'Passwort wiederholen', '', 'type="password" required autocomplete="new-password"'),
            'Weiter');
}

// --- Step 6: demo data, then install ------------------------------------------------------------------------

function rt_step_demo($access, $state, $post)
{
    if (! $post) {
        $demo = rt_input('demo') === '1';

        return '<p>Fast fertig! Möchtest du Raumteiler erst mit Beispielen ausprobieren?</p>'
            .rt_form($access, '
                <label class="choice"><input type="radio" name="demo" value="0"'.($demo ? '' : ' checked').'><span><strong>Ohne Demo-Daten starten</strong>Du legst eure Räume und Vereine gleich selbst an.</span></label>
                <label class="choice"><input type="radio" name="demo" value="1"'.($demo ? ' checked' : '').'><span><strong>Demo-Daten laden</strong>Drei Räume, zwei Vereine und Beispieltermine. Solange sie geladen sind, zeigt Raumteiler ein „Demo“-Badge und schickt zum Beispiel keine E-Mails an Gäste. Löschen kannst du sie jederzeit unter Einstellungen → Demo-Daten.</span></label>
                <fieldset id="demo-users">
                    <label class="choice"><input type="checkbox" name="users" value="1"'.(rt_input('users') === '1' ? ' checked' : '').'><span><strong>Auch Demo-Benutzer anlegen</strong>Ein Genehmiger und ein Mitglied je Verein. So siehst du Raumteiler aus deren Sicht.</span></label>
                    '.rt_field('password', 'Gemeinsames Passwort der Demo-Benutzer', '', 'type="password" autocomplete="new-password"', 'Nur nötig, wenn du Demo-Benutzer anlegst. Mindestens 10 Zeichen mit Groß- und Kleinbuchstaben und einer Zahl.').'
                </fieldset>', 'Raumteiler installieren');
    }

    $demo = rt_input('demo') === '1';
    $password = $demo && rt_input('users') === '1' ? rt_input('password') : null;
    $setup = rt_setup($access, $state, true);
    if ($password !== null) {
        rt_throw($setup->checkPassword($password));
    }

    $state['installing'] = $state['db']['host'].'/'.$state['db']['name'];
    rt_save($access, $state);
    $setup->install([
        'house' => $state['house'], 'region' => $state['region'],
        'name' => $state['admin']['name'], 'email' => $state['admin']['email'], 'password' => $state['admin']['password'],
        'demo' => $demo, 'demo_password' => $password,
    ]);

    $space = rt_space($access);
    $env = $space->envPath().'/.env';
    if (file_put_contents($env, EnvFile::render(rt_env($state))) === false) {
        throw new RtProblem('Die Datei '.$env.' konnte nicht geschrieben werden.');
    }
    @chmod($env, 0600);
    // From here on, the site is public and the installer refuses to run again
    $space->activate(RT_VERSION);
    rt_done($access, $state, $demo, $space);

    return null;
}

function rt_done($access, $state, $demo, $space)
{
    $zip = __DIR__.'/raumteiler-'.RT_VERSION.'.zip';
    foreach ([$space->home.'/releases/.lock', $space->envPath().'/installer.json', $space->home.'/access-test.txt', __DIR__.'/raumteiler-code.php', $zip, __FILE__] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    clearstatcache();
    $left = array_filter([__DIR__.'/raumteiler-code.php', __FILE__], 'is_file');

    rt_page('Raumteiler ist startklar', '
        <p>'.rt_h($state['house']).' ist ab sofort unter <a href="'.rt_h($state['url']).'">'.rt_h($state['url']).'</a> erreichbar.</p>'
        .($left ? '<p class="note">Lösch bitte noch per FTP: <code>'.implode('</code>, <code>', array_map('basename', $left)).'</code></p>' : '<p>Der Installer hat sich selbst gelöscht.</p>')
        .'<h2>So geht es weiter</h2><ul>'
        .($demo
            ? '<li>Schau dich in Ruhe mit den Demo-Daten um. Löschen kannst du sie unter Einstellungen → Demo-Daten.</li>'
            : '<li>Leg unter Verwaltung eure Räume und Vereine an.</li>')
        .($state['mail']
            ? '<li>Lade danach die anderen Mitglieder ein.</li>'
            : '<li>E-Mails werden noch nicht verschickt, auch keine Einladungen. Trag dafür später die Zugangsdaten (<code>MAIL_…</code>) in diese Datei ein: <code>'.rt_h($space->envPath()).'/.env</code></li>')
        .'<li>Fülle Impressum und Datenschutzerklärung in den Einstellungen aus.</li></ul>
        <p><a class="button" href="'.rt_h($state['url']).'/login">Anmelden</a></p>');
}

// --- The app itself -----------------------------------------------------------------------------------------

/** Settings for the .env file. */
function rt_env($state)
{
    $address = rt_database_address($state['db']['host']);
    $https = strpos($state['url'], 'https://') === 0;
    $env = [
        'APP_NAME' => 'Raumteiler', 'APP_ENV' => 'production', 'APP_KEY' => $state['key'], 'APP_DEBUG' => 'false',
        'APP_URL' => $state['url'], 'APP_LOCALE' => 'de-informal', 'APP_FALLBACK_LOCALE' => 'de',
        'LOG_CHANNEL' => 'stack', 'LOG_STACK' => 'daily', 'LOG_LEVEL' => 'warning',
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => $address['host'], 'DB_PORT' => $address['port'], 'DB_SOCKET' => $address['socket'],
        'DB_DATABASE' => $state['db']['name'], 'DB_USERNAME' => $state['db']['user'], 'DB_PASSWORD' => $state['db']['password'],
        'SESSION_DRIVER' => 'database', 'SESSION_ENCRYPT' => 'true', 'SESSION_SECURE_COOKIE' => $https ? 'true' : 'false',
        'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'sync', 'DAILY_TASKS_ON_VISIT' => 'true',
    ];
    if (! empty($state['proxy'])) {
        $env['TRUSTED_PROXIES'] = '*';
    }
    $mail = ! empty($state['mail']) ? $state['mail'] : null;

    return $env + [
        'MAIL_MAILER' => $mail ? 'smtp' : 'log', 'MAIL_HOST' => $mail ? $mail['host'] : '', 'MAIL_PORT' => $mail ? $mail['port'] : '587',
        'MAIL_USERNAME' => $mail ? $mail['user'] : '', 'MAIL_PASSWORD' => $mail ? $mail['password'] : '',
        'MAIL_FROM_ADDRESS' => $mail ? $mail['from'] : '', 'MAIL_FROM_NAME' => isset($state['house']) ? $state['house'] : 'Raumteiler',
    ];
}

/** Starts the app with the answers so far, without a .env file. $install: the database may be used. */
function rt_setup($access, $state, $install = false)
{
    static $setup = null;
    if ($setup !== null) {
        return $setup;
    }
    $space = rt_space($access);
    $env = rt_env($state + ['url' => 'http://localhost', 'db' => ['host' => 'localhost', 'name' => '', 'user' => '', 'password' => '']]);
    if (! $install) {
        $env['CACHE_STORE'] = 'array';
    }
    foreach ($env as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    require_once $space->releasePath(RT_VERSION).'/vendor/autoload.php';
    $app = require $space->releasePath(RT_VERSION).'/bootstrap/app.php';
    $app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

    return $setup = $app->make('App\Installation\Setup');
}

function rt_space($access)
{
    $release = rt_home($access).'/releases/'.RT_VERSION;
    require_once $release.'/app/Installation/Webspace.php';

    return Webspace::ofRelease($release);
}

// --- Folders and answers ------------------------------------------------------------------------------------

/** Possible places for the app, the best one first. */
function rt_homes()
{
    $homes = [];
    foreach ([dirname(__DIR__), __DIR__] as $parent) {
        foreach (['', '-2', '-3', '-4', '-5'] as $suffix) {
            $homes[] = rtrim($parent, '/').'/raumteiler-app'.$suffix;
        }
    }

    return $homes;
}

function rt_belongs_here($home)
{
    $layout = @json_decode((string) @file_get_contents($home.'/shared/webspace.json'), true);

    return is_array($layout) && isset($layout['public']) && realpath($home.'/'.$layout['public']) === realpath(__DIR__);
}

/** Where to install, null if there is no writable folder. Continues an interrupted installation. */
function rt_new_home()
{
    foreach (rt_homes() as $home) {
        if (@is_dir($home) ? (@is_writable($home) && ! is_file($home.'/current') && (rt_belongs_here($home) || ! is_dir($home.'/shared'))) : @is_writable(dirname($home))) {
            return $home;
        }
    }

    return null;
}

function rt_home($access)
{
    foreach (rt_homes() as $home) {
        if (rt_belongs_here($home)) {
            return $home;
        }
    }
    throw new RtProblem('Der App-Ordner fehlt. Lade die Seite neu und fang von vorn an.');
}

function rt_inside($home)
{
    return strpos($home.'/', __DIR__.'/') === 0;
}

function rt_load($access)
{
    foreach (rt_homes() as $home) {
        $file = $home.'/shared/installer.json';
        if (rt_belongs_here($home) && is_file($file)) {
            $state = json_decode((string) file_get_contents($file), true);
            if (is_array($state) && isset($state['release']) && $state['release'] === RT_VERSION) {
                return $state;
            }
        }
    }

    return [];
}

function rt_save($access, $state)
{
    $file = rt_home($access).'/shared/installer.json';
    $old = umask(0077);
    $ok = file_put_contents($file, json_encode($state), LOCK_EX);
    umask($old);
    if ($ok === false) {
        throw new RtProblem('Die Datei '.$file.' konnte nicht geschrieben werden.');
    }
}

// --- Helpers ------------------------------------------------------------------------------------------------

/** Only for help texts, never rely on it. [name, where to find the database] or null */
function rt_host()
{
    $hosts = [
        '#^/www/htdocs/w0#' => ['All-Inkl', 'Datenbanken legst du im KAS unter „Datenbanken“ an.'],
        '#^(/kunden)?/homepages/\d+/#' => ['IONOS', 'Datenbanken legst du im Kundenkonto bei deinem Hosting-Paket an. Der Server heißt dort „Hostname“ und ist nicht „localhost“.'],
        '#^/home/strato/|^/mnt/web\d+/#' => ['Strato', 'Datenbanken legst du im Kunden-Login in der Datenbankverwaltung an. Der Server ist dort nicht „localhost“.'],
        '#^/usr/www/users/#' => ['Hetzner', 'Datenbanken legst du in der konsoleH an. Den Servernamen findest du dort bei der Datenbank.'],
        '#^/var/www/virtual/#' => ['Uberspace', 'Name und Benutzer der Datenbank beginnen mit deinem Benutzernamen. Das Passwort steht in der Datei .my.cnf in deinem Home-Verzeichnis.'],
        '#^/home/u\d+/domains/#' => ['Hostinger', 'Datenbanken legst du im hPanel unter „Datenbanken“ an.'],
        '#^/var/www/vhosts/#' => ['ein Hoster mit Plesk', 'Datenbanken legst du in Plesk unter „Datenbanken“ an.'],
    ];
    foreach ($hosts as $pattern => $host) {
        if (preg_match($pattern, __DIR__)) {
            return $host;
        }
    }

    return null;
}

function rt_https()
{
    return (! empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || rt_behind_proxy();
}

/** The host ends HTTPS on another server and passes the request on. */
function rt_behind_proxy()
{
    return (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off')
        && isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
}

function rt_throw($errors)
{
    if ($errors) {
        throw new RtProblem(implode(' ', $errors));
    }
}

function rt_input($key)
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

/** Passwords are never sent back to the browser, so an empty field keeps the known one. */
function rt_password($key, $state, $group)
{
    $given = rt_input($key);

    return $given === '' && ! empty($state[$group]['password']) ? $state[$group]['password'] : $given;
}

function rt_h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function rt_error($message)
{
    return '<p class="error" role="alert">'.rt_h($message).'</p>';
}

function rt_retry()
{
    return '<p><a class="button" href="?">Noch einmal versuchen</a></p>';
}

function rt_field($name, $label, $value, $attributes = '', $hint = '')
{
    if (strpos($attributes, 'type=') === false) {
        $attributes .= ' type="text"';
    }
    // After an error, show what was entered. Passwords are never sent back.
    if (strpos($attributes, 'type="password"') === false && isset($_POST[$name])) {
        $value = rt_input($name);
    }

    return '<label>'.rt_h($label).'<input name="'.$name.'" value="'.rt_h($value).'" '.$attributes.'>'.($hint !== '' ? '<small>'.rt_h($hint).'</small>' : '').'</label>';
}

function rt_form($access, $fields, $button, $more = '')
{
    return '<form method="post"><input type="hidden" name="token" value="'.rt_token($access, 'form').'">'.$fields.'<div class="actions"><button>'.$button.'</button>'.$more.'</div></form>';
}

function rt_progress($text, $percent, $next)
{
    header('Refresh: 0; url='.$next);
    rt_page($text, '<progress max="100" value="'.$percent.'"></progress><p class="hint">Bitte lass diese Seite geöffnet. <a href="'.rt_h($next).'">Geht es nicht weiter?</a></p>', 'server');
}

function rt_page($title, $body, $current = null, $reached = 0)
{
    $steps = '';
    if ($current !== null) {
        $i = 0;
        foreach (RT_STEPS as $key => $name) {
            $steps .= '<li'.($key === $current ? ' aria-current="step"' : '').'>'.($i <= $reached && $key !== $current ? '<a href="?step='.$key.'">'.$name.'</a>' : $name).'</li>';
            $i++;
        }
        $steps = '<ol class="steps">'.$steps.'</ol>';
    }
    echo '<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>'.rt_h($title).' – Raumteiler</title>
<style>
:root { --bg: #fafafa; --card: #fff; --text: #0a0a0a; --muted: #666; --border: #e2e2e2; --primary: #4f46e5; --soft: #eef2ff; --bad: #b91c1c; --bad-soft: #fef2f2; --ok: #15803d; --warn: #a16207; color-scheme: light dark; }
@media (prefers-color-scheme: dark) { :root { --bg: #0a0a0a; --card: #141414; --text: #fafafa; --muted: #a3a3a3; --border: #303030; --primary: #6366f1; --soft: #1e1b4b; --bad: #fca5a5; --bad-soft: #450a0a; --ok: #4ade80; --warn: #facc15; } }
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.55 Inter, system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 40rem; margin: 0 auto; padding: 2rem 1rem 4rem; }
header { display: flex; align-items: center; gap: .6rem; font-weight: 600; margin-bottom: 1.5rem; }
header svg { width: 2rem; height: 2rem; }
.card { background: var(--card); border: 1px solid var(--border); border-radius: .75rem; padding: 1.5rem; }
h1 { font-size: 1.5rem; line-height: 1.25; margin: 0 0 1rem; letter-spacing: -.01em; }
h2 { font-size: 1.05rem; margin: 1.5rem 0 .5rem; }
p { margin: 0 0 1rem; overflow-wrap: anywhere; }
a { color: var(--primary); }
@media (prefers-color-scheme: dark) { a { color: #a5b4fc; } }
code { font-size: .9em; background: var(--soft); padding: .1em .35em; border-radius: .25rem; overflow-wrap: anywhere; }
.steps { display: flex; flex-wrap: wrap; gap: .25rem 1.1rem; list-style: none; padding: 0; margin: 0 0 1rem; font-size: .875rem; color: var(--muted); counter-reset: s; }
.steps li { counter-increment: s; }
.steps li::before { content: counter(s) ". "; }
.steps [aria-current] { color: var(--text); font-weight: 600; }
.steps a { color: inherit; }
label { display: block; font-weight: 500; margin-bottom: 1rem; }
input, select { display: block; width: 100%; margin-top: .3rem; padding: .55rem .7rem; font: inherit; color: inherit; background: var(--card); border: 1px solid var(--border); border-radius: .5rem; }
input:focus-visible, select:focus-visible, button:focus-visible, a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
small, .hint { display: block; font-weight: 400; font-size: .875rem; color: var(--muted); margin-top: .3rem; }
.row { display: grid; grid-template-columns: 1fr 7rem; gap: 1rem; }
.choice { display: flex; gap: .75rem; border: 1px solid var(--border); border-radius: .5rem; padding: .9rem; font-weight: 400; cursor: pointer; }
.choice:has(:checked) { border-color: var(--primary); background: var(--soft); }
.choice input { width: auto; margin: .3rem 0 0; flex: none; align-self: flex-start; accent-color: var(--primary); }
.choice strong { display: block; font-weight: 600; }
fieldset { border: 0; margin: 0 0 1rem; padding: 0 0 0 1.5rem; }
form:has([name=demo][value="0"]:checked) #demo-users { display: none; }
fieldset:has([name=users]:not(:checked)) > label:not(.choice) { display: none; }
.actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
button, .button { display: inline-block; font: inherit; font-weight: 500; padding: .6rem 1.1rem; border: 1px solid var(--primary); border-radius: .5rem; background: var(--primary); color: #fff !important; text-decoration: none; cursor: pointer; }
.secondary { background: transparent; border-color: var(--border); color: var(--text) !important; }
button[disabled] { opacity: .6; cursor: wait; }
.error { background: var(--bad-soft); color: var(--bad); border-radius: .5rem; padding: .75rem 1rem; }
.note { background: var(--soft); border-radius: .5rem; padding: .75rem 1rem; }
.checks { list-style: none; padding: 0; margin: 0 0 1rem; }
.checks li { padding: .6rem 0 .6rem 1.75rem; border-top: 1px solid var(--border); position: relative; overflow-wrap: anywhere; }
.checks span { display: block; color: var(--muted); font-size: .9rem; }
.checks li::before { position: absolute; left: 0; font-weight: 700; }
.checks .ok::before { content: "✓"; color: var(--ok); }
.checks .warn::before { content: "!"; color: var(--warn); left: .25rem; }
.checks .bad::before { content: "✗"; color: var(--bad); }
progress { width: 100%; height: .75rem; accent-color: var(--primary); }
</style>
</head>
<body><main>
<header><svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#4f46e5"/><path d="M7 15.5 16 8l9 7.5V25a1 1 0 0 1-1 1h-5v-6h-6v6H8a1 1 0 0 1-1-1z" fill="#fff"/></svg>Raumteiler</header>
'.$steps.'<div class="card"><h1>'.rt_h($title).'</h1>'.$body.'</div>
</main>
<script>
addEventListener("submit", function (e) { setTimeout(function () { e.target.querySelectorAll("button").forEach(function (b) { b.disabled = true; }); }); });
</script>
</body></html>';
}
