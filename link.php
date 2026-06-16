<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/format.php';
require_once __DIR__ . '/includes/os_grid.php';
$user = require_login();
$linkId = (int)($_GET['id'] ?? 0);
if (!$linkId || !can_access_link($linkId, $user)) {
    http_response_code(404);
    exit('Link not found.');
}

$incidentTypes = [
    'Situation update',
    'Action taken',
    'Decision',
    'Contact',
    'Resource',
    'Welfare',
    'Note',
];

if (is_post()) {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');

    if ($op === 'toggle_active') {
        $newActive = (int)($_POST['active'] ?? 0);
        $stmt = db()->prepare('UPDATE sarloc_links SET active = ? WHERE id = ?');
        $stmt->execute([$newActive, $linkId]);
        audit($newActive ? 'link_enabled' : 'link_disabled', 'Link #' . $linkId);
        flash($newActive ? 'Link enabled.' : 'Link disabled.');
        redirect('link.php?id=' . $linkId);
    }

    if ($op === 'delete_reports') {
        $stmt = db()->prepare('DELETE FROM location_reports WHERE link_id = ?');
        $stmt->execute([$linkId]);
        audit('link_reports_deleted', 'Link #' . $linkId);
        flash('Reports deleted for this link.');
        redirect('link.php?id=' . $linkId);
    }

    if ($op === 'add_incident_log') {
        $entryType = trim((string)($_POST['entry_type'] ?? 'Situation update'));
        if (!in_array($entryType, $incidentTypes, true)) {
            $entryType = 'Situation update';
        }
        $message = trim((string)($_POST['message'] ?? ''));
        $isImportant = isset($_POST['is_important']) ? 1 : 0;

        if ($message === '') {
            flash('Incident log entry was not added because the message was blank.');
            redirect('link.php?id=' . $linkId);
        }

        $stmt = db()->prepare('INSERT INTO link_incident_logs (link_id, user_id, entry_type, message, is_important, ip_address) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$linkId, (int)$user['id'], $entryType, $message, $isImportant, client_ip()]);
        audit('incident_log_added', 'Link #' . $linkId . ' · ' . $entryType);
        flash('Situation / incident log entry added.');
        redirect('link.php?id=' . $linkId . '#incident-log');
    }
}

$stmt = db()->prepare('SELECT l.*, t.name AS team_name, u.name AS creator_name FROM sarloc_links l JOIN teams t ON t.id=l.team_id LEFT JOIN users u ON u.id=l.created_by WHERE l.id=?');
$stmt->execute([$linkId]);
$link = $stmt->fetch();

$stmt = db()->prepare('SELECT * FROM location_reports WHERE link_id = ? ORDER BY created_at DESC');
$stmt->execute([$linkId]);
$reports = $stmt->fetchAll();
$latest = $reports[0] ?? null;

$incidentStmt = db()->prepare('SELECT il.*, u.name AS user_name, u.email AS user_email FROM link_incident_logs il LEFT JOIN users u ON u.id = il.user_id WHERE il.link_id = ? ORDER BY il.created_at DESC, il.id DESC');
$incidentStmt->execute([$linkId]);
$incidentLogs = $incidentStmt->fetchAll();

$reportMapData = [];
foreach ($reports as $r) {
    $grid = os_grid_ref((float)$r['latitude'], (float)$r['longitude'], 10);
    $reportMapData[] = [
        'id' => (int)$r['id'],
        'latitude' => (float)$r['latitude'],
        'longitude' => (float)$r['longitude'],
        'accuracy' => $r['accuracy'] !== null ? (float)$r['accuracy'] : null,
        'created_at' => uk_datetime($r['created_at']),
        'os_grid_ref' => $grid ?: 'Outside OS grid',
    ];
}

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
    <p class="muted">Anyone with this link can submit their browser location. Only logged-in users in <?= e($link['team_name']) ?> can view the received location and incident log.</p>
    <div class="actions">
        <form method="post" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="op" value="toggle_active">
            <input type="hidden" name="active" value="<?= (int)!((int)$link['active']) ?>">
            <button class="secondary" type="submit"><?= (int)$link['active'] ? 'Disable link' : 'Enable link' ?></button>
        </form>
        <form method="post" style="display:inline" onsubmit="return confirm('Delete all location reports for this link?')">
            <?= csrf_field() ?>
            <input type="hidden" name="op" value="delete_reports">
            <button class="danger" type="submit">Delete reports</button>
        </form>
    </div>
</div>

<div class="card" id="incident-log">
    <h2>Situation / incident log</h2>
    <p class="muted">Use this to record incident notes, decisions, contacts, actions, and situation updates for this SARLOC link.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="add_incident_log">
        <div class="grid">
            <div class="field">
                <label>Entry type</label>
                <select name="entry_type">
                    <?php foreach ($incidentTypes as $type): ?>
                        <option value="<?= e($type) ?>"><?= e($type) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label class="checkbox" style="margin-top:28px"><input type="checkbox" name="is_important" value="1"> Important</label>
            </div>
        </div>
        <div class="field">
            <label>Log entry</label>
            <textarea name="message" rows="3" maxlength="4000" required placeholder="Example: Caller advised to stay in current location. Team dispatched from hut."></textarea>
        </div>
        <button type="submit">Add log entry</button>
    </form>

    <?php if (!$incidentLogs): ?>
        <p>No situation / incident log entries yet.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Time</th><th>Type</th><th>Entry</th><th>Added by</th></tr></thead>
            <tbody>
            <?php foreach ($incidentLogs as $log): ?>
                <tr>
                    <td><?= e(uk_datetime($log['created_at'])) ?></td>
                    <td><span class="pill <?= (int)$log['is_important'] ? 'danger' : '' ?>"><?= e($log['entry_type']) ?><?= (int)$log['is_important'] ? ' · Important' : '' ?></span></td>
                    <td><?= nl2br(e($log['message'])) ?></td>
                    <td><?= $log['user_name'] ? e($log['user_name']) : '<span class="muted">Unknown</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Map</h2>
    <?php if (!$latest): ?>
        <p>No locations received yet.</p>
    <?php else: ?>
        <?php $latestGrid = os_grid_ref((float)$latest['latitude'], (float)$latest['longitude'], 10); ?>
        <p>
            <strong>Latest location:</strong>
            <?= e($latestGrid ?: 'Outside OS grid') ?> ·
            <?= e(uk_datetime($latest['created_at'])) ?><?= $latest['accuracy'] !== null ? ' · ±' . e((string)round((float)$latest['accuracy'])) . 'm' : '' ?>
        </p>
        <div id="linkMap" class="map"></div>
        <?php if (count($reports) > 1): ?>
            <p><button id="togglePastLocations" class="secondary" type="button">Show past locations</button></p>
        <?php endif; ?>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <script>
        const reports = <?= json_encode($reportMapData, JSON_THROW_ON_ERROR) ?>;
        const latest = reports[0];
        const map = L.map('linkMap').setView([latest.latitude, latest.longitude], 15);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        function popupText(r, label) {
            let accuracy = r.accuracy === null ? '' : '<br>Accuracy: ±' + Math.round(r.accuracy) + 'm';
            return '<strong>' + label + '</strong><br>' +
                   r.os_grid_ref + '<br>' +
                   r.latitude + ', ' + r.longitude + '<br>' +
                   r.created_at + accuracy;
        }

        const latestLatLng = [latest.latitude, latest.longitude];
        const latestMarker = L.marker(latestLatLng).addTo(map).bindPopup(popupText(latest, 'Latest location'));
        latestMarker.openPopup();
        if (latest.accuracy) {
            L.circle(latestLatLng, {radius: Number(latest.accuracy)}).addTo(map);
        }

        let pastVisible = false;
        let pastLayers = [];
        const toggleButton = document.getElementById('togglePastLocations');

        function clearPastLocations() {
            pastLayers.forEach(layer => map.removeLayer(layer));
            pastLayers = [];
        }

        function showPastLocations() {
            const points = [latestLatLng];
            reports.slice(1).forEach((r, idx) => {
                const latlng = [r.latitude, r.longitude];
                points.push(latlng);
                const marker = L.marker(latlng).addTo(map).bindPopup(popupText(r, 'Past location ' + (idx + 1)));
                pastLayers.push(marker);
                if (r.accuracy) {
                    pastLayers.push(L.circle(latlng, {radius: Number(r.accuracy)}).addTo(map));
                }
            });
            if (points.length > 1) {
                pastLayers.push(L.polyline(points).addTo(map));
                map.fitBounds(points, {padding: [30, 30]});
            }
        }

        if (toggleButton) {
            toggleButton.addEventListener('click', function () {
                pastVisible = !pastVisible;
                const pastReports = document.getElementById('pastReports');
                if (pastVisible) {
                    showPastLocations();
                    toggleButton.textContent = 'Hide past locations';
                    if (pastReports) { pastReports.style.display = ''; }
                } else {
                    clearPastLocations();
                    toggleButton.textContent = 'Show past locations';
                    if (pastReports) { pastReports.style.display = 'none'; }
                    map.setView(latestLatLng, 15);
                }
            });
        }
        </script>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Location reports</h2>
    <?php if (!$reports): ?>
        <p>No locations received yet.</p>
    <?php else: ?>
        <h3>Latest report</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>Time</th><th>OS Grid Ref</th><th>Latitude</th><th>Longitude</th><th>Accuracy</th><th>Details</th><th>Map</th></tr></thead>
            <tbody>
                <?php $r = $latest; $grid = os_grid_ref((float)$r['latitude'], (float)$r['longitude'], 10); ?>
                <tr>
                    <td><?= e(uk_datetime($r['created_at'])) ?></td>
                    <td><strong><?= e($grid ?: 'Outside OS grid') ?></strong></td>
                    <td><?= e($r['latitude']) ?></td>
                    <td><?= e($r['longitude']) ?></td>
                    <td><?= $r['accuracy'] !== null ? '±' . e((string)round((float)$r['accuracy'])) . ' m' : '' ?></td>
                    <td><?= e($r['notes']) ?><br><span class="muted"><?= e($r['ip_address']) ?></span></td>
                    <td><a target="_blank" href="https://www.google.com/maps/search/?api=1&query=<?= e($r['latitude']) ?>,<?= e($r['longitude']) ?>">Google Maps</a></td>
                </tr>
            </tbody>
        </table></div>

        <?php if (count($reports) > 1): ?>
        <div id="pastReports" style="display:none">
            <h3>Past reports</h3>
            <div class="table-wrap"><table>
                <thead><tr><th>Time</th><th>OS Grid Ref</th><th>Latitude</th><th>Longitude</th><th>Accuracy</th><th>Details</th><th>Map</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($reports, 1) as $r): ?>
                    <?php $grid = os_grid_ref((float)$r['latitude'], (float)$r['longitude'], 10); ?>
                    <tr>
                        <td><?= e(uk_datetime($r['created_at'])) ?></td>
                        <td><strong><?= e($grid ?: 'Outside OS grid') ?></strong></td>
                        <td><?= e($r['latitude']) ?></td>
                        <td><?= e($r['longitude']) ?></td>
                        <td><?= $r['accuracy'] !== null ? '±' . e((string)round((float)$r['accuracy'])) . ' m' : '' ?></td>
                        <td><?= e($r['notes']) ?><br><span class="muted"><?= e($r['ip_address']) ?></span></td>
                        <td><a target="_blank" href="https://www.google.com/maps/search/?api=1&query=<?= e($r['latitude']) ?>,<?= e($r['longitude']) ?>">Google Maps</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
