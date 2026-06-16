<?php
declare(strict_types=1);

$configPath = __DIR__ . '/includes/config.php';
if (file_exists($configPath)) {
    header('Location: login.php');
    exit;
}

$error = null;
$success = null;
$defaultBase = ((($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');

function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $appName = trim((string)($_POST['app_name'] ?? 'SARLOC')) ?: 'SARLOC';
    $baseUrl = rtrim(trim((string)($_POST['base_url'] ?? '')), '/');
    $timezone = trim((string)($_POST['timezone'] ?? 'Europe/London')) ?: 'Europe/London';
    $dbHost = trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost';
    $dbPort = (int)($_POST['db_port'] ?? 3306) ?: 3306;
    $dbName = trim((string)($_POST['db_name'] ?? 'sarloc')) ?: 'sarloc';
    $dbUser = trim((string)($_POST['db_user'] ?? 'sarloc')) ?: 'sarloc';
    $dbPass = (string)($_POST['db_pass'] ?? '');
    $adminName = trim((string)($_POST['admin_name'] ?? 'Admin')) ?: 'Admin';
    $adminEmail = mb_strtolower(trim((string)($_POST['admin_email'] ?? '')));
    $adminPass = (string)($_POST['admin_password'] ?? '');
    $teamName = trim((string)($_POST['team_name'] ?? 'Default Team')) ?: 'Default Team';

    if (!$baseUrl || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 12) {
        $error = 'Check the base URL, admin email and admin password. The admin password must be at least 12 characters.';
    } else {
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $schema = file_get_contents(__DIR__ . '/sql/schema.sql');
            if ($schema === false) {
                throw new RuntimeException('Could not read schema file.');
            }
            $pdo->exec($schema);

            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $stmt->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);
            $adminId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO teams (name, description) VALUES (?, ?)');
            $stmt->execute([$teamName, 'Created during installation.']);
            $teamId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO team_user (team_id, user_id) VALUES (?, ?)');
            $stmt->execute([$teamId, $adminId]);

            $config = [
                'app_name' => $appName,
                'base_url' => $baseUrl,
                'timezone' => $timezone,
                'db' => [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'database' => $dbName,
                    'username' => $dbUser,
                    'password' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
            ];
            $php = "<?php\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents($configPath, $php) === false) {
                throw new RuntimeException('Install completed, but config.php could not be written. Check includes/ permissions.');
            }
            @chmod($configPath, 0640);
            $success = 'Install complete. You can now log in with the admin account.';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Install SARLOC</title><link rel="stylesheet" href="assets/app.css"></head><body><main class="container">
<div class="card" style="max-width:780px;margin:30px auto;">
<h1>Install SARLOC</h1>
<p class="muted">This creates the database tables, the first admin account, and a default team.</p>
<?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="flash"><?= h($success) ?> <a href="login.php">Go to login</a></div><?php endif; ?>
<?php if (!$success): ?>
<form method="post">
    <h2>App</h2>
    <div class="field"><label>App name</label><input name="app_name" value="SARLOC" required></div>
    <div class="field"><label>Base URL</label><input name="base_url" value="<?= h($defaultBase) ?>" required><div class="muted">Example: https://sarloc.example.org</div></div>
    <div class="field"><label>Timezone</label><input name="timezone" value="Europe/London" required></div>
    <h2>Database</h2>
    <div class="grid">
        <div class="field"><label>Host</label><input name="db_host" value="localhost" required></div>
        <div class="field"><label>Port</label><input name="db_port" value="3306" required></div>
        <div class="field"><label>Database</label><input name="db_name" value="sarloc" required></div>
        <div class="field"><label>Username</label><input name="db_user" value="sarloc" required></div>
        <div class="field"><label>Password</label><input type="password" name="db_pass"></div>
    </div>
    <h2>First admin</h2>
    <div class="grid">
        <div class="field"><label>Name</label><input name="admin_name" value="Admin" required></div>
        <div class="field"><label>Email</label><input type="email" name="admin_email" required></div>
        <div class="field"><label>Password</label><input type="password" name="admin_password" minlength="12" required></div>
    </div>
    <h2>Default team</h2>
    <div class="field"><label>Team name</label><input name="team_name" value="Default Team" required></div>
    <button type="submit">Install SARLOC</button>
</form>
<?php endif; ?>
</div></main></body></html>
