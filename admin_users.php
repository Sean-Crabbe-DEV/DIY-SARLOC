<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_admin();

if (is_post()) {
    verify_csrf();
    $op = $_POST['op'] ?? '';
    if ($op === 'create_user') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($password) >= 10) {
            $stmt = db()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $stmt->execute([mb_substr($name, 0, 120), $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            audit('user_created', $email);
            flash('User created.');
        } else {
            flash('User not created. Check name, email and use a password of at least 10 characters.');
        }
        redirect('admin_users.php');
    }
    if ($op === 'update_user') {
        $id = (int)($_POST['id'] ?? 0);
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $active = isset($_POST['active']) ? 1 : 0;
        if ($id === (int)$user['id'] && $role !== 'admin') {
            flash('You cannot remove admin from your own account.');
            redirect('admin_users.php');
        }
        $stmt = db()->prepare('UPDATE users SET role=?, active=? WHERE id=?');
        $stmt->execute([$role, $active, $id]);
        if (!empty($_POST['password'])) {
            if (strlen((string)$_POST['password']) >= 10) {
                $stmt = db()->prepare('UPDATE users SET password_hash=? WHERE id=?');
                $stmt->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $id]);
            } else {
                flash('Password was not changed because it was under 10 characters.');
            }
        } else {
            flash('User updated.');
        }
        audit('user_updated', 'User #' . $id);
        redirect('admin_users.php');
    }
}

$users = db()->query('SELECT id, name, email, role, active, created_at FROM users ORDER BY name')->fetchAll();
page_header('Users');
?>
<h1>Users</h1>
<div class="card">
    <h2>Create user</h2>
    <form method="post" class="grid">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="create_user">
        <div class="field"><label>Name</label><input name="name" required></div>
        <div class="field"><label>Email</label><input type="email" name="email" required></div>
        <div class="field"><label>Password</label><input type="password" name="password" required minlength="10"></div>
        <div class="field"><label>Role</label><select name="role"><option value="user">User</option><option value="admin">Admin</option></select></div>
        <div class="field"><button type="submit">Create user</button></div>
    </form>
</div>
<div class="card">
    <h2>Existing users</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Email</th><th>Created</th><th>Role / status</th><th>Reset password</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="op" value="update_user">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <td><?= e($u['name']) ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= e(format_uk_datetime($u['created_at'])) ?></td>
                    <td>
                        <select name="role"><option value="user" <?= $u['role']==='user'?'selected':'' ?>>User</option><option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option></select>
                        <label class="checkbox" style="margin-top:8px"><input type="checkbox" name="active" <?= (int)$u['active'] ? 'checked' : '' ?>> Active</label>
                    </td>
                    <td><input type="password" name="password" placeholder="Leave blank" minlength="10"></td>
                    <td><button type="submit">Save</button></td>
                </form>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php page_footer(); ?>
