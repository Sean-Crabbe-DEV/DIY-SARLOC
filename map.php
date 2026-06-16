<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_login();
$linkId = (int)($_GET['id'] ?? 0);
if (!$linkId || !can_access_link($linkId, $user)) {
    http_response_code(404);
    exit('Link not found.');
}
$stmt = db()->prepare('SELECT l.*, t.name AS team_name FROM sarloc_links l JOIN teams t ON t.id=l.team_id WHERE l.id=?');
$stmt->execute([$linkId]);
$link = $stmt->fetch();
$stmt = db()->prepare('SELECT * FROM location_reports WHERE link_id = ? ORDER BY created_at ASC');
$stmt->execute([$linkId]);
$reports = $stmt->fetchAll();
page_header('Map');
?>
<div class="card">
    <h1>Map - <?= e($link['title']) ?></h1>
    <p class="muted">Team: <?= e($link['team_name']) ?> · <?= count($reports) ?> report(s)</p>
    <?php if (!$reports): ?>
        <p>No locations received yet.</p>
    <?php else: ?>
        <div id="map" class="map"></div>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <script>
        const reports = <?= json_encode($reports, JSON_THROW_ON_ERROR) ?>;
        const first = reports[reports.length - 1];
        const map = L.map('map').setView([Number(first.latitude), Number(first.longitude)], 15);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        const points = [];
        reports.forEach((r, idx) => {
            const latlng = [Number(r.latitude), Number(r.longitude)];
            points.push(latlng);
            const marker = L.marker(latlng).addTo(map);
            marker.bindPopup(`<strong>${idx + 1}. ${r.created_at}</strong><br>${r.latitude}, ${r.longitude}<br>Accuracy: ${r.accuracy ?? ''}m`);
            if (r.accuracy) {
                L.circle(latlng, {radius: Number(r.accuracy)}).addTo(map);
            }
        });
        if (points.length > 1) {
            L.polyline(points).addTo(map);
        }
        map.fitBounds(points, {padding: [30, 30]});
        </script>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
