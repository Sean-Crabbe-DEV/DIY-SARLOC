<?php
require_once __DIR__ . '/includes/db.php';
$token = preg_replace('/[^a-f0-9]/i', '', (string)($_GET['t'] ?? ''));
$link = null;
if (strlen($token) === 64) {
    $stmt = db()->prepare('SELECT l.*, t.name AS team_name FROM sarloc_links l JOIN teams t ON t.id=l.team_id WHERE l.public_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $link = $stmt->fetch();
}
$valid = $link && (int)$link['active'] === 1 && (!$link['expires_at'] || strtotime($link['expires_at']) >= time());
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SARLOC location request</title><link rel="stylesheet" href="assets/app.css"></head>
<body class="public-body">
<div class="public-card">
<?php if (!$valid): ?>
    <h1>Location link unavailable</h1>
    <p>This SARLOC link is invalid, disabled, or expired. Contact the rescue team by phone or SMS.</p>
<?php else: ?>
    <h1>Share your location</h1>
    <p><strong><?= e($link['team_name']) ?></strong> has sent you a secure location request.</p>
    <p>Press the button below and allow location access when your phone asks. Your browser will send your GPS coordinates back to the rescue team.</p>
    <button id="sendBtn" type="button">Send my location</button>
    <div id="status" class="public-status">Waiting for you to press the button.</div>
    <p class="muted">For best accuracy, turn on GPS/location services and stay outside or near a window if safe. This page works best over mobile data or Wi-Fi with HTTPS.</p>
    <script>
    const token = <?= json_encode($token) ?>;
    const statusBox = document.getElementById('status');
    const btn = document.getElementById('sendBtn');
    function setStatus(text){ statusBox.textContent = text; }
    async function sendPosition(position){
        const payload = {
            token,
            latitude: position.coords.latitude,
            longitude: position.coords.longitude,
            accuracy: position.coords.accuracy,
            altitude: position.coords.altitude,
            speed: position.coords.speed,
            heading: position.coords.heading,
            notes: 'Location sent from browser'
        };
        const res = await fetch('api/location.php', {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify(payload)
        });
        if(!res.ok){ throw new Error(await res.text()); }
        setStatus('Location sent. You can keep this page open; another update will be sent if your location changes.');
    }
    function errorText(error){
        switch(error.code){
            case error.PERMISSION_DENIED: return 'Location permission was denied. Please enable location access for this browser and try again.';
            case error.POSITION_UNAVAILABLE: return 'Your phone could not get a location fix. Check GPS/location services and try again.';
            case error.TIMEOUT: return 'Location timed out. Move somewhere with a clearer view of the sky if safe, then try again.';
            default: return 'Unknown location error. Try again or contact the team directly.';
        }
    }
    btn.addEventListener('click', () => {
        if (!navigator.geolocation) {
            setStatus('This browser does not support location sharing.');
            return;
        }
        btn.disabled = true;
        setStatus('Getting your GPS location...');
        navigator.geolocation.getCurrentPosition(
            pos => sendPosition(pos).catch(err => { setStatus('Could not send location: ' + err.message); btn.disabled = false; }),
            err => { setStatus(errorText(err)); btn.disabled = false; },
            {enableHighAccuracy: true, timeout: 30000, maximumAge: 0}
        );
        navigator.geolocation.watchPosition(
            pos => sendPosition(pos).catch(() => {}),
            () => {},
            {enableHighAccuracy: true, timeout: 60000, maximumAge: 15000}
        );
    });
    </script>
<?php endif; ?>
</div></body></html>
