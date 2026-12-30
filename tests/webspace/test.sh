#!/usr/bin/env bash
#
# Installs the package on two imitated web hosts by filling in the installer, then tries updates that work and that fail.
#
# Usage:  tests/webspace/test.sh           build package and images, test, clean up
#         KEEP=1 tests/webspace/test.sh    keep it running: http://localhost:8091 and :8092, mails on :8094
#         ONLY_START=1 …                   no tests: open http://localhost:8091/installer.php yourself
#         SKIP_PACKAGE=1 …                 use the package that is already in dist/
#         Stop it:  docker compose -f tests/webspace/compose.yml down -v
set -euo pipefail

cd "$(dirname "$0")"
LOGS="$(mktemp -d)"
[ -z "${ONLY_START:-}" ] || KEEP=1
compose() { docker compose -f compose.yml "$@"; }
cleanup() {
    if [ -z "${KEEP:-}" ]; then compose down -v >/dev/null 2>&1; rm -rf ../../dist/variants; fi
    rm -rf "$LOGS"
}
trap cleanup EXIT

if [ -z "${SKIP_PACKAGE:-}" ]; then
    rm -f ../../dist/raumteiler-*.zip ../../dist/raumteiler-*.json ../../dist/installer.php
    ../../deploy/package.sh
fi
VERSION="$(tr -d '[:space:]' < ../../VERSION)"
# Special characters, to see that they survive the .env file
DB_PASSWORD='p"a$s\ #1'"'"'x'

# Newer versions to update to, signed with a key only for this test
KEYS="$(php ../../deploy/sign.php key | grep -E '^  \S+$' | tr -d ' ')"
UPDATE_PUBLIC_KEY="$(echo "$KEYS" | sed -n 1p)"
export UPDATE_SIGNING_KEY="$(echo "$KEYS" | sed -n 2p)"
rm -rf ../../dist/variants
./variants.sh "$VERSION" "$(cd ../../dist && pwd)/variants"

compose down -v >/dev/null 2>&1
compose up -d --build --wait --quiet-pull >"$LOGS/up" 2>&1 || { cat "$LOGS/up"; exit 1; }
compose exec -T db mariadb -uroot -pwebspace <<SQL
CREATE DATABASE outside; CREATE DATABASE inside; CREATE DATABASE taken;
CREATE USER kunde IDENTIFIED BY 'p"a\$s\\\\ #1\\'x';
GRANT ALL ON outside.* TO kunde; GRANT ALL ON inside.* TO kunde; GRANT ALL ON taken.* TO kunde;
CREATE TABLE taken.users (id INT);
SQL

in_host() { local host="$1"; shift; compose exec -T -u www-data "$host" "$@"; }
prepare() { # what hosts leave in a new web folder, and what the user uploads
    in_host "$1" sh -c 'echo placeholder > html/index.html; echo "# setting of the host" > html/.htaccess; cp /package/installer.php html/'
}
in_host outside sh -c 'cp /package/raumteiler-*.zip html/'
prepare outside
prepare inside
# Not allowed to write next to the web folder, so the app has to go inside
compose exec -T -u root inside chown root /home/kunde
in_host inside sed -i "s#^const RT_PACKAGE_URL = .*#const RT_PACKAGE_URL = 'http://packages/raumteiler-$VERSION.zip';#" html/installer.php

if [ -n "${ONLY_START:-}" ]; then
    echo "http://localhost:8091/installer.php (ZIP uploaded)   http://localhost:8092/installer.php (downloads it)"
    echo "Database: server db, name outside or inside, user kunde, password $DB_PASSWORD"
    echo "Mail: server mail, port 1025, no user; inbox http://localhost:8094"
    exit 0
fi

