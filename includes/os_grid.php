<?php
/**
 * Convert WGS84 latitude/longitude to a British National Grid reference.
 * Returns null for coordinates outside the normal OSGB grid area.
 */
function os_grid_ref(float $lat, float $lon, int $digits = 10): ?string
{
    if ($digits < 2) { $digits = 2; }
    if ($digits > 10) { $digits = 10; }
    if ($digits % 2 !== 0) { $digits--; }

    $grid = wgs84_to_osgb36_easting_northing($lat, $lon);
    if ($grid === null) {
        return null;
    }

    [$easting, $northing] = $grid;
    return easting_northing_to_grid_ref($easting, $northing, $digits);
}

function wgs84_to_osgb36_easting_northing(float $lat, float $lon): ?array
{
    if ($lat < 49.0 || $lat > 62.0 || $lon < -9.5 || $lon > 2.5) {
        return null;
    }

    // WGS84 geodetic to cartesian.
    $a = 6378137.0;
    $b = 6356752.3141;
    $e2 = 1 - ($b * $b) / ($a * $a);
    $phi = deg2rad($lat);
    $lambda = deg2rad($lon);
    $h = 0.0;
    $nu = $a / sqrt(1 - $e2 * sin($phi) * sin($phi));
    $x1 = ($nu + $h) * cos($phi) * cos($lambda);
    $y1 = ($nu + $h) * cos($phi) * sin($lambda);
    $z1 = (($nu * (1 - $e2)) + $h) * sin($phi);

    // Helmert transform WGS84 -> OSGB36.
    $tx = -446.448;
    $ty = 125.157;
    $tz = -542.060;
    $s = 20.4894 * 1e-6;
    $rx = deg2rad(-0.1502 / 3600.0);
    $ry = deg2rad(-0.2470 / 3600.0);
    $rz = deg2rad(-0.8421 / 3600.0);

    $x2 = $tx + (1 + $s) * $x1 - $rz * $y1 + $ry * $z1;
    $y2 = $ty + $rz * $x1 + (1 + $s) * $y1 - $rx * $z1;
    $z2 = $tz - $ry * $x1 + $rx * $y1 + (1 + $s) * $z1;

    // Cartesian to OSGB36 geodetic on Airy 1830.
    $a = 6377563.396;
    $b = 6356256.909;
    $e2 = 1 - ($b * $b) / ($a * $a);
    $p = sqrt($x2 * $x2 + $y2 * $y2);
    $phi = atan2($z2, $p * (1 - $e2));
    do {
        $phiPrev = $phi;
        $nu = $a / sqrt(1 - $e2 * sin($phi) * sin($phi));
        $phi = atan2($z2 + $e2 * $nu * sin($phi), $p);
    } while (abs($phi - $phiPrev) > 1e-12);
    $lambda = atan2($y2, $x2);

    return latlon_osgb36_to_easting_northing($phi, $lambda);
}

function latlon_osgb36_to_easting_northing(float $phi, float $lambda): array
{
    $a = 6377563.396;
    $b = 6356256.909;
    $f0 = 0.9996012717;
    $lat0 = deg2rad(49.0);
    $lon0 = deg2rad(-2.0);
    $n0 = -100000.0;
    $e0 = 400000.0;
    $e2 = 1 - ($b * $b) / ($a * $a);
    $n = ($a - $b) / ($a + $b);

    $sinPhi = sin($phi);
    $cosPhi = cos($phi);
    $tanPhi = tan($phi);
    $nu = $a * $f0 / sqrt(1 - $e2 * $sinPhi * $sinPhi);
    $rho = $a * $f0 * (1 - $e2) / pow(1 - $e2 * $sinPhi * $sinPhi, 1.5);
    $eta2 = $nu / $rho - 1;

    $m = $b * $f0 * (
        (1 + $n + 5/4 * $n ** 2 + 5/4 * $n ** 3) * ($phi - $lat0)
        - (3 * $n + 3 * $n ** 2 + 21/8 * $n ** 3) * sin($phi - $lat0) * cos($phi + $lat0)
        + (15/8 * $n ** 2 + 15/8 * $n ** 3) * sin(2 * ($phi - $lat0)) * cos(2 * ($phi + $lat0))
        - (35/24 * $n ** 3) * sin(3 * ($phi - $lat0)) * cos(3 * ($phi + $lat0))
    );

    $dLon = $lambda - $lon0;
    $i = $m + $n0;
    $ii = $nu / 2 * $sinPhi * $cosPhi;
    $iii = $nu / 24 * $sinPhi * $cosPhi ** 3 * (5 - $tanPhi ** 2 + 9 * $eta2);
    $iiia = $nu / 720 * $sinPhi * $cosPhi ** 5 * (61 - 58 * $tanPhi ** 2 + $tanPhi ** 4);
    $iv = $nu * $cosPhi;
    $v = $nu / 6 * $cosPhi ** 3 * ($nu / $rho - $tanPhi ** 2);
    $vi = $nu / 120 * $cosPhi ** 5 * (5 - 18 * $tanPhi ** 2 + $tanPhi ** 4 + 14 * $eta2 - 58 * $tanPhi ** 2 * $eta2);

    $northing = $i + $ii * $dLon ** 2 + $iii * $dLon ** 4 + $iiia * $dLon ** 6;
    $easting = $e0 + $iv * $dLon + $v * $dLon ** 3 + $vi * $dLon ** 5;

    return [$easting, $northing];
}

function easting_northing_to_grid_ref(float $easting, float $northing, int $digits = 10): ?string
{
    if ($easting < 0 || $easting >= 700000 || $northing < 0 || $northing >= 1300000) {
        return null;
    }

    $letters = 'ABCDEFGHJKLMNOPQRSTUVWXYZ'; // No I.
    $e100k = (int)floor($easting / 100000);
    $n100k = (int)floor($northing / 100000);

    $l1 = (19 - $n100k) - ((19 - $n100k) % 5) + (int)floor(($e100k + 10) / 5);
    $l2 = (((19 - $n100k) * 5) % 25) + ($e100k % 5);

    if (!isset($letters[$l1], $letters[$l2])) {
        return null;
    }

    $precision = (int)($digits / 2);
    $scale = 10 ** (5 - $precision);
    $e = (int)floor(((int)round($easting)) % 100000 / $scale);
    $n = (int)floor(((int)round($northing)) % 100000 / $scale);

    return $letters[$l1] . $letters[$l2] . ' ' . str_pad((string)$e, $precision, '0', STR_PAD_LEFT) . ' ' . str_pad((string)$n, $precision, '0', STR_PAD_LEFT);
}
