<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function current_user(): ?array
{
    static $user = null;
    if ($user !== null) {
        return $user ?: null;
    }
    if (empty($_SESSION['user_id'])) {
        $user = false;
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role, active FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || (int)$row['active'] !== 1) {
        logout(false);
        $user = false;
        return null;
    }
    $user = $row;
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function is_admin(?array $user = null): bool
{
    $u = $user ?? current_user();
    return $u && ($u['role'] ?? '') === 'admin';
}

function require_admin(): array
{
    $user = require_login();
    if (!is_admin($user)) {
        http_response_code(403);
        exit('Admin access required.');
    }
    return $user;
}

function login(string $email, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND active = 1 LIMIT 1');
    $stmt->execute([mb_strtolower(trim($email))]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        audit('login_failed', $email, null);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    audit('login_success', $email, (int)$user['id']);
    return true;
}

function logout(bool $audit = true): void
{
    if ($audit && !empty($_SESSION['user_id'])) {
        audit('logout', null, (int)$_SESSION['user_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function user_team_ids(int $userId): array
{
    if (is_admin()) {
        $rows = db()->query('SELECT id FROM teams ORDER BY name')->fetchAll();
        return array_map(static fn($r) => (int)$r['id'], $rows);
    }
    $stmt = db()->prepare('SELECT team_id FROM team_user WHERE user_id = ?');
    $stmt->execute([$userId]);
    return array_map(static fn($r) => (int)$r['team_id'], $stmt->fetchAll());
}

function can_access_team(int $teamId, ?array $user = null): bool
{
    $u = $user ?? require_login();
    if (is_admin($u)) {
        return true;
    }
    $stmt = db()->prepare('SELECT 1 FROM team_user WHERE team_id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$teamId, (int)$u['id']]);
    return (bool)$stmt->fetchColumn();
}

function can_access_link(int $linkId, ?array $user = null): bool
{
    $u = $user ?? require_login();
    if (is_admin($u)) {
        return true;
    }
    $stmt = db()->prepare('SELECT 1 FROM sarloc_links l INNER JOIN team_user tu ON tu.team_id = l.team_id WHERE l.id = ? AND tu.user_id = ? LIMIT 1');
    $stmt->execute([$linkId, (int)$u['id']]);
    return (bool)$stmt->fetchColumn();
}
