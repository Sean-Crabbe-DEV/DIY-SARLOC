<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_admin();

if (is_post()) {
    verify_csrf();
    $op = $_POST['op'] ?? '';
    if ($op === 'create_team') {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        if ($name !== '') {
            $stmt = db()->prepare('INSERT INTO teams (name, description) VALUES (?, ?)');
            $stmt->execute([mb_substr($name, 0, 120), $description]);
            audit('team_created', $name);
            flash('Team created.');
        }
        redirect('admin_teams.php');
    }
    if ($op === 'save_members') {
        $teamId = (int)($_POST['team_id'] ?? 0);
        $members = array_map('intval', $_POST['members'] ?? []);
        db()->prepare('DELETE FROM team_user WHERE team_id = ?')->execute([$teamId]);
        $stmt = db()->prepare('INSERT INTO team_user (team_id, user_id) VALUES (?, ?)');
        foreach ($members as $memberId) {
            $stmt->execute([$teamId, $memberId]);
        }
        audit('team_members_updated', 'Team #' . $teamId);
        flash('Team membership updated.');
        redirect('admin_teams.php');
    }
}

$teams = db()->query('SELECT * FROM teams ORDER BY name')->fetchAll();
$users = db()->query('SELECT id, name, email, active FROM users ORDER BY name')->fetchAll();
$membersByTeam = [];
foreach (db()->query('SELECT team_id, user_id FROM team_user')->fetchAll() as $row) {
    $membersByTeam[(int)$row['team_id']][] = (int)$row['user_id'];
}

page_header('Teams');
?>
<h1>Teams</h1>
<div class="grid">
    <div class="card">
        <h2>Create team</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="op" value="create_team">
            <div class="field"><label>Name</label><input name="name" required maxlength="120"></div>
            <div class="field"><label>Description</label><textarea name="description"></textarea></div>
            <button type="submit">Create team</button>
        </form>
    </div>
    <div class="card">
        <h2>Why teams matter</h2>
        <p>Every SARLOC link belongs to a team. Any user in that team can see the generated link and the received location reports.</p>
    </div>
</div>
<?php foreach ($teams as $team): ?>
<div class="card">
    <h2><?= e($team['name']) ?></h2>
    <p class="muted"><?= e($team['description']) ?></p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="save_members">
        <input type="hidden" name="team_id" value="<?= (int)$team['id'] ?>">
        <label>Team users</label>
        <div class="checkbox-grid">
            <?php foreach ($users as $u): ?>
                <label class="checkbox">
                    <input type="checkbox" name="members[]" value="<?= (int)$u['id'] ?>" <?= in_array((int)$u['id'], $membersByTeam[(int)$team['id']] ?? [], true) ? 'checked' : '' ?>>
                    <span><?= e($u['name']) ?> <span class="muted">(<?= e($u['email']) ?>)</span></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p><button type="submit">Save members</button></p>
    </form>
</div>
<?php endforeach; ?>
<?php page_footer(); ?>
