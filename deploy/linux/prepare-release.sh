#!/usr/bin/env bash
# Prepare a NEW release only. Never migrate, switch traffic, or restart services.
set -euo pipefail
umask 027
if [[ $# != 3 ]]; then
  echo 'Usage: bash prepare-release.sh SOURCE_REPOSITORY RELEASE_ROOT COMMIT_SHA' >&2
  exit 2
fi
src=$(realpath "$1")
root=$(realpath "$2")
sha=$3
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo 'Use a full reviewed commit SHA' >&2; exit 2; }
[[ -d "$root/releases" && -d "$root/shared" && -f "$root/shared/.env" ]] || { echo 'Release root and private shared environment must already exist' >&2; exit 2; }
[[ "$root" != "$src" && "$root" != / && "$root" != /cdata/outraqhq ]] || exit 2
[[ "$root/" != "$src/"* && "$src/" != "$root/"* ]] || exit 2
[[ ! -L "$root/releases" && ! -L "$root/shared" && ! -L "$root/shared/.env" ]] || exit 2
[[ "$(stat -c %a "$root/shared/.env")" =~ ^(600|640)$ ]] || { echo 'Shared environment must have mode 600 or 640' >&2; exit 2; }
for d in storage/app storage/logs; do
  [[ -d "$root/shared/$d" && ! -L "$root/shared/$d" ]] || { echo 'Shared storage directories required' >&2; exit 2; }
done
git -C "$src" cat-file -e "$sha^{commit}"
final="$root/releases/$sha"
[[ ! -e "$final" && ! -L "$final" ]] || { echo 'Release already exists' >&2; exit 2; }
mkdir "$final"
# Leave incomplete releases for inspection, never select them as current.
trap 'echo "Preparation failed; release is NOT ready: $final" >&2' ERR
git -C "$src" archive "$sha" | tar -x -C "$final"
cd "$final"
ln -s "$root/shared/.env" .env
for d in app logs; do
  rm -rf -- "storage/$d"
  ln -s "$root/shared/storage/$d" "storage/$d"
done
mkdir -p storage/framework/{cache/data,sessions,views} bootstrap/cache
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
composer check-platform-reqs --no-dev
composer audit --locked --no-interaction
php artisan portal:production-check
php artisan config:cache
php artisan route:cache
php artisan view:cache
printf '%s\n' "$sha" > .release-ready
echo "Prepared $final; no migrations or traffic switch performed."
