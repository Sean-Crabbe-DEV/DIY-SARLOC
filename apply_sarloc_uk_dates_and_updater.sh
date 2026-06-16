#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${1:-/var/www/sarloc}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
REPO_URL="${REPO_URL:-https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git}"

if [ ! -d "$APP_DIR" ]; then
  echo "ERROR: App directory not found: $APP_DIR" >&2
  exit 1
fi

cd "$APP_DIR"

backup_dir="/root/sarloc-patch-backups"
mkdir -p "$backup_dir"
stamp="$(date +%Y%m%d-%H%M%S)"
backup_file="$backup_dir/sarloc-before-uk-dates-updater-$stamp.tar.gz"

echo "Creating backup: $backup_file"
tar --exclude='.git' -czf "$backup_file" -C "$APP_DIR" .

mkdir -p includes

cat > includes/format.php <<'PHP'
<?php
declare(strict_types=1);

/**
 * Format a database datetime/timestamp for UK display.
 * Output example: 16/06/2026 19:30:05
 */
function format_uk_datetime(null|string $value): string
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00 00:00:00') {
        return '';
    }

    try {
        // Database timestamps are stored as MySQL DATETIME/TIMESTAMP strings.
        $dt = new DateTime($value);
        return $dt->format('d/m/Y H:i:s');
    } catch (Throwable $e) {
        return $value;
    }
}

/**
 * Format a date-only value for UK display.
 * Output example: 16/06/2026
 */
function format_uk_date(null|string $value): string
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') {
        return '';
    }

    try {
        $dt = new DateTime($value);
        return $dt->format('d/m/Y');
    } catch (Throwable $e) {
        return $value;
    }
}
PHP

# Load the date helper globally on all logged-in pages.
if [ -f includes/layout.php ] && ! grep -q "includes/format.php\|/format.php" includes/layout.php; then
  python3 - <<'PY'
from pathlib import Path
p = Path('includes/layout.php')
s = p.read_text()
needle = "require_once __DIR__ . '/csrf.php';\n"
replacement = needle + "require_once __DIR__ . '/format.php';\n"
if needle in s:
    s = s.replace(needle, replacement, 1)
else:
    s = s.replace("declare(strict_types=1);\n", "declare(strict_types=1);\nrequire_once __DIR__ . '/format.php';\n", 1)
p.write_text(s)
PY
fi

# Use UK date/time format on visible table timestamps.
python3 - <<'PY'
from pathlib import Path
replacements = {
    'dashboard.php': {
        "<?= e($row['created_at']) ?>": "<?= e(format_uk_datetime($row['created_at'])) ?>",
    },
    'link.php': {
        "<?= e($r['created_at']) ?>": "<?= e(format_uk_datetime($r['created_at'])) ?>",
    },
    'links.php': {
        "'SARLOC ' . date('Y-m-d H:i')": "'SARLOC ' . date('d/m/Y H:i')",
        "<?= e($link['created_at']) ?>": "<?= e(format_uk_datetime($link['created_at'])) ?>",
    },
    'admin_users.php': {
        "<?= e($u['created_at']) ?>": "<?= e(format_uk_datetime($u['created_at'])) ?>",
    },
}
for filename, reps in replacements.items():
    p = Path(filename)
    if not p.exists():
        continue
    s = p.read_text()
    for old, new in reps.items():
        s = s.replace(old, new)
    p.write_text(s)
PY

# If the OS grid helper patch has already been applied, ensure map popup also uses UK dates in JavaScript.
if [ -f map.php ]; then
  python3 - <<'PY'
from pathlib import Path
p = Path('map.php')
s = p.read_text()
insert = """
        function formatUkDateTime(value) {
            if (!value) return '';
            const parts = String(value).replace('T', ' ').split(/[ :-]/).map(Number);
            if (parts.length < 6 || parts.some(Number.isNaN)) return value;
            const [year, month, day, hour, minute, second] = parts;
            return String(day).padStart(2, '0') + '/' + String(month).padStart(2, '0') + '/' + year + ' ' + String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0') + ':' + String(second).padStart(2, '0');
        }
"""
if "function formatUkDateTime" not in s and "const reports =" in s:
    s = s.replace("        const reports =", insert + "        const reports =", 1)
s = s.replace("${idx + 1}. ${r.created_at}", "${idx + 1}. ${formatUkDateTime(r.created_at)}")
p.write_text(s)
PY
fi

cat > update.sh <<'SH'
#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
REMOTE="${REMOTE:-origin}"
BRANCH="${BRANCH:-}"
BACKUP_ROOT="${BACKUP_ROOT:-/root/sarloc-update-backups}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.1-fpm}"
RUN_SERVICE_RELOAD="${RUN_SERVICE_RELOAD:-1}"
ALLOW_DIRTY="${ALLOW_DIRTY:-0}"

cd "$APP_DIR"

echo "SARLOC updater"
echo "App directory: $APP_DIR"

if [ ! -d .git ]; then
  echo "ERROR: $APP_DIR is not a git checkout." >&2
  echo "Deploy with: git clone https://github.com/Sean-Crabbe-DEV/DIY-SARLOC.git $APP_DIR" >&2
  exit 1
fi

if [ -z "$BRANCH" ]; then
  BRANCH="$(git rev-parse --abbrev-ref HEAD)"
fi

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

if [ "$ALLOW_DIRTY" != "1" ] && ! git diff --quiet; then
  echo "ERROR: Local tracked changes found. Commit/stash them first, or run with ALLOW_DIRTY=1 to overwrite tracked changes." >&2
  git status --short
  exit 1
fi

if [ "$ALLOW_DIRTY" != "1" ] && [ -n "$(git ls-files --others --exclude-standard)" ]; then
  echo "Note: Untracked files exist. They will not normally block git pull, but they are included in the backup."
  git ls-files --others --exclude-standard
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

# Restore local installer-generated config if GitHub update changed or removed it.
if [ -f "$config_backup" ]; then
  mkdir -p includes
  cp "$config_backup" includes/config.php
fi

# Keep the installer disabled on live deployments.
if [ -f install.php ]; then
  mv install.php "install.php.disabled-$stamp"
  echo "Disabled install.php -> install.php.disabled-$stamp"
fi

# Permission hardening.
chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 750 {} \;
find "$APP_DIR" -type f -exec chmod 640 {} \;
chmod 750 "$APP_DIR"
chmod 750 "$APP_DIR/update.sh" 2>/dev/null || true

# Quick PHP syntax check for top-level PHP and includes/api files.
echo "Running PHP syntax checks..."
find "$APP_DIR" -maxdepth 2 -type f -name '*.php' ! -name 'install.php.disabled-*' -print0 | while IFS= read -r -d '' file; do
  php -l "$file" >/dev/null
done

if [ "$RUN_SERVICE_RELOAD" = "1" ]; then
  systemctl restart "$PHP_FPM_SERVICE" || true
  systemctl reload nginx || true
fi

echo "Update complete. Backup saved at: $backup"
SH
chmod 750 update.sh

# Syntax checks for changed PHP files.
for f in includes/format.php includes/layout.php dashboard.php link.php links.php admin_users.php map.php; do
  if [ -f "$f" ]; then
    php -l "$f" >/dev/null
  fi
done

chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 750 {} \;
find "$APP_DIR" -type f -exec chmod 640 {} \;
chmod 750 "$APP_DIR/update.sh" 2>/dev/null || true

echo "Done. UK date formatting helper added and update.sh created."
echo "Backup saved at: $backup_file"
echo "Run future updates with: cd $APP_DIR && sudo ./update.sh"
