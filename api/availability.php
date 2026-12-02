<?php
/* ============================================================
   MENU AVAILABILITY ENDPOINT
   ------------------------------------------------------------
   GET  -> { ok:true, unavailable:[ "Dish name", ... ] }
   POST -> name=<dish>&available=1|0
           available=0 -> add to menu_unavailable (sold out)
           available=1 -> remove from menu_unavailable

   The menu_unavailable table is created automatically, so there
   is no manual database setup after deploying.
   ============================================================ */
include 'config.php';
include 'menu.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function availability_respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$con     = db_orders();
$catalog = menu_catalog();

/* ---------- read availability ---------- */
if ($method === 'GET') {
    $unavailable = menu_unavailable_names($con);
    $con->close();

    if ($unavailable === null) {
        availability_respond(array('ok' => false, 'error' => 'Could not read availability'), 500);
    }
    availability_respond(array('ok' => true, 'unavailable' => $unavailable));
}

if ($method !== 'POST') {
    $con->close();
    header('Allow: GET, POST');
    availability_respond(array('ok' => false, 'error' => 'Method not allowed'), 405);
}

/* ---------- toggle one dish ---------- */
$name      = trim((string)($_POST['name'] ?? ''));
$available = (string)($_POST['available'] ?? '');

if ($name === '' || !isset($catalog[$name])) {
    $con->close();
    availability_respond(array('ok' => false, 'error' => 'Unknown dish'), 400);
}
if ($available !== '0' && $available !== '1') {
    $con->close();
    availability_respond(array('ok' => false, 'error' => 'available must be 0 or 1'), 400);
}
if (!menu_ensure_table($con)) {
    $con->close();
    availability_respond(array('ok' => false, 'error' => 'Could not prepare the availability table'), 500);
}

if ($available === '0') {
    // Mark sold out (INSERT IGNORE keeps a repeated tap harmless)
    $stmt = $con->prepare("INSERT IGNORE INTO menu_unavailable (Name) VALUES (?)");
} else {
    // Put the dish back on the menu
    $stmt = $con->prepare("DELETE FROM menu_unavailable WHERE Name = ?");
}

if (!$stmt) {
    $con->close();
    availability_respond(array('ok' => false, 'error' => 'Could not prepare the update'), 500);
}

$stmt->bind_param('s', $name);
$ok = $stmt->execute();
$stmt->close();

$unavailable = menu_unavailable_names($con);
$con->close();

if (!$ok || $unavailable === null) {
    availability_respond(array('ok' => false, 'error' => 'Could not save availability'), 500);
}

availability_respond(array(
    'ok'          => true,
    'name'        => $name,
    'available'   => ($available === '1'),
    'unavailable' => $unavailable,
));
