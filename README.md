# DIY-SARLOC

A simple PHP/MySQL SARLOC-style system for generating team-visible location links and receiving browser GPS positions from a public locate page.

## Current features

- Login-protected dashboard.
- Admin account created during install.
- Teams and team membership.
- Unique public locate links.
- Links are visible to all users in the assigned team.
- Public `PhoneFind` locate page with very basic unstyled HTML.
- Locate page auto-sends location immediately, then every 5 minutes while open.
- OS Grid Reference shown on locate page, dashboard, link page, and map popups.
- UK date/time display format: `dd/mm/yyyy hh:mm:ss`.
- Dashboard shows latest links, not latest raw location reports.
- Link page includes an embedded map showing the latest location pin.
- Link page has a button to show/hide past locations and route history.
- Audit logging.
- Safe `update.sh` script that preserves `includes/config.php` and the live database.

## Requirements

- Ubuntu/Debian server or container.
- Nginx.
- PHP 8.1+ with PHP-FPM.
- MariaDB/MySQL.
- PHP extensions: `pdo_mysql`, `mbstring`, `curl`.
- `git`, `rsync`, and `mysqldump`/`mariadb-dump` tools recommended.
- HTTPS strongly recommended/required for browser geolocation on normal public domains.

Install dependencies on Ubuntu 22.04:

```bash
apt update
apt install -y nginx mariadb-server mariadb-client git rsync unzip curl ca-certificates \
php-fpm php-cli php-mysql php-mbstring php-curl \
certbot python3-certbot-nginx
```

## Fresh install from GitHub

```bash
cd /var/www
git clone https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git sarloc
cd /var/www/sarloc
```

Create the database:

```sql
CREATE DATABASE sarloc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sarloc'@'localhost' IDENTIFIED BY 'CHANGE_THIS_PASSWORD';
GRANT ALL PRIVILEGES ON sarloc.* TO 'sarloc'@'localhost';
FLUSH PRIVILEGES;
```

Set permissions:

```bash
chown -R www-data:www-data /var/www/sarloc
find /var/www/sarloc -type d -exec chmod 750 {} \;
find /var/www/sarloc -type f -exec chmod 640 {} \;
chmod +x /var/www/sarloc/update.sh
```

Open the installer:

```text
https://your-domain/install.php
```

After install, lock the installer:

```bash
chmod 000 /var/www/sarloc/install.php
```

Do not delete `install.php` if the site is a Git clone. Keeping it tracked but locked avoids future Git update issues.

## Nginx

An example config is included in:

```text
nginx-sarloc.conf
```

Copy it to `/etc/nginx/sites-available/sarloc`, update the domain and PHP socket if needed, then enable it:

```bash
ln -s /etc/nginx/sites-available/sarloc /etc/nginx/sites-enabled/sarloc
nginx -t
systemctl reload nginx
```

## Safe updates from GitHub

The included updater preserves:

- `includes/config.php`
- the live database
- a full file backup
- a database dump backup when `mysqldump` is available

Run:

```bash
cd /var/www/sarloc
./update.sh
```

If Git complains about dubious ownership, run once:

```bash
git config --global --add safe.directory /var/www/sarloc
```

If local tracked files have been manually edited and you want GitHub to overwrite them while still preserving config and database:

```bash
cd /var/www/sarloc
ALLOW_DIRTY=1 ./update.sh
```

Backups are written to:

```text
/root/sarloc-update-backups
```

Database backup can be disabled with:

```bash
BACKUP_DB=0 ./update.sh
```

Service reload can be disabled with:

```bash
RUN_SERVICE_RELOAD=0 ./update.sh
```

## Important notes

- Browser geolocation normally requires HTTPS on public domains.
- Location data is sensitive. Keep user access limited and delete old incident data when no longer needed.
- `sql/schema.sql` is for initial install. `update.sh` does not auto-run SQL changes against the live database.
- `includes/config.php` must never be committed to GitHub.

## Latest changes in this build

- Dashboard now shows latest SARLOC links rather than latest received locations.
- Link view includes an embedded map with the latest location pin visible by default.
- Past locations are hidden until the "Show past locations" button is used.
- PhoneFind locate page is plain/basic HTML and sends location immediately, then every 5 minutes while open.
- OS grid references are shown on locate, dashboard, link view, and map popups.
- Admin audit logs are available from **Logs** in the top navigation.
- Public location submissions are logged as `location_received` without needing a user session.
- `update.sh` preserves `includes/config.php` and backs up the database before pulling new code.
