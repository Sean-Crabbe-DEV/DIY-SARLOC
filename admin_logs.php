<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/format.php';
$user = require_admin();

$action = trim((string)($_GET['action'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($action !== '') {
    $where[] = 'a.action = ?';
    $params[] = $action;
}

if ($search !== '') {
    $where[] = '(a.details LIKE ? OR a.ip_address LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = db()->prepare("SELECT COUNT(*) FROM audit_log a LEFT JOIN users u ON u.id = a.user_id $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$sql = "
    SELECT a.*, u.name AS user_name, u.email AS user_email
    FROM audit_log a
    LEFT JOIN users u ON u.id = a.user_id
    $whereSql
    ORDER BY a.created_at DESC, a.id DESC
    LIMIT $perPage OFFSET $offset
";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = db()->query('SELECT DISTINCT action FROM audit_log ORDER BY action')->fetchAll();


$pageCount = max(1, (int)ceil($total / $perPage));

page_header('Audit logs');
?>
<h1>Audit logs</h1>
<div class="card">
    <h2>Search logs</h2>
    <form method="get" class="grid">
        <div class="field">
            <label>Action</label>
            <select name="action">
                <option value="">All actions</option>
                <?php foreach ($actions as $a): ?>
                    <option value="<?= e($a['action']) ?>" <?= $action === $a['action'] ? 'selected' : '' ?>><?= e($a['action']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label>Search</label>
            <input name="q" value="<?= e($search) ?>" placeholder="User, email, IP, details">
        </div>
        <div class="field">
            <button type="submit">Filter logs</button>
            <a class="button secondary" href="admin_logs.php">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="actions" style="justify-content:space-between">
        <div>
            <h2>System activity</h2>
            <p class="muted"><?= $total ?> log entr<?= $total === 1 ? 'y' : 'ies' ?> found. Newest first.</p>
        </div>
    </div>
    <?php if (!$logs): ?>
        <p>No audit logs found.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP address</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td><?= e(uk_datetime($log['created_at'])) ?></td>
                    <td>
                        <?php if ($log['user_name']): ?>
                            <?= e($log['user_name']) ?><br><span class="muted"><?= e($log['user_email']) ?></span>
                        <?php else: ?>
                            <span class="muted">Public/system</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="pill"><?= e($log['action']) ?></span></td>
                    <td><?= e($log['details'] ?? '') ?></td>
                    <td><?= e($log['ip_address'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="actions" style="margin-top:16px">
            <?php if ($page > 1): ?>
                <a class="button secondary" href="admin_logs.php?<?= http_build_query(['action' => $action, 'q' => $search, 'page' => $page - 1]) ?>">Previous</a>
            <?php endif; ?>
            <span class="muted">Page <?= $page ?> of <?= $pageCount ?></span>
            <?php if ($page < $pageCount): ?>
                <a class="button secondary" href="admin_logs.php?<?= http_build_query(['action' => $action, 'q' => $search, 'page' => $page + 1]) ?>">Next</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