test_host() {
    set +e +o pipefail # check() counts the failures, also those of a grep without a match
    local host="$1" port="$2" url="http://localhost:$2" jar="$LOGS/$1.jar" page="$LOGS/$1.html" failed=0 asset code task path
    status() { curl -s -o /dev/null -m 20 -w '%{http_code}' "$url$1"; }
    check() { # description, expected, actual
        if [ "$2" = "$3" ]; then echo "  ✓ $1"; else echo "  ✗ $1: expected '$2', got '$3'"; failed=1; fi
    }
    title() { sed -n 's:.*<h1>\(.*\)</h1>.*:\1:p' "$page" | head -1; }
    error() { grep -o 'role="alert">[^<]*' "$page" | head -1 | cut -d'>' -f2 | cut -c1-60; }
    open_step() { curl -s -m 60 -L -b "$jar" -c "$jar" "$url/installer.php$1" -o "$page"; }
    send() { # step, fields…
        local step="$1" args=() token field; shift
        token="$(grep -o 'name="token" value="[^"]*' "$page" | head -1 | cut -d'"' -f4)"
        for field in "$@"; do args+=(--data-urlencode "$field"); done
        curl -s -m 90 -L -b "$jar" -c "$jar" "$url/installer.php$step" --data-urlencode "token=$token" "${args[@]}" -o "$page"
    }

    # --- Access
    open_step ''
    check 'installer opens' 'Willkommen bei Raumteiler' "$(title)"
    check 'code is not visible in the browser' 0 "$(curl -s "$url/raumteiler-code.php" | wc -c | tr -d ' ')"
    send '' 'code=AAAA-AAAA-AAAA'
    check 'wrong code' 'Der Code stimmt nicht.' "$(error)"
    open_step '?step=unpack'
    check 'nothing without the code' 'Willkommen bei Raumteiler' "$(title)"
    code="$(in_host "$host" grep -oE '[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}' html/raumteiler-code.php)"
    send '' "code=$(echo "$code" | tr 'A-Z' 'a-z')"
    check 'right code' 'Server' "$(title)"
    check 'requirements met' 0 "$(grep -c 'class="bad"' "$page")"

    # --- Package
    if [ "$host" = outside ]; then
        in_host "$host" sh -c 'cp html/raumteiler-*.zip /tmp/ok.zip; f=$(ls html/raumteiler-*.zip); head -c 5000000 /tmp/ok.zip > $f'
        open_step '?step=unpack&load=1'
        check 'damaged ZIP is refused' 1 "$(error | grep -c 'unvollständig')"
        in_host "$host" sh -c 'cp /tmp/ok.zip $(ls html/raumteiler-*.zip)'
    fi
    curl -s -m 60 -b "$jar" "$url/installer.php?step=unpack&load=1" -o "$page"
    for _ in $(seq 30); do
        open_step '?step=unpack'
        [ "$(title)" != 'Raumteiler wird entpackt …' ] && break
    done
    check 'website says it is being set up' 503 "$(status /index.php)"
    if [ "$host" = inside ]; then
        check 'asks the browser whether the app folder is blocked' 1 "$(grep -c 'fetch(.*raumteiler-app.*access-test.txt' "$page")"
        check 'app folder is blocked' 403 "$(status /raumteiler-app/access-test.txt)"
        open_step '?step=database'
        check 'no way around this check' 'Server' "$(title)"
        send '' protected=1
    fi

    # --- Database
    check 'step database' 'Datenbank' "$(title)"
    send '?step=database' host=db "name=$host" user=kunde password=wrong
    check 'wrong database password' 'Benutzername oder Passwort stimmt nicht.' "$(error)"
    check 'input is kept' 1 "$(grep -c "value=\"$host\"" "$page")"
    send '?step=database' host=nowhere "name=$host" user=kunde password=x
    check 'wrong database server' 1 "$(error | grep -c 'nicht erreichbar')"
    send '?step=database' host=db name=taken user=kunde "password=$DB_PASSWORD"
    check 'database of another app is refused' 1 "$(error | grep -c 'liegen schon Daten')"
    send '?step=database' host=db:3306 "name=$host" user=kunde "password=$DB_PASSWORD"

    # --- House
    check 'step house' 'Haus' "$(title)"
    check 'address is detected' 1 "$(grep -c "value=\"$url\"" "$page")"
    send '?step=house' 'house=Haus "Süd" & $Co' "url=$url/ordner" region=DE-NW
    check 'address with a folder is refused' 1 "$(error | grep -c 'Die Adresse muss')"
    send '?step=house' 'house=Haus "Süd" & $Co' "url=$url" region=DE-NW

    # --- Mail
    check 'step mail' 'E-Mail' "$(title)"
    if [ "$host" = outside ]; then
        send '?step=mail' host=mail port=1 user= password= from=haus@example.org to=mia@example.org
        check 'wrong mail server' 1 "$(error | grep -c 'Testmail konnte nicht')"
        send '?step=mail' host=mail port=1025 user= password= from=haus@example.org to=mia@example.org
        check 'test mail arrives' 1 "$(curl -s http://localhost:8094/api/v1/messages | grep -c 'Testmail von Raumteiler')"
    else
        send '?step=mail' action=skip
    fi

    # --- Admin
    check 'step admin' 'Dein Konto' "$(title)"
    send '?step=admin' name=Mia email=mia@example.org password=short repeat=short
    check 'weak password is refused' 1 "$(grep -c 'role="alert"' "$page")"
    send '?step=admin' name=Mia email=mia@example.org password=Raum-7391-teiler repeat=Raum-7391-teiler

    # --- Demo data and installation
    check 'step demo data' 'Demo-Daten' "$(title)"
    if [ "$host" = outside ]; then
        send '?step=demo' demo=1 users=1 password=Demo-7391-raum
    else
        send '?step=demo' demo=0
    fi
    check 'installed' 'Raumteiler ist startklar' "$(title)"
    check 'installer and code are gone' 0 "$(in_host "$host" sh -c 'ls html | grep -cE "installer|code|zip"')"
    check 'answers are deleted' .env,storage,webspace.json "$(in_host "$host" sh -c 'ls -A $APP_HOME/shared | sort | paste -sd, -')"
    check 'only we can read .env' 600 "$(in_host "$host" sh -c 'stat -c %a $APP_HOME/shared/.env')"
    in_host "$host" cp /package/installer.php html/
    check 'installer refuses to run again' 1 "$(curl -s "$url/installer.php" | grep -c '<h1>Raumteiler ist schon installiert')"
    in_host "$host" rm html/installer.php

    # --- The app
    rm -f "$jar"
    check 'health check' 200 "$(status /up)"
    check 'start page' 200 "$(status /)"
    check 'name of the house' 1 "$(curl -s "$url/" | grep -c 'houseName&quot;:&quot;Haus \\&quot;S')"
    check 'demo mode' "$([ "$host" = outside ] && echo 1 || echo 0)" "$(curl -s "$url/" | grep -c 'demoMode&quot;:true')"
    check 'members area asks to sign in' 302 "$(status /dashboard)"
    login() {
        rm -f "$jar"
        curl -s -b "$jar" -c "$jar" "$url/login" -o /dev/null
        curl -s -b "$jar" -c "$jar" "$url/login" -o /dev/null -H "X-XSRF-TOKEN: $(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | sed 's/%3D/=/g')" \
            --data-urlencode "email=$1" --data-urlencode "password=$2"
        curl -s -b "$jar" -o /dev/null -w '%{http_code}' "$url/dashboard"
    }
    check 'admin can sign in' 200 "$(login mia@example.org Raum-7391-teiler)"
    if [ "$host" = outside ]; then check 'demo user can sign in' 200 "$(login ms@raumteiler.test Demo-7391-raum)"; fi
    asset="$(curl -s "$url/" | grep -oE '/build/assets/app-[^"]+\.js' | head -1)"
    check 'script' 200 "$(status "$asset")"
    in_host "$host" sh -c 'echo image > html/storage/test.webp'
    check 'uploaded image' 200 "$(status /storage/test.webp)"
    check 'app stores images in the web folder' 1 "$(in_host "$host" sh -c 'php $APP_HOME/artisan config:show filesystems.disks.public.root' | grep -c '/home/kunde/html/storage')"
    for path in shared/.env shared/storage/logs/laravel.log current artisan "releases/$VERSION/composer.json" "releases/$VERSION/public/index.php"; do
        check "blocked: $path" 0 "$(status "/raumteiler-app/$path" | grep -c '^200$')"
    done
    check 'setting of the host kept' 1 "$(in_host "$host" grep -c '# setting of the host' html/.htaccess)"
    for task in raumteiler:prune raumteiler:prune-media raumteiler:check-updates; do
        check "scheduled task $task" 1 "$(in_host "$host" sh -c "php \$APP_HOME/artisan schedule:test --name=$task" 2>&1 | grep -c DONE)"
    done

    # --- Updates
    in_host "$host" sh -c "printf 'UPDATE_PUBLIC_KEY=\"%s\"\n' '$UPDATE_PUBLIC_KEY' >> \$APP_HOME/shared/.env"
    login mia@example.org Raum-7391-teiler >/dev/null
    post() { # path, more arguments for curl: as the admin
        local path="$1"; shift
        curl -s -m 60 -b "$jar" -c "$jar" "$url$path" -o "$page" -w '%{http_code}' "$@" \
            -H "X-XSRF-TOKEN: $(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | sed 's/%3D/=/g')" -H "Referer: $url/admin/updates"
    }
    dump() { # everything except what every visit changes
        compose exec -T db mariadb-dump -uroot -pwebspace --skip-comments --skip-dump-date --order-by-primary \
            --ignore-table="$host.sessions" --ignore-table="$host.cache" --ignore-table="$host.cache_locks" "$host"
    }
    runner() { curl -s -m 60 -b "$jar" -X POST "$url/raumteiler-update.php" -H "X-Raumteiler-Update: $1" -o "$page"; }
    step() { sed -n 's/.*"step":"\([a-z]*\)".*/\1/p' "$page"; }
    update() { # name of the variant, version; does what the page in the browser does
        local action=next last=''
        if [ "$host" = inside ]; then
            in_host "$host" sh -c "sed -i '/^UPDATE_URL/d' \$APP_HOME/shared/.env; echo 'UPDATE_URL=http://packages/variants/$1.json' >> \$APP_HOME/shared/.env"
            post /admin/updates/suchen -X POST >/dev/null
            check "$1: update is found" 1 "$(curl -s -b "$jar" "$url/admin/updates" | grep -c "Neuigkeit in $2")"
            post /admin/updates -X POST >/dev/null
        else
            post /admin/updates -F "package=@../../dist/variants/raumteiler-$2.zip" -F "manifest=@../../dist/variants/$1.json" >/dev/null
        fi
        check "$1: strangers can't continue it" 403 "$(curl -s -X POST -H 'X-Raumteiler-Update: next' -o /dev/null -w '%{http_code}' "$url/raumteiler-update.php")"
        dump > "$LOGS/$host.before"
        for _ in $(seq 40); do
            runner "$action"
            last="$(step)"
            case "$last" in
                unpack) check "$1: visitors still see the old version" 200 "$(status /login)" ;;
                migrate) check "$1: maintenance page" 503 "$(status /login)" ;;
                check) if [ "$(status /up)$(status /login)" = 200200 ]; then action=works; else action=broken; fi; continue ;;
                done | failed) break ;;
            esac
            action=next
        done
        cp "$page" "$LOGS/$host.result"
        check "$1: result" "$3" "$last"
        runner close
        check "$1: updater is gone" 0 "$(in_host "$host" sh -c 'ls -A html $APP_HOME/shared $APP_HOME/releases | grep -cE "raumteiler-update|update.json|package.zip|unpack-"')"
        check "$1: website is back" 200 "$(status /login)"
    }
    for variant in migration:99.1.0 dead:99.2.0 web:99.3.0; do
        update "${variant%:*}" "${variant#*:}" failed
        check "${variant%:*}: still the old version" "$VERSION" "$(in_host "$host" sh -c 'cat $APP_HOME/current')"
        check "${variant%:*}: database as before" '' "$(dump | diff "$LOGS/$host.before" - | head -5)"
        check "${variant%:*}: broken version is deleted" "$VERSION" "$(in_host "$host" sh -c 'ls $APP_HOME/releases')"
    done
    update good 99.0.0 done
    check 'new version is active' 99.0.0 "$(in_host "$host" sh -c 'cat $APP_HOME/current')"
    check 'database is updated' 1 "$(dump | grep -c 'CREATE TABLE `update_test`')"
    check 'image after the update' 200 "$(status /storage/test.webp)"
    check 'admin can still sign in' 200 "$(login mia@example.org Raum-7391-teiler)"
    check 'backups are kept, at most three' 3 "$(in_host "$host" sh -c 'ls $APP_HOME/shared/backups | wc -l' | tr -d ' ')"
    check 'only we can read backups' 600 "$(in_host "$host" sh -c 'stat -c %a $APP_HOME/shared/backups/* | sort -u')"
    check 'errors in the log' 0 "$(in_host "$host" sh -c 'cat $APP_HOME/shared/storage/logs/*.log 2>/dev/null | grep -c "ERROR\|CRITICAL"')"
    return "$failed"
}

test_old() {
    set +e
    local page
    curl -s -c "$LOGS/old.jar" http://localhost:8093/installer.php -o /dev/null
    code="$(compose exec -T old grep -oE '[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}' /tmp/html/raumteiler-code.php)"
    page="$(curl -s -L -b "$LOGS/old.jar" -c "$LOGS/old.jar" http://localhost:8093/installer.php -d "code=$code")"
    if [[ "$page" == *'ist zu alt'* && "$page" != *'laden und entpacken'* ]]; then echo '  ✓ explains the problem'; else echo "  ✗ does not explain the problem"; return 1; fi
}

test_host outside 8091 >"$LOGS/outside" 2>&1 & first=$!
test_host inside 8092 >"$LOGS/inside" 2>&1 & second=$!
test_old >"$LOGS/old" 2>&1 & third=$!
result=0
wait "$first" || result=1
wait "$second" || result=1
wait "$third" || result=1
echo "App next to the web folder, ZIP uploaded, with e-mail and demo data (PHP 8.4):"; cat "$LOGS/outside"
echo "App inside the web folder, ZIP downloaded, without e-mail and demo data (PHP 8.2):"; cat "$LOGS/inside"
echo "PHP 7.0:"; cat "$LOGS/old"
exit "$result"
