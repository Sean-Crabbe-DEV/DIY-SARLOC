<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_login();

$allowedTeamIds = user_team_ids((int)$user['id']);
$teams = [];
if ($allowedTeamIds) {
    $placeholders = implode(',', array_fill(0, count($allowedTeamIds), '?'));
    $stmt = db()->prepare("SELECT id, name FROM teams WHERE id IN ($placeholders) ORDER BY name");
    $stmt->execute($allowedTeamIds);
    $teams = $stmt->fetchAll();
}

if (is_post()) {
    verify_csrf();
    $teamId = (int)($_POST['team_id'] ?? 0);
    if (!can_access_team($teamId, $user)) {
        http_response_code(403);
        exit('You cannot create links for this team.');
    }
    $title = trim((string)($_POST['title'] ?? ''));
    $subject = trim((string)($_POST['subject_name'] ?? ''));
    $expiresRaw = trim((string)($_POST['expires_at'] ?? ''));
    if ($title === '') {
        $title = 'SARLOC ' . date('d/m/Y H:i');
    }
    $expiresAt = null;
    if ($expiresRaw !== '') {
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $expiresRaw);
        if ($dt) {
            $expiresAt = $dt->format('Y-m-d H:i:s');
        }
    }
    $token = bin2hex(random_bytes(32));
    $stmt = db()->prepare('INSERT INTO sarloc_links (team_id, title, subject_name, public_token, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$teamId, mb_substr($title, 0, 160), mb_substr($subject, 0, 160), $token, $expiresAt, (int)$user['id']]);
    $linkId = (int)db()->lastInsertId();
    audit('link_created', 'Link #' . $linkId . ' for team #' . $teamId);
    flash('Unique SARLOC link generated. It is now visible to everyone in that team.');
    redirect('link.php?id=' . $linkId);
}

if (is_admin($user)) {
    $links = db()->query('SELECT l.*, t.name AS team_name, u.name AS creator_name, (SELECT COUNT(*) FROM location_reports r WHERE r.link_id=l.id) AS report_count FROM sarloc_links l JOIN teams t ON t.id=l.team_id LEFT JOIN users u ON u.id=l.created_by ORDER BY l.created_at DESC')->fetchAll();
} elseif ($allowedTeamIds) {
    $placeholders = implode(',', array_fill(0, count($allowedTeamIds), '?'));
    $stmt = db()->prepare("SELECT l.*, t.name AS team_name, u.name AS creator_name, (SELECT COUNT(*) FROM location_reports r WHERE r.link_id=l.id) AS report_count FROM sarloc_links l JOIN teams t ON t.id=l.team_id LEFT JOIN users u ON u.id=l.created_by WHERE l.team_id IN ($placeholders) ORDER BY l.created_at DESC");
    $stmt->execute($allowedTeamIds);
    $links = $stmt->fetchAll();
} else {
    $links = [];
}

page_header('Links');
?>
<h1>SARLOC links</h1>
<div class="grid">
    <div class="card">
        <h2>Generate unique link</h2>
        <?php if (!$teams): ?>
            <p>You are not currently assigned to a team, so you cannot generate links yet.</p>
        <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="field">
                    <label>Team</label>
                    <select name="team_id" required>
                        <?php foreach ($teams as $team): ?>
                            <option value="<?= (int)$team['id'] ?>"><?= e($team['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Incident / link title</label>
                    <input name="title" placeholder="Missing walker - Wye Valley" maxlength="160">
                </div>
                <div class="field">
                    <label>Person / device name</label>
                    <input name="subject_name" placeholder="Optional" maxlength="160">
                </div>
                <div class="field">
                    <label>Expires at</label>
                    <input type="datetime-local" name="expires_at">
                    <div class="muted">Optional, but recommended for real incidents.</div>
                </div>
                <button type="submit">Generate link</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>How it works</h2>
        <p>Send the public locate link to the person needing help. When they allow location access, their browser posts coordinates back to this system.</p>
        <p class="muted">The public locate page does not require a login. Viewing the received location and creating links does.</p>
    </div>
</div>
<div class="card">
    <h2>Team-visible links</h2>
    <?php if (!$links): ?>
        <p>No links available.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Created</th><th>Team</th><th>Title</th><th>Subject</th><th>Status</th><th>Reports</th><th>Created by</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($links as $link): ?>
                <?php
                $expired = $link['expires_at'] && strtotime($link['expires_at']) < time();
                $active = (int)$link['active'] === 1 && !$expired;
                ?>
                <tr>
                    <td><?= e(format_uk_datetime($link['created_at'])) ?></td>
                    <td><?= e($link['team_name']) ?></td>
                    <td><?= e($link['title']) ?></td>
                    <td><?= e($link['subject_name']) ?></td>
                    <td><span class="pill <?= $active ? 'ok' : 'danger' ?>"><?= $active ? 'Active' : 'Inactive/expired' ?></span></td>
                    <td><?= (int)$link['report_count'] ?></td>
                    <td><?= e($link['creator_name'] ?? '') ?></td>
                    <td><a class="button small" href="link.php?id=<?= (int)$link['id'] ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
