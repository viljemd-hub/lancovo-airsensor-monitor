<?php
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/subscribers.php';

$token = $_GET['token'] ?? '';
$ok = $token !== '' && airsensor_confirm_token($token);
?>
<!DOCTYPE html>
<html lang="sl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prijava na alert obvestila</title>
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
         background:#0b0f14; color:#e5e7eb; display:flex; align-items:center; justify-content:center;
         min-height:100vh; margin:0; padding:24px; text-align:center; }
  .box { max-width:420px; }
  a { color:#60a5fa; }
</style>
</head>
<body>
  <div class="box">
    <?php if ($ok): ?>
      <h1>&#9989; Prijava potrjena</h1>
      <p>Obve\u0161\u010dali vas bomo, ko bo kakovost zraka na Lancovem prese\u017eegla nastavljen prag.</p>
    <?php else: ?>
      <h1>Povezava ni veljavna</h1>
      <p>Prijava ni najdena ali je \u017ee bila potrjena.</p>
    <?php endif; ?>
    <p><a href="index.php">&larr; Nazaj na dashboard</a></p>
  </div>
</body>
</html>
