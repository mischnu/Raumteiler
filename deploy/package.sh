#!/usr/bin/env bash
#
# Raumteiler – build the package for web hosts: ready to run, including vendor/ and the built frontend.
# Also contains the sources, as the AGPL requires. Works on a copy, so the project folder isn't changed.
#
# Usage:  deploy/package.sh [output folder]      default: dist
# Needs:  composer, node_modules (npm ci), zip
# Result: raumteiler-<version>.zip   content of releases/<version>, see app/Installation/Webspace.php
#         raumteiler-<version>.json  version, checksum and requirements
#         installer.php              what users upload; made for this package
#         update.json                signed, for installed apps; needs UPDATE_SIGNING_KEY (deploy/sign.php)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/dist}"
mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"
cd "$ROOT"

VERSION="$(tr -d '[:space:]' < VERSION)"
NAME="raumteiler-$VERSION"
[ -d node_modules ] || { echo "Please run npm ci first" >&2; exit 1; }

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# Nothing else, so that private files never end up in the package. New files need "git add" first.
echo "→ Copy the files under version control"
git ls-files -z \
    | while IFS= read -r -d '' file; do if [ -e "$file" ]; then printf '%s\0' "$file"; fi; done \
    | tar --null -cf - -T - | tar -xf - -C "$STAGE"
git rev-parse HEAD > "$STAGE/REVISION"

cd "$STAGE"
echo "→ Install PHP packages"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist --quiet

echo "→ Build the frontend"
ln -s "$ROOT/node_modules" node_modules
npm run build --silent -- --logLevel warn

echo "→ Remove what a web host doesn't need"
# storage/ is created by the installer outside of the version, so updates never touch it
rm -rf node_modules storage tests .github .env phpunit.xml public/hot public/storage
find . -type d -exec chmod 755 {} + && find . -type f -exec chmod 644 {} +

echo "→ Pack"
rm -f "$OUT/$NAME.zip" "$OUT/$NAME.json"
zip -qr -X "$OUT/$NAME.zip" .

VERSION="$VERSION" ZIP="$OUT/$NAME.zip" php -r '
    $require = json_decode(file_get_contents("composer.json"), true)["require"];
    $lock = json_decode(file_get_contents("composer.lock"), true);
    foreach ($lock["packages"] as $package) {
        $require += $package["require"] ?? [];
    }
    $extensions = array_map(fn ($name) => substr($name, 4), preg_grep("/^ext-/", array_keys($require)));
    sort($extensions);
    echo json_encode([
        "version" => getenv("VERSION"),
        "file" => basename(getenv("ZIP")),
        "url" => (getenv("PACKAGE_URL") ?: "https://github.com/mischnu/Raumteiler/releases/download/v".getenv("VERSION"))."/".basename(getenv("ZIP")),
        "size" => filesize(getenv("ZIP")),
        "sha256" => hash_file("sha256", getenv("ZIP")),
        "php" => ltrim($require["php"], "^>="),
        "extensions" => $extensions,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
' > "$OUT/$NAME.json"

# What installed apps ask for. The news are shown to admins before an update.
rm -f "$OUT/update.json"
if [ -n "${UPDATE_SIGNING_KEY:-}" ]; then
    php "$ROOT/deploy/sign.php" "$OUT/$NAME.json" NEWS.md > "$OUT/update.json"
else
    echo "! UPDATE_SIGNING_KEY is not set, so there is no update.json for installed apps"
fi

# The installer only accepts exactly this package
php -r '
    $package = json_decode(file_get_contents($argv[1]), true);
    echo strtr(file_get_contents("installer/installer.php"), [
        "@VERSION@" => $package["version"], "@SHA256@" => $package["sha256"], "@PHP@" => $package["php"],
        "@EXTENSIONS@" => implode(",", $package["extensions"]),
        "@PACKAGE_URL@" => $package["url"],
    ]);
' "$OUT/$NAME.json" > "$OUT/installer.php"

echo "✓ $OUT/$NAME.zip ($(find . -type f | wc -l | tr -d ' ') files, $(du -h "$OUT/$NAME.zip" | cut -f1 | tr -d ' '))"
