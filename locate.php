<?php
require_once __DIR__ . '/includes/db.php';

$token = preg_replace('/[^a-f0-9]/i', '', (string)($_GET['t'] ?? ''));
$link = null;

if (strlen($token) === 64) {
    $stmt = db()->prepare('
        SELECT l.*, t.name AS team_name
        FROM sarloc_links l
        JOIN teams t ON t.id = l.team_id
        WHERE l.public_token = ?
        LIMIT 1
    ');
    $stmt->execute([$token]);
    $link = $stmt->fetch();
}

$valid = $link && (int)$link['active'] === 1 && (!$link['expires_at'] || strtotime($link['expires_at']) >= time());
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="author" content="DIY-SARLOC">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>PhoneFind</title>
</head>

<body<?php if ($valid): ?> onload="startTracking()"<?php endif; ?>>

<h1>PhoneFind</h1>

<?php if (!$valid): ?>

<p id="message">This location link is invalid, disabled, or expired. Contact the rescue team by phone or SMS.</p>

<?php else: ?>

<p id="message">Finding your position, please wait...</p>

<h1 id="status-title">Searching...</h1>

<p id="location-text">
    Waiting for location permission.
</p>

<script>
var message = document.getElementById("message");
var statusTitle = document.getElementById("status-title");
var locationText = document.getElementById("location-text");
var token = <?= json_encode($token) ?>;
var trackingTimer = null;
var sendingLocation = false;

function pad(number) {
    return number < 10 ? "0" + number : String(number);
}

function currentDateTime() {
    var d = new Date();

    return pad(d.getHours()) + ":" +
           pad(d.getMinutes()) + ":" +
           pad(d.getSeconds()) + " " +
           pad(d.getDate()) + "/" +
           pad(d.getMonth() + 1) + "/" +
           d.getFullYear();
}

function startTracking() {
    getLocation();

    trackingTimer = window.setInterval(function() {
        getLocation();
    }, 300000);
}

function getLocation() {
    if (sendingLocation) {
        return;
    }

    if (navigator.geolocation) {
        sendingLocation = true;
        navigator.geolocation.getCurrentPosition(showPosition, showError, {
            enableHighAccuracy: true,
            timeout: 30000,
            maximumAge: 0
        });
    } else {
        message.innerHTML = "Location access is not supported by this browser.";
        statusTitle.innerHTML = "Position Not Found!";
        locationText.innerHTML = "";
    }
}

function showPosition(position) {
    var latitude = position.coords.latitude;
    var longitude = position.coords.longitude;
    var accuracy = position.coords.accuracy;

    var xhr = new XMLHttpRequest();
    xhr.open("POST", "api/location.php", true);
    xhr.setRequestHeader("Content-Type", "application/json");

    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            sendingLocation = false;
            var osGrid = "";

            try {
                var response = JSON.parse(xhr.responseText);
                osGrid = response.os_grid_ref || response.grid_ref || "";
            } catch (e) {}

            message.innerHTML = "Position successfully sent, stay where you are unless told otherwise.";
            statusTitle.innerHTML = "Position Found!";

            locationText.innerHTML =
                "<b>OS Grid Reference: " + (osGrid || "Unavailable") + "</b><br>" +
                "Latitude: " + latitude + "<br>" +
                "Longitude: " + longitude + "<br>" +
                "Accuracy: <font color=\"red\">&plusmn; " + Math.round(accuracy) + "m</font><br>" +
                "Time/Date: " + currentDateTime();
        }
    };

    xhr.onerror = function() {
        sendingLocation = false;
        message.innerHTML = "Position found but could not be sent. Please keep this page open.";
    };

    xhr.send(JSON.stringify({
        token: token,
        latitude: latitude,
        longitude: longitude,
        accuracy: accuracy,
        altitude: position.coords.altitude,
        speed: position.coords.speed,
        heading: position.coords.heading,
        notes: "Location sent from browser"
    }));
}

function showError(error) {
    sendingLocation = false;
    var errorText = "";

    switch (error.code) {
        case error.PERMISSION_DENIED:
            errorText = "Location access was denied.";
            break;
        case error.POSITION_UNAVAILABLE:
            errorText = "Location information is unavailable.";
            break;
        case error.TIMEOUT:
            errorText = "Location request timed out.";
            break;
        default:
            errorText = "Unknown location error.";
            break;
    }

    message.innerHTML = errorText;
    statusTitle.innerHTML = "Position Not Found!";
    locationText.innerHTML = "Please enable location services and refresh this page.";
}
</script>

<?php endif; ?>

</body>
</html>
