<?php
require_once __DIR__ . '/includes/layout.php';

if (file_exists(__DIR__ . '/install.php') && !file_exists(__DIR__ . '/includes/config.php')) {
    redirect('install.php');
}

$error = null;
if (is_post()) {
    verify_csrf();
    if (login($_POST['email'] ?? '', $_POST['password'] ?? '')) {
        redirect('dashboard.php');
    }
    $error = 'Invalid email or password.';
}

page_header('Login');
?>
<div class="card" style="max-width:520px;margin:40px auto;">
    <h1>Login</h1>
    <p class="muted">Location viewing and link generation are protected.</p>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="field">
            <label>Email</label>
            <input type="email" name="email" autocomplete="username" required>
        </div>
        <div class="field">
            <label>Password</label>
            <input type="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit">Login</button>
    </form>
</div>
<?php page_footer(); ?>
