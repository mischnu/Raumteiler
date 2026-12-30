#!/usr/bin/env bash
#
# Makes newer versions out of the package in dist/, to test updates: one that works and three that are broken.
# Usage: variants.sh <version> <folder>     needs UPDATE_SIGNING_KEY; the test hosts load them from http://packages
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
VERSION="$1"
OUT="$2"
BASE="$ROOT/dist/raumteiler-$VERSION"

variant() { # version, name; changed files are in $WORK
    local version="$1" zip="$OUT/raumteiler-$1.zip"
    echo "$version" > "$WORK/VERSION"
    cp "$BASE.zip" "$zip"
    (cd "$WORK" && zip -qr -X "$zip" .)
    VERSION="$version" ZIP="$zip" php -r '
        $package = json_decode(file_get_contents($argv[1]), true);
        echo json_encode(["version" => getenv("VERSION"), "url" => "http://packages/variants/".basename(getenv("ZIP")),
            "size" => filesize(getenv("ZIP")), "sha256" => hash_file("sha256", getenv("ZIP"))] + $package);
    ' "$BASE.json" > "$WORK.json"
    printf '# News\n\n## %s\n\n- Neuigkeit in %s\n' "$version" "$version" > "$WORK.md"
    php "$ROOT/deploy/sign.php" "$WORK.json" "$WORK.md" > "$OUT/$2.json"
    rm -rf "$WORK" "$WORK.json" "$WORK.md"
}
new() { WORK="$(mktemp -d)"; mkdir -p "$WORK/database/migrations" "$WORK/bootstrap" "$WORK/routes"; }
migration() { # code of up()
    printf '<?php\nuse Illuminate\\Support\\Facades\\{DB, Schema};\nreturn new class extends Illuminate\\Database\\Migrations\\Migration {\n    public function up(): void { %s }\n};\n' "$1" \
        > "$WORK/database/migrations/2099_01_01_000000_test.php"
}

mkdir -p "$OUT"
new; migration "Schema::create('update_test', fn (\$t) => \$t->id());"
variant 99.0.0 good

new; migration "Schema::create('update_test', fn (\$t) => \$t->id()); DB::table('users')->update(['name' => 'broken']); Schema::disableForeignKeyConstraints(); Schema::drop('bookings'); throw new Exception('Broken on purpose');"
variant 99.1.0 migration

new; echo '<?php exit;' > "$WORK/bootstrap/app.php"
variant 99.2.0 dead

# Works on the command line and for the migration, but not for visitors
new; migration "Schema::table('rooms', fn (\$t) => \$t->string('update_test')->default('x'));"
echo '<?php Route::any("{any?}", fn () => abort(500))->where("any", ".*");' > "$WORK/routes/web.php"
variant 99.3.0 web
