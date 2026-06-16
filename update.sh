#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
REPO_URL="${REPO_URL:-https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git}"
REMOTE="${REMOTE:-origin}"
BRANCH="${BRANCH:-}"
BACKUP_ROOT="${BACKUP_ROOT:-/root/sarloc-update-backups}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.1-fpm}"
RUN_SERVICE_RELOAD="${RUN_SERVICE_RELOAD:-1}"
ALLOW_DIRTY="${ALLOW_DIRTY:-0}"
BACKUP_DB="${BACKUP_DB:-1}"
LOCK_INSTALLER="${LOCK_INSTALLER:-1}"

cd "$APP_DIR"

echo "SARLOC updater"
echo "App directory: $APP_DIR"
echo "Repository: $REPO_URL"
echo "Config: preserved"
echo "Database: preserved; backup attempted when config and mysqldump are available"

# Avoid Git dubious-ownership errors when the repo is owned by www-data but updated as root.
if command -v git >/dev/null 2>&1; then
  git config --global --add safe.directory "$APP_DIR" >/dev/null 2>&1 || true
fi

mkdir -p "$BACKUP_ROOT"
stamp="$(date +%Y%m%d-%H%M%S)"
file_backup="$BACKUP_ROOT/sarloc-files-$stamp.tar.gz"
config_backup="$BACKUP_ROOT/config-$stamp.php"
db_backup="$BACKUP_ROOT/sarloc-db-$stamp.sql"

cleanup_files=()
cleanup() {
  for f in "${cleanup_files[@]:-}"; do
    [ -n "$f" ] && [ -f "$f" ] && rm -f "$f"
  done
}
trap cleanup EXIT

get_config_value() {
  local key="$1"
  php -r '
    $cfgFile = $argv[1];
    $key = $argv[2];
    if (!is_file($cfgFile)) { exit(1); }
    $cfg = require $cfgFile;
    $db = $cfg["db"] ?? [];
    $value = $db[$key] ?? "";
    if (is_array($value)) { exit(1); }
    echo (string)$value;
  ' "$APP_DIR/includes/config.php" "$key"
}

backup_database() {
  if [ "$BACKUP_DB" != "1" ]; then
    echo "Database backup skipped because BACKUP_DB=$BACKUP_DB."
    return 0
  fi
  if [ ! -f includes/config.php ]; then
    echo "No includes/config.php found; database backup skipped."
    return 0
  fi
  if ! command -v mysqldump >/dev/null 2>&1; then
    echo "mysqldump not found; database backup skipped. Install with: apt install mariadb-client -y"
    return 0
  fi

  local db_host db_port db_name db_user db_pass defaults_file
  db_host="$(get_config_value host || true)"
  db_port="$(get_config_value port || true)"
  db_name="$(get_config_value database || true)"
  db_user="$(get_config_value username || true)"
  db_pass="$(get_config_value password || true)"
  db_host="${db_host:-localhost}"
  db_port="${db_port:-3306}"

  if [ -z "$db_name" ] || [ -z "$db_user" ]; then
    echo "Could not read database name/user from includes/config.php; database backup skipped."
    return 0
  fi

  defaults_file="$(mktemp)"
  cleanup_files+=("$defaults_file")
  chmod 600 "$defaults_file"
  cat > "$defaults_file" <<EOF
[client]
user=$db_user
password=$db_pass
host=$db_host
port=$db_port
EOF

  echo "Creating database backup: $db_backup"
  if mysqldump --defaults-extra-file="$defaults_file" --single-transaction --quick --routines --triggers "$db_name" > "$db_backup"; then
    chmod 600 "$db_backup"
    echo "Saved database backup: $db_backup"
  else
    echo "ERROR: Database backup failed. Update stopped so the DB is not risked." >&2
    rm -f "$db_backup"
    exit 1
  fi
}

echo "Creating file backup: $file_backup"
tar --exclude='.git' -czf "$file_backup" -C "$APP_DIR" .
chmod 600 "$file_backup"

if [ -f includes/config.php ]; then
  cp includes/config.php "$config_backup"
  chmod 600 "$config_backup"
  echo "Saved config backup: $config_backup"
