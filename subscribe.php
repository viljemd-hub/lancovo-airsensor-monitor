<?php
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/subscribers.php';

$error = null;
$ok = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $error = airsensor_subscribe($email);
    $ok = ($error === null);
}

header('Location: index.php?' . ($ok ? 'subscribed=1' : 'suberror=' . urlencode($error ?? 'Napaka.')));
exit;
