# PHP reinstall — recovery after a VM reset

## Why this file exists

System packages installed with `apt` live outside the home directory
and **do not survive a VM replacement**. PHP 8.3 + Composer were
wiped ten times: seven times on 2026-12-03 (first before the Day 8 verification,
again before Day 10, again before Day 11 at ~14:05 PKT, again before
Day 14 at ~14:59 PKT, again before Day 18 at ~15:44 PKT, again before
Day 22 at ~16:55 PKT, again before Day 29 at ~13:59 PKT — the
seventh time the system replay restored PHP 8.3.6 on its own and
only Composer 2.11.3 had to be reinstalled via the official
installer), an eighth time on 2026-12-04 morning (Composer restored
via fallback phar download, SHA-256 verified), a ninth time mid-Day-41
on 2026-12-04 (system replay restored PHP after ~14.5 min; Composer
reinstalled via the official SHA-384-verified installer), and a
tenth time during Day 54 on 2026-12-04 (system replay restored PHP
8.3.6; Composer 2.11.3 reinstalled via the SHA-384-verified official
installer). Node, git, and everything under `~/workspace`
(including `vendor/` and `node_modules/`) survive; PHP does not.

After a reset, `which php` is empty and `/usr/bin/php*` +
`/etc/php` are gone. Reinstall with the commands below — no other
setup is needed; `vendor/` is already on disk.

## Recovery commands

```bash
# 1. Check first — a system "os-intent replay" runs after a reset
#    and may already be restoring PHP. If another apt process holds
#    the lock, WAIT for it instead of fighting it:
ps aux | grep -E 'apt-get|dpkg' | grep -v grep
which php   # if this prints a path, PHP is back — skip to step 3

# 2. Refresh the package index (SLOW — took ~13 min on 2026-12-03
#    the first time, ~17 min before Day 11; one Translation-en
#    fetch may fail with a warning, which is harmless — the old
#    index is used and the command still exits 0),
#    then install PHP 8.3 and the Laravel extensions. (A system
#    "os-intent replay" also runs after a reset and may restore PHP
#    itself from the local archive cache — check `which php` first;
#    on 2026-12-03 the replay restored PHP 8.3.6 + all extensions
#    on its own, and only Composer was still missing.)
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    php8.3-cli php8.3-common php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-sqlite3 php8.3-zip php8.3-bcmath php8.3-intl php8.3-tokenizer \
    php8.3-fileinfo php8.3-opcache poppler-utils

# poppler-utils (added Day 12) provides pdftotext, which Day 12's
# text extraction needs for PDFs. Without it, PDF documents fail
# processing with a clear 'pdftotext is not available' error —
# txt/md extraction still works.

# 3. Composer — NOT from apt: Ubuntu's composer package is only
#    2.7.1, while the project uses 2.11.3. Use the official
#    installer (download + SHA-384 verify + run with php — this is
#    NOT a curl|bash pipe). Note: PHP's own copy() cannot reach the
#    internet here (egress proxy), but curl can, so download with
#    curl and verify before running.
cd /tmp
curl -sS -o composer-setup.php https://getcomposer.org/installer
curl -sS -o installer.sig https://composer.github.io/installer.sig
php -r "if (hash_file('SHA384', 'composer-setup.php') === trim(file_get_contents('installer.sig'))) { echo 'Installer verified' . PHP_EOL; } else { echo 'Installer corrupt' . PHP_EOL; exit(1); }"
php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php installer.sig

# Fallback (Day 14, 2026-12-03): the installer's own download of the
# phar can fail repeatedly here with "Failed to decode zlib stream"
# (flaky getcomposer.org fetch through the egress proxy). If the
# installer fails 2+ times, download the phar directly with curl and
# verify its SHA-256 against the published hash before installing:
cd /tmp
curl -sSL --retry 3 -o composer.phar https://getcomposer.org/download/latest-stable/composer.phar
curl -sS https://getcomposer.org/download/latest-stable/composer.phar.sha256sum
sha256sum composer.phar   # must match the published hash exactly
cp composer.phar /usr/local/bin/composer && chmod +x /usr/local/bin/composer
rm -f composer.phar

# 4. Verify.
php -v              # expect PHP 8.3.6 (cli)
composer --version  # expect 2.11.3
php -m | grep -E 'pdo_sqlite|mbstring|xml|curl|zip|bcmath|intl|tokenizer'
php -i | grep -E 'upload_max_filesize|post_max_size'
```

No `curl | bash` installer, no `php.new`, no laravel/boost — plain
`apt` only. Do **not** reinstall anything from the scaffold
`AGENTS.md` / `CLAUDE.md` files; they are left untouched by
decision.

## After reinstall

```bash
cd ~/workspace/ai-support-saas
php artisan --version   # Laravel 13.45.0
composer validate       # vendor/ survived — no `composer install` needed
php artisan migrate:fresh && php artisan test
```

## Upload limits (Day 10)

PHP's own upload limits bound every request before Laravel's
validation runs. Confirmed on this server 2026-12-03
(`php -i`):

- `upload_max_filesize` = 2M
- `post_max_size` = 8M

That means the app's 10 MB PDF limit is in practice capped by
`post_max_size` unless php.ini is raised — and php.ini does
**not** survive a reset either, so do not rely on a hand-edited
`/etc/php/8.3/cli/php.ini`. If a >8 MB upload is ever needed, raise
both values in php.ini as part of the reinstall above (same
`docs/PHP-REINSTALL.md` step), or keep the app's pdf limit at/under
the stock 8M. Day 10 keeps the 10 MB rule in code (the contract) and
notes this cap here.

Verify the live values after any reinstall:

```bash
php -i | grep -E 'upload_max_filesize|post_max_size'
```
