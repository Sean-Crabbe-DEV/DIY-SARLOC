<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/os_grid.php';
header('Content-Type: application/json');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}
$token = preg_replace('/[^a-f0-9]/i', '', (string)($data['token'] ?? ''));
if (strlen($token) !== 64) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid token']);
    exit;
}
$lat = filter_var($data['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$lng = filter_var($data['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid coordinates']);
    exit;
}
$stmt = db()->prepare('SELECT id, active, expires_at FROM sarloc_links WHERE public_token = ? LIMIT 1');
$stmt->execute([$token]);
$link = $stmt->fetch();
if (!$link || (int)$link['active'] !== 1 || ($link['expires_at'] && strtotime($link['expires_at']) < time())) {
    http_response_code(403);
    echo json_encode(['error' => 'Link inactive or expired']);
    exit;
}
$accuracy = isset($data['accuracy']) ? filter_var($data['accuracy'], FILTER_VALIDATE_FLOAT) : null;
$altitude = isset($data['altitude']) ? filter_var($data['altitude'], FILTER_VALIDATE_FLOAT) : null;
$speed = isset($data['speed']) ? filter_var($data['speed'], FILTER_VALIDATE_FLOAT) : null;
$heading = isset($data['heading']) ? filter_var($data['heading'], FILTER_VALIDATE_FLOAT) : null;
$notes = mb_substr(trim((string)($data['notes'] ?? '')), 0, 255);
$userAgent = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$gridRef = os_grid_ref((float)$lat, (float)$lng, 10);
$stmt = db()->prepare('INSERT INTO location_reports (link_id, latitude, longitude, accuracy, altitude, speed, heading, notes, user_agent, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([(int)$link['id'], $lat, $lng, $accuracy ?: null, $altitude ?: null, $speed ?: null, $heading ?: null, $notes, $userAgent, client_ip()]);
$reportId = (int)db()->lastInsertId();
audit('location_received', 'Link #' . (int)$link['id'] . ' report #' . $reportId . ' ' . ($gridRef ?: 'Outside OS grid'), null);
echo json_encode(['ok' => true, 'report_id' => $reportId, 'os_grid_ref' => $gridRef, 'server_time' => date('Y-m-d H:i:s')]);
