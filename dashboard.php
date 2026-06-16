<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/os_grid.php';
$user = require_login();

if (is_admin($user)) {
    $teamCount = (int)db()->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    $linkCount = (int)db()->query('SELECT COUNT(*) FROM sarloc_links')->fetchColumn();
    $reportCount = (int)db()->query('SELECT COUNT(*) FROM location_reports')->fetchColumn();
    $latest = db()->query('SELECT r.*, l.title, t.name AS team_name FROM location_reports r JOIN sarloc_links l ON l.id = r.link_id JOIN teams t ON t.id = l.team_id ORDER BY r.created_at DESC LIMIT 10')->fetchAll();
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

    $stmt = db()->prepare('SELECT r.*, l.title, t.name AS team_name FROM location_reports r JOIN sarloc_links l ON l.id = r.link_id JOIN teams t ON t.id = l.team_id JOIN team_user tu ON tu.team_id=t.id WHERE tu.user_id=? ORDER BY r.created_at DESC LIMIT 10');
    $stmt->execute([(int)$user['id']]);
    $latest = $stmt->fetchAll();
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
            <h2>Latest locations</h2>
            <p class="muted">Newest reports from links you are allowed to see.</p>
        </div>
        <a class="button" href="links.php">Generate / view links</a>
    </div>
    <?php if (!$latest): ?>
        <p>No locations received yet.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Time</th><th>Team</th><th>Link</th><th>Coordinates</th><th>OS Grid Ref</th><th>Accuracy</th><th>Map</th></tr></thead>
            <tbody>
            <?php foreach ($latest as $row): ?>
                <tr>
                    <td><?= e(format_uk_datetime($row['created_at'])) ?></td>
                    <td><?= e($row['team_name']) ?></td>
                    <td><a href="link.php?id=<?= (int)$row['link_id'] ?>"><?= e($row['title']) ?></a></td>
                    <td><?= e($row['latitude']) ?>, <?= e($row['longitude']) ?></td>
                    <td><?= e(os_grid_ref((float)$row['latitude'], (float)$row['longitude']) ?? 'Outside OS grid') ?></td>
                    <td><?= $row['accuracy'] !== null ? e((string)$row['accuracy']) . ' m' : '' ?></td>
                    <td><a target="_blank" href="https://www.google.com/maps/search/?api=1&query=<?= e($row['latitude']) ?>,<?= e($row['longitude']) ?>">Google Maps</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