else
  echo "No includes/config.php found yet. This is normal before first install."
fi

backup_database

# Support both git deployments and ZIP/manual deployments.
if [ ! -d .git ]; then
  echo "No .git directory found. Using fresh clone sync mode."
  command -v git >/dev/null || { echo "ERROR: git is required." >&2; exit 1; }
  command -v rsync >/dev/null || { echo "ERROR: rsync is required. Install with: apt install rsync -y" >&2; exit 1; }
  tmpdir="$(mktemp -d)"
  cleanup_files+=("$tmpdir")
  if [ -n "$BRANCH" ]; then
    git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$tmpdir/repo"
  else
    git clone --depth 1 "$REPO_URL" "$tmpdir/repo"
  fi
  rsync -a --delete \
    --exclude '.git' \
    --exclude 'includes/config.php' \
    --exclude 'install.php.disabled-*' \
    "$tmpdir/repo/" "$APP_DIR/"
else
  if [ -z "$BRANCH" ]; then
    BRANCH="$(git rev-parse --abbrev-ref HEAD)"
  fi

  if git ls-files --error-unmatch install.php >/dev/null 2>&1 && [ ! -f install.php ]; then
    echo "Restoring tracked install.php before update; it will be locked after update."
    git checkout -- install.php
  fi

  if [ "$ALLOW_DIRTY" != "1" ]; then
    if ! git diff --quiet || ! git diff --cached --quiet; then
      echo "ERROR: Local tracked changes found. Commit/stash them first, or run with ALLOW_DIRTY=1 to overwrite tracked changes." >&2
      echo "Config and database have already been backed up and will not be modified." >&2
      git status --short
      exit 1
    fi
  else
    echo "ALLOW_DIRTY=1 enabled: tracked local changes may be overwritten. Config and database will still be preserved."
  fi

  echo "Fetching latest from GitHub..."
  git fetch "$REMOTE" "$BRANCH"

  current="$(git rev-parse HEAD)"
  latest="$(git rev-parse "$REMOTE/$BRANCH")"

  if [ "$current" = "$latest" ]; then
    echo "Already up to date: $current"
  else
    echo "Updating $current -> $latest"
    if [ "$ALLOW_DIRTY" = "1" ]; then
      git reset --hard "$REMOTE/$BRANCH"
    else
      git pull --ff-only "$REMOTE" "$BRANCH"
    fi
  fi
fi

# Restore installer-generated config after any sync/reset.
if [ -f "$config_backup" ]; then
  mkdir -p includes
  cp "$config_backup" includes/config.php
  echo "Restored includes/config.php"
fi

# Never auto-run schema.sql here. The live database is preserved.
# Future DB migrations should be explicit, reviewed, and backed up first.

# Permission hardening.
chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 750 {} \;
find "$APP_DIR" -type f -exec chmod 640 {} \;
chmod 750 "$APP_DIR"
chmod 750 "$APP_DIR/update.sh" 2>/dev/null || true

# Keep installer present for Git updates, but unreadable on live installs.
# To run installer again: chmod 640 install.php
if [ "$LOCK_INSTALLER" = "1" ] && [ -f install.php ] && [ -f includes/config.php ]; then
  chmod 000 install.php
  echo "Locked install.php with chmod 000."
fi

# Quick PHP syntax check for top-level PHP and includes/api files.
echo "Running PHP syntax checks..."
find "$APP_DIR" -maxdepth 2 -type f -name '*.php' -print0 | while IFS= read -r -d '' file; do
  if [ "$(basename "$file")" = "install.php" ] && [ ! -r "$file" ]; then
    continue
  fi
  php -l "$file" >/dev/null
done

if [ "$RUN_SERVICE_RELOAD" = "1" ]; then
  systemctl restart "$PHP_FPM_SERVICE" 2>/dev/null || systemctl restart php*-fpm 2>/dev/null || true
  systemctl reload nginx 2>/dev/null || true
fi

echo "Update complete."
echo "File backup: $file_backup"
[ -f "$config_backup" ] && echo "Config backup: $config_backup"
[ -f "$db_backup" ] && echo "Database backup: $db_backup"
