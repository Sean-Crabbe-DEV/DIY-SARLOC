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
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="author" content="Panos Bogris, Antony Chazapis">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>ΠΟΒ4Χ4 SARLOC</title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body class="public-body"<?= $valid ? ' onload="getLocation()"' : '' ?>>
<div class="public-card">
<?php if (!$valid): ?>
    <h2 id="location-text">Location link unavailable</h2>
    <p id="help-text">This SARLOC link is invalid, disabled, or expired. Contact the rescue team by phone or SMS.</p>
<?php else: ?>
    <h2 id="location-text">ΑΝΑΖΗΤΗΣΗ ΣΥΝΤΕΤΑΓΜΕΝΩΝ...</h2>
    <p id="help-text">Περιμένετε 30 δευτερόλεπτα. Αν δεν εμφανιστουν συντεταγμένες καντε refresh τη σελίδα.</p>
    <script>
var x = document.getElementById("location-text");
var h = document.getElementById("help-text");
var token = <?= json_encode($token) ?>;

function getLocation() {
  if (navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(showPosition, showError, {enableHighAccuracy: true, timeout: 30000, maximumAge: 0});
  } else {
    x.innerHTML = "Η ΠΡΟΣΒΑΣΗ ΣΤΗΝ ΤΟΠΟΘΕΣΙΑ ΔΕΝ ΥΠΟΣΤΗΡΙΖΕΤΑΙ ΑΠΟ ΑΥΤΟ ΤΟ ΠΡΟΓΡΑΜΜΑ";
    showHelp();
  }
}

function showPosition(position) {
  var xhr = new XMLHttpRequest();
  xhr.open("POST", "api/location.php", true);
  xhr.setRequestHeader('Content-Type', 'application/json');
  xhr.onreadystatechange = function() {
    if (this.readyState === 4) {
      var grid = "";
      try {
        var response = JSON.parse(this.responseText || "{}");
        if (response.os_grid_ref) {
          grid = "<br>OS GRID: " + response.os_grid_ref;
        }
      } catch (e) {}
      x.innerHTML = "Γ. ΜΗΚΟΣ: " + position.coords.latitude + "<br>" +
                    "Γ. ΠΛΑΤΟΣ: " + position.coords.longitude + grid + "<br><br>" +
                    "Η ΤΟΠΟΘΕΣΙΑ ΕΣΤΑΛΗ<br><br>" +
                    "<a href=\"https://www.google.com/maps/search/?api=1&query=" + position.coords.latitude + "," + position.coords.longitude + "\" target=\"_blank\">ΠΡΟΒΟΛΗ ΣΤΟΝ ΧΑΡΤΗ</a>";
      h.innerHTML = "";
    }
  };
  xhr.send(JSON.stringify({
    "token": token,
    "latitude": position.coords.latitude,
    "longitude": position.coords.longitude,
    "accuracy": position.coords.accuracy,
    "altitude": position.coords.altitude,
    "speed": position.coords.speed,
    "heading": position.coords.heading,
    "notes": "Location sent from browser"
  }));
}

function showError(error) {
  switch (error.code) {
    case error.PERMISSION_DENIED:
      x.innerHTML = "ΔΕΝ ΕΠΙΤΡΕΠΕΤΑΙ Η ΠΡΟΣΒΑΣΗ ΣΤΗΝ ΤΟΠΟΘΕΣΙΑ";
      break;
    case error.POSITION_UNAVAILABLE:
      x.innerHTML = "ΔΕΝ ΥΠΑΡΧΕΙ ΠΛΗΡΟΦΟΡΙΑ ΤΟΠΟΘΕΣΙΑΣ";
      break;
    case error.TIMEOUT:
      x.innerHTML = "ΠΕΡΑΣΕ Ο ΜΕΓΙΣΤΟΣ ΧΡΟΝΟΣ ΑΝΑΜΟΝΗΣ";
      break;
    default:
      x.innerHTML = "ΑΓΝΩΣΤΟ ΣΦΑΛΜΑ";
      break;
  }
  showHelp();
}

function showHelp() {
  if (navigator.userAgent.match(/(iPad|iPhone|iPod)/g)) {
    h.innerHTML = "Αν είστε κάτοχος συσκευής <b>iPhone</b>, παρακαλούμε μεταβείτε στις Ρυθμίσεις στο: Γενικά => Επαναφορά => Τοποθεσία και απόρρητο και κάντε επαναφορά. Στη συνέχεια ξαναπατήστε στο σύνδεσμο που λάβατε με SMS.";
  } else {
    h.innerHTML = "Αν είστε κάτοχος συσκευής <b>Android</b>, παρακαλούμε βεβαιωθείτε ότι χρησιμοποιείτε τον Chrome browser, ότι οι υπηρεσίες τοποθεσίας ειναι ενεργές (Υψηλή ακρίβεια) και ότι στον Chrome επιτρέπεται η διαχείρηση της τοποθεσίας σας (Ρυθμίσεις => Υπηρεσίες Τοποθεσίας). Στη συνέχεια ξαναπατήστε στο σύνδεσμο που λάβατε με SMS.";
  }
}
    </script>
<?php endif; ?>
</div>
</body>
</html>
