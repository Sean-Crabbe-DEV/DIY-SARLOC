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

cd "$APP_DIR"

echo "SARLOC updater"
echo "App directory: $APP_DIR"
echo "Repository: $REPO_URL"

mkdir -p "$BACKUP_ROOT"
stamp="$(date +%Y%m%d-%H%M%S)"
backup="$BACKUP_ROOT/sarloc-$stamp.tar.gz"
config_backup="$BACKUP_ROOT/config-$stamp.php"

echo "Creating file backup: $backup"
tar --exclude='.git' -czf "$backup" -C "$APP_DIR" .

if [ -f includes/config.php ]; then
  cp includes/config.php "$config_backup"
  echo "Saved config backup: $config_backup"
fi

# Support both git deployments and ZIP/manual deployments.
if [ ! -d .git ]; then
  echo "No .git directory found. Using fresh clone sync mode."
  command -v git >/dev/null || { echo "ERROR: git is required." >&2; exit 1; }
  command -v rsync >/dev/null || { echo "ERROR: rsync is required. Install with: apt install rsync -y" >&2; exit 1; }
  tmpdir="$(mktemp -d)"
  trap 'rm -rf "$tmpdir"' EXIT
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

  # If install.php was manually deleted after install, restore it so the repo remains pullable.
  # The script locks it down again after updating.
  if git ls-files --error-unmatch install.php >/dev/null 2>&1 && [ ! -f install.php ]; then
    echo "Restoring tracked install.php before update; it will be locked after update."
    git checkout -- install.php
  fi

  if [ "$ALLOW_DIRTY" != "1" ] && ! git diff --quiet; then
    echo "ERROR: Local tracked changes found. Commit/stash them first, or run with ALLOW_DIRTY=1 to overwrite tracked changes." >&2
    git status --short
    exit 1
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

# Restore installer-generated config.
if [ -f "$config_backup" ]; then
  mkdir -p includes
  cp "$config_backup" includes/config.php
fi

# Permission hardening.
chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 750 {} \;
find "$APP_DIR" -type f -exec chmod 640 {} \;
chmod 750 "$APP_DIR"
chmod 750 "$APP_DIR/update.sh" 2>/dev/null || true

# Keep installer present for Git updates, but unreadable on live installs.
# To run installer again: chmod 640 install.php
if [ -f install.php ] && [ -f includes/config.php ]; then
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
  systemctl restart "$PHP_FPM_SERVICE" || true
  systemctl reload nginx || true
fi

echo "Update complete. Backup saved at: $backup"
