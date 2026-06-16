<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/format.php';
require_once __DIR__ . '/os_grid.php';

function page_header(string $title): void
{
    $user = current_user();
    $app = app_config('app_name', 'SARLOC');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e($app) . '</title>';
    echo '<link rel="stylesheet" href="assets/app.css">';
    echo '</head><body>';
    echo '<header class="topbar"><a class="brand" href="index.php">' . e($app) . '</a>';
    if ($user) {
        echo '<nav><a href="dashboard.php">Dashboard</a><a href="links.php">Links</a>';
        if (is_admin($user)) {
            echo '<a href="admin_teams.php">Teams</a><a href="admin_users.php">Users</a><a href="admin_logs.php">Logs</a>';
        }
        echo '<a href="logout.php">Logout</a></nav>';
    }
    echo '</header><main class="container">';
    if (!empty($_SESSION['flash'])) {
        echo '<div class="flash">' . e($_SESSION['flash']) . '</div>';
        unset($_SESSION['flash']);
    }
}

function page_footer(): void
{
    echo '</main><footer class="footer">SARLOC stores sensitive live-location data. Keep access limited, use HTTPS, and delete old incident data when no longer needed.</footer></body></html>';
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}
