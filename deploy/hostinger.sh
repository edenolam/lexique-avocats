#!/bin/bash
# Installed outside the checkout as the forced command of the production key.
set -euo pipefail
umask 077
sha=${SSH_ORIGINAL_COMMAND:-}
root="$HOME/lexique-avocats"
web="$HOME/domains/edenolam.com/public_html/lexique-avocats"
db="$root/var/database/app.sqlite"
repo=https://github.com/edenolam/lexique-avocats.git
cd "$root"
exec 9>.deploy.lock
flock -w 300 9
if [[ $sha == refresh-cnb ]]; then
    exec python3 "$root/current/bin/refresh-cnb.py" "$root/var/database"
fi
[[ $sha =~ ^[0-9a-f]{40}$ ]] || exit 64
test -s "$db"
grep -Fxq "DATABASE_DSN=sqlite:$db" .env
mkdir -p releases backups
release=$(mktemp -d "$root/releases/$sha.XXXXXXXX")
git clone --quiet --depth 1 --single-branch --branch main --bare "$repo" "$release/repo.git"
test "$(git --git-dir="$release/repo.git" rev-parse HEAD)" = "$sha"
git --git-dir="$release/repo.git" archive HEAD bin composer.json composer.lock config database/migrations public src |
    tar -x -C "$release"
rm -rf -- "$release/repo.git"
cd "$release"
ln -s "$root/.env" .env
ln -s "$root/var" var
composer install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist --optimize-autoloader
php -l public/index.php
test "$(git ls-remote "$repo" refs/heads/main | cut -f1)" = "$sha"
backup="$root/backups/${release##*/}"
mkdir "$backup"
sqlite3 "$db" ".backup '$backup/app.sqlite'"
test "$(sqlite3 "$backup/app.sqlite" 'PRAGMA quick_check')" = ok
cp -p "$web/index.php" "$backup/index.php"
cp -rp "$web/assets" "$backup/assets"
google=google3079ea9852159211.html
files=(.htaccess "$google")
test "$(cat "public/$google")" = "google-site-verification: $google"
for file in "${files[@]}"; do
    test -s "public/$file"
    test ! -L "$web/$file"
    if [[ -e "$web/$file" ]]; then
        test -f "$web/$file"
        cp -p "$web/$file" "$backup/$file"
    fi
    install -m 644 "public/$file" "$release/staged-$file"
done
php bin/migrate.php
REQUEST_METHOD=GET REQUEST_URI=/health php public/index.php | grep -q '"status":"ok"'

# Stage on the same filesystem and keep the previous entry point for rollback.
printf "<?php require '%s/public/index.php';\n" "$release" > entry.php
chmod 644 entry.php
cp -r public/assets assets
chmod -R u=rwX,go=rX assets
rollback() {
    trap - ERR
    for file in "${files[@]}"; do
        if [[ -f "$backup/$file" ]]; then
            cp -p "$backup/$file" "$release/restore-$file"
            mv -f "$release/restore-$file" "$web/$file"
        elif [[ -f "$web/$file" ]]; then
            mv "$web/$file" "$release/failed-$file"
        fi
    done
    if [[ -d "$release/old-assets" ]]; then
        if [[ -d "$web/assets" ]]; then mv "$web/assets" "$release/failed-assets"; fi
        mv "$release/old-assets" "$web/assets"
    fi
    cp -p "$backup/index.php" "$release/restore.php"
    mv -f "$release/restore.php" "$web/index.php"
    echo "Publication annulée. Base active conservée." >&2
    exit 1
}
trap rollback ERR
mv "$web/assets" old-assets
mv assets "$web/assets"
mv -f entry.php "$web/index.php"
for file in "${files[@]}"; do
    mv -f "$release/staged-$file" "$web/$file"
    cmp "public/$file" "$web/$file"
done
url=https://lexique-avocats.edenolam.com
curl -fsS --max-time 15 --retry 2 "$url/health?release=$sha" | grep -q '"status":"ok"'
curl -fsS --max-time 15 "$url/?release=$sha" -o /dev/null
curl -fsS --max-time 15 --retry 2 "$url/$google" -o "$release/google-check"
cmp "public/$google" "$release/google-check"
curl -fsS --max-time 15 --retry 2 "$url/sitemap.xml?release=$sha" -o "$release/sitemap-check"
grep -q '<sitemapindex' "$release/sitemap-check"
ln -s "$release" "$release/current-link"
mv -Tf "$release/current-link" "$root/current"
trap - ERR
echo "Version publiée : $sha"
