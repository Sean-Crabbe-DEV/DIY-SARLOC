<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/format.php';
require_once __DIR__ . '/includes/os_grid.php';
$user = require_login();

if (is_admin($user)) {
    $teamCount = (int)db()->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    $linkCount = (int)db()->query('SELECT COUNT(*) FROM sarloc_links')->fetchColumn();
    $reportCount = (int)db()->query('SELECT COUNT(*) FROM location_reports')->fetchColumn();
    $latestLinks = db()->query('
        SELECT l.*, t.name AS team_name, u.name AS creator_name,
               (SELECT COUNT(*) FROM location_reports r WHERE r.link_id = l.id) AS report_count,
               (SELECT r.created_at FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_report_time,
               (SELECT r.latitude FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_latitude,
               (SELECT r.longitude FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_longitude,
               (SELECT r.accuracy FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_accuracy
        FROM sarloc_links l
        JOIN teams t ON t.id = l.team_id
        LEFT JOIN users u ON u.id = l.created_by
        ORDER BY l.created_at DESC
        LIMIT 10
    ')->fetchAll();
} else {
    $stmt = db()->prepare('SELECT COUNT(DISTINCT t.id) FROM teams t JOIN team_user tu ON tu.team_id=t.id WHERE tu.user_id=?');
    $stmt->execute([(int)$user['id']]);
    $teamCount = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM sarloc_links l JOIN team_user tu ON tu.team_id=l.team_id WHERE tu.user_id=?');
    $stmt->execute([(int)$user['id']]);
    $linkCount = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM location_reports r JOIN sarloc_links l ON l.id=r.link_id JOIN team_user tu ON tu.team_id=l.team_id WHERE tu.user_id=?');
    $stmt->execute([(int)$user['id']]);
    $reportCount = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('
        SELECT l.*, t.name AS team_name, u.name AS creator_name,
               (SELECT COUNT(*) FROM location_reports r WHERE r.link_id = l.id) AS report_count,
               (SELECT r.created_at FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_report_time,
               (SELECT r.latitude FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_latitude,
               (SELECT r.longitude FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_longitude,
               (SELECT r.accuracy FROM location_reports r WHERE r.link_id = l.id ORDER BY r.created_at DESC LIMIT 1) AS latest_accuracy
        FROM sarloc_links l
        JOIN teams t ON t.id = l.team_id
        LEFT JOIN users u ON u.id = l.created_by
        JOIN team_user tu ON tu.team_id = l.team_id
        WHERE tu.user_id = ?
        ORDER BY l.created_at DESC
        LIMIT 10
    ');
    $stmt->execute([(int)$user['id']]);
    $latestLinks = $stmt->fetchAll();
}

page_header('Dashboard');
?>
<h1>Dashboard</h1>
<div class="grid">
    <div class="card"><div class="muted">Teams</div><div class="stat"><?= $teamCount ?></div></div>
    <div class="card"><div class="muted">SARLOC links</div><div class="stat"><?= $linkCount ?></div></div>
    <div class="card"><div class="muted">Location reports</div><div class="stat"><?= $reportCount ?></div></div>
</div>
<div class="card">
    <div class="actions" style="justify-content:space-between">
        <div>
            <h2>Latest links</h2>
            <p class="muted">Newest SARLOC links you are allowed to see.</p>
        </div>
        <a class="button" href="links.php">Generate / view links</a>
    </div>
    <?php if (!$latestLinks): ?>
        <p>No links available.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Created</th><th>Team</th><th>Title</th><th>Subject</th><th>Status</th><th>Reports</th><th>Latest position</th><th>Created by</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($latestLinks as $link): ?>
                <?php
                $expired = $link['expires_at'] && strtotime($link['expires_at']) < time();
                $active = (int)$link['active'] === 1 && !$expired;
                $grid = null;
                if ($link['latest_latitude'] !== null && $link['latest_longitude'] !== null) {
                    $grid = os_grid_ref((float)$link['latest_latitude'], (float)$link['latest_longitude'], 10);
                }
                ?>
                <tr>
                    <td><?= e(uk_datetime($link['created_at'])) ?></td>
                    <td><?= e($link['team_name']) ?></td>
                    <td><?= e($link['title']) ?></td>
                    <td><?= e($link['subject_name']) ?></td>
                    <td><span class="pill <?= $active ? 'ok' : 'danger' ?>"><?= $active ? 'Active' : 'Inactive/expired' ?></span></td>
                    <td><?= (int)$link['report_count'] ?></td>
                    <td>
                        <?php if ($link['latest_report_time']): ?>
                            <strong><?= e($grid ?: 'Outside OS grid') ?></strong><br>
                            <span class="muted"><?= e(uk_datetime($link['latest_report_time'])) ?><?= $link['latest_accuracy'] !== null ? ' · ±' . e((string)round((float)$link['latest_accuracy'])) . 'm' : '' ?></span>
                        <?php else: ?>
                            <span class="muted">No position yet</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($link['creator_name'] ?? '') ?></td>
                    <td><a class="button small" href="link.php?id=<?= (int)$link['id'] ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
