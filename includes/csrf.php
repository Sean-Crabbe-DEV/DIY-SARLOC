<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $posted = $_POST['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if (!$posted || !$stored || !hash_equals((string)$stored, (string)$posted)) {
        http_response_code(419);
        exit('Invalid CSRF token. Go back and try again.');
    }
}
