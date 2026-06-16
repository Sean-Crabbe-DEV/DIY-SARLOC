<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/os_grid.php';
$user = require_login();
$linkId = (int)($_GET['id'] ?? 0);
if (!$linkId || !can_access_link($linkId, $user)) {
    http_response_code(404);
    exit('Link not found.');
}

if (is_post()) {
    verify_csrf();
    if (isset($_POST['toggle_active'])) {
        $newActive = (int)($_POST['active'] ?? 0);
        $stmt = db()->prepare('UPDATE sarloc_links SET active = ? WHERE id = ?');
        $stmt->execute([$newActive, $linkId]);
        audit($newActive ? 'link_enabled' : 'link_disabled', 'Link #' . $linkId);
        flash($newActive ? 'Link enabled.' : 'Link disabled.');
        redirect('link.php?id=' . $linkId);
    }
    if (isset($_POST['delete_reports'])) {
        $stmt = db()->prepare('DELETE FROM location_reports WHERE link_id = ?');
        $stmt->execute([$linkId]);
        audit('link_reports_deleted', 'Link #' . $linkId);
        flash('Reports deleted for this link.');
        redirect('link.php?id=' . $linkId);
    }
}

$stmt = db()->prepare('SELECT l.*, t.name AS team_name, u.name AS creator_name FROM sarloc_links l JOIN teams t ON t.id=l.team_id LEFT JOIN users u ON u.id=l.created_by WHERE l.id=?');
$stmt->execute([$linkId]);
$link = $stmt->fetch();

$stmt = db()->prepare('SELECT * FROM location_reports WHERE link_id = ? ORDER BY created_at DESC');
$stmt->execute([$linkId]);
$reports = $stmt->fetchAll();
$publicUrl = base_url('locate.php?t=' . $link['public_token']);
$expired = $link['expires_at'] && strtotime($link['expires_at']) < time();
$active = (int)$link['active'] === 1 && !$expired;

page_header('Link details');
?>
<div class="card">
    <div class="actions" style="justify-content:space-between">
        <div>
            <h1><?= e($link['title']) ?></h1>
            <p class="muted">Team: <?= e($link['team_name']) ?><?= $link['subject_name'] ? ' · Subject: ' . e($link['subject_name']) : '' ?></p>
        </div>
        <span class="pill <?= $active ? 'ok' : 'danger' ?>"><?= $active ? 'Active' : 'Inactive/expired' ?></span>
    </div>
    <h3>Public locate link</h3>
    <div class="copy-row">
        <input id="publicLink" value="<?= e($publicUrl) ?>" readonly>
        <button class="secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('publicLink').value)">Copy</button>
    </div>
    <p class="muted">Anyone with this link can submit their browser location. Only logged-in users in <?= e($link['team_name']) ?> can view the received location.</p>
    <div class="actions">
        <a class="button" href="map.php?id=<?= (int)$link['id'] ?>">View map</a>
        <form method="post" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="active" value="<?= (int)!((int)$link['active']) ?>">
            <button class="secondary" name="toggle_active" value="1" type="submit"><?= (int)$link['active'] ? 'Disable link' : 'Enable link' ?></button>
        </form>
        <form method="post" style="display:inline" onsubmit="return confirm('Delete all location reports for this link?')">
            <?= csrf_field() ?>
            <button class="danger" name="delete_reports" value="1" type="submit">Delete reports</button>
        </form>
    </div>
</div>
<div class="card">
    <h2>Location reports</h2>
    <?php if (!$reports): ?>
        <p>No locations received yet.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Time</th><th>Latitude</th><th>Longitude</th><th>OS Grid Ref</th><th>Accuracy</th><th>Details</th><th>Map</th></tr></thead>
            <tbody>
            <?php foreach ($reports as $r): ?>
                <tr>
                    <td><?= e(format_uk_datetime($r['created_at'])) ?></td>
                    <td><?= e($r['latitude']) ?></td>
                    <td><?= e($r['longitude']) ?></td>
                    <td><?= e(os_grid_ref((float)$r['latitude'], (float)$r['longitude']) ?? 'Outside OS grid') ?></td>
                    <td><?= $r['accuracy'] !== null ? e((string)$r['accuracy']) . ' m' : '' ?></td>
                    <td><?= e($r['notes']) ?><br><span class="muted"><?= e($r['ip_address']) ?></span></td>
                    <td><a target="_blank" href="https://www.google.com/maps/search/?api=1&query=<?= e($r['latitude']) ?>,<?= e($r['longitude']) ?>">Google Maps</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
