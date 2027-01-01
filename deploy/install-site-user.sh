#!/usr/bin/env bash
# Gives the website its own account, missed-it, so a hole in it can't act as chuck. Safe to run again.
# chuck owns the code and can deploy; missed-it can read the code but write only storage/ and database/.
set -euo pipefail
[[ $(id -u) == 0 ]] || { echo 'Run with sudo bash deploy/install-site-user.sh' >&2; exit 1; }
app=/var/www/sites/missed-it/server
[[ -f "$app/artisan" && -f "$app/.env" ]] || { echo 'The application is missing.' >&2; exit 1; }
getent passwd chuck >/dev/null
getent passwd missed-it >/dev/null || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin missed-it
# The other way round is never right: missed-it must not join chuck's group.
id -nG chuck | grep -qw missed-it || usermod -aG missed-it chuck

cd "$app"
# Code: readable, never writable, by the site.
chmod -R u=rwX,go=rX vendor
chown chuck:missed-it .env && chmod 640 .env
# Artisan runs these as chuck, so the site only reads them.
chown -R chuck:missed-it bootstrap/cache
find bootstrap/cache -type d -exec chmod 2750 {} + -o -type f -exec chmod 640 {} +
# Shared: both accounts write here, and new files take the group from their folder.
chgrp -R missed-it storage database
find storage -type d -exec chmod 2770 {} + -o -type f -exec chmod 660 {} +
# SQLite makes files next to the database. The migrations beside it are code, and the site can't edit them. It could
# still swap the folder they are in, so deploy.sh runs migrations as missed-it, never as chuck.
find database -mindepth 1 -type d -exec chmod 2750 {} + -o -type f -exec chmod 640 {} +
chmod 2770 database
find database -maxdepth 1 -type f -name '*.sqlite*' -exec chmod 660 {} +
touch storage/framework/deploy.lock storage/logs/scheduler.log
chown chuck:missed-it storage/framework/deploy.lock storage/logs/scheduler.log
chmod 660 storage/framework/deploy.lock storage/logs/scheduler.log
echo 'The site account is ready.'
