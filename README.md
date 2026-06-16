# DIY SARLOC

A simple PHP/MySQL SARLOC-style system for generating unique public location request links and viewing received coordinates behind a login.

Inspired by `chazapis/PRT4x4-SARLOC`, but rebuilt with:

- Login-protected dashboard
- Admin account setup during install
- Teams
- SARLOC links assigned to teams
- Team members can see all links created for their team
- Public location capture page using browser geolocation
- Basic locate page text/behaviour matching the original linked SARLOC project
- British National Grid / OS grid reference display
- UK date/time display format: `dd/mm/yyyy hh:mm:ss`
- Link enable/disable and optional expiry
- Location report table and map view
- Basic audit logging
- Automated update script for GitHub deployments

## Requirements

- HTTPS site. Browser geolocation will not work properly on normal HTTP except localhost.
- PHP 8.1+
- MySQL/MariaDB
- PHP extensions: `pdo_mysql`, `mbstring`, `curl`
- Nginx or Apache
- Git for update support
- `rsync` if using `update.sh` from a ZIP/manual deployment

Ubuntu/Debian dependencies:

```bash
apt update
apt install -y nginx mariadb-server git unzip curl ca-certificates rsync \
php-fpm php-cli php-mysql php-mbstring php-curl \
certbot python3-certbot-nginx
```

## Database

```sql
CREATE DATABASE sarloc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sarloc'@'localhost' IDENTIFIED BY 'change-this-password';
GRANT ALL PRIVILEGES ON sarloc.* TO 'sarloc'@'localhost';
FLUSH PRIVILEGES;
```

## Recommended Git install

```bash
cd /var/www
git clone https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git sarloc
chown -R www-data:www-data /var/www/sarloc
find /var/www/sarloc -type d -exec chmod 750 {} \;
find /var/www/sarloc -type f -exec chmod 640 {} \;
chmod 750 /var/www/sarloc/update.sh
```

Open:

```text
https://your-domain/install.php
```

The installer will:

1. Create the tables.
2. Create the first admin user.
3. Create a default team.
4. Write `includes/config.php`.

After install, lock the installer without deleting it:

```bash
chmod 000 /var/www/sarloc/install.php
```

Do **not** delete `install.php` if you installed via Git, because deleting a tracked file can make future `git pull` updates awkward. The included updater keeps it present but locked.

## Nginx

Use `nginx-sarloc.conf` as the base config. Update the domain and PHP-FPM socket.

Check your PHP-FPM socket:

```bash
ls /run/php/
```

Then test and reload:

```bash
nginx -t
systemctl reload nginx
```

Use HTTPS:

```bash
certbot --nginx -d your-domain.example
```

## Updates

From the app directory:

```bash
cd /var/www/sarloc
sudo ./update.sh
```

The updater will:

- Back up the current site
- Preserve `includes/config.php`
- Pull/sync the latest version from GitHub
- Reset ownership and permissions
- Lock `install.php` after update
- Run PHP syntax checks
- Restart PHP-FPM and reload Nginx

If you have local tracked changes and intentionally want to overwrite them:

```bash
cd /var/www/sarloc
sudo ALLOW_DIRTY=1 ./update.sh
```

Useful environment overrides:

```bash
sudo PHP_FPM_SERVICE=php8.2-fpm ./update.sh
sudo BRANCH=main ./update.sh
sudo REPO_URL=https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git ./update.sh
```

## Workflow

1. Admin installs the system.
2. Admin creates teams and users.
3. Admin assigns users to teams.
4. A logged-in user generates a SARLOC link for their team.
5. The link is visible to all users assigned to that team.
6. The public link is sent to the person needing help.
7. The public page automatically requests GPS/browser location on load.
8. Team members view reports in the dashboard, link page, or map.

## OS grid reference

The system converts WGS84 latitude/longitude to a British National Grid reference for UK locations.

If the coordinate is outside the normal OS grid area, the UI displays:

```text
Outside OS grid
```

## Security notes

This system stores sensitive live-location data. Keep access tight, use HTTPS, use strong passwords, back up carefully, and delete old incident data when no longer needed.

Recommended production hardening:

- Put the site behind HTTPS only.
- Use firewall rules or Cloudflare Access if appropriate.
- Restrict `/includes` and `/sql` in Nginx.
- Keep `install.php` locked after install.
- Regularly patch the server.
- Purge historic location reports after incidents.
