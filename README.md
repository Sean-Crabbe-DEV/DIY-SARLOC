# SARLOC Team System

A simple PHP/MySQL SARLOC-style system for generating unique location request links and viewing received coordinates behind a login.

This is inspired by the original PRT4x4-SARLOC project, but adds:

- Login-protected dashboard
- Admin account setup during install
- Teams
- SARLOC links assigned to teams
- Team members can see links created for their team
- Public location capture page using browser geolocation
- Link enable/disable and optional expiry
- Location report table and map view
- Basic audit logging

## Requirements

- HTTPS site. Browser geolocation will not work properly on normal HTTP except localhost.
- PHP 8.1+
- MySQL/MariaDB
- PHP extensions: `pdo_mysql`, `mbstring`
- Nginx or Apache

## Recommended install on Ubuntu/Debian

```bash
apt update
apt install nginx mariadb-server php-fpm php-mysql php-mbstring unzip -y
```

Create a database and user:

```sql
CREATE DATABASE sarloc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sarloc'@'localhost' IDENTIFIED BY 'change-this-password';
GRANT ALL PRIVILEGES ON sarloc.* TO 'sarloc'@'localhost';
FLUSH PRIVILEGES;
```

Copy the files to your web root, for example:

```bash
mkdir -p /var/www/sarloc
cp -r . /var/www/sarloc/
chown -R www-data:www-data /var/www/sarloc
find /var/www/sarloc -type d -exec chmod 750 {} \;
find /var/www/sarloc -type f -exec chmod 640 {} \;
```

Open the site in a browser and go to:

```text
https://your-domain/install.php
```

The installer will:

1. Create the tables.
2. Create the first admin user.
3. Create a default team.
4. Write `includes/config.php`.

After install, delete or block `install.php`:

```bash
rm /var/www/sarloc/install.php
```

## Nginx example

See `nginx-sarloc.conf`.

Important security points:

- Block access to `/includes` and `/sql`.
- Use HTTPS.
- Do not expose database credentials.
- Delete old incident location reports once no longer needed.

## Workflow

1. Admin installs the system.
2. Admin creates teams and users.
3. Admin assigns users to teams.
4. A logged-in user generates a SARLOC link for their team.
5. The link is visible to all users assigned to that team.
6. The public link is sent to the person needing help.
7. They press **Send my location** and allow location permission.
8. Team members view the received reports in the dashboard/link page/map.

## Notes

This system stores live-location data, so treat it as sensitive personal data. Keep access tight, keep the server patched, use strong passwords, and purge data after use.
