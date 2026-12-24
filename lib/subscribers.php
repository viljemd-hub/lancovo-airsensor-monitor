<?php
// Prijava sosedov na e-po\u0161tna alert obvestila, ko kakovost zraka prese\u017ee nastavljen prag.

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/wind.php';

// V spletnem kontekstu zazna naslov sam iz $_SERVER - cron (collector.php) pa
// tega konteksta nima (tece preko CLI), zato tam vedno pade nazaj na
// "localhost" in napacno pot. Admin lahko zato nastavi 'public_base_url'
// (nastavitve), ki ima prednost povsod, ko je izpolnjena.
function airsensor_base_url(): string {
    $configured = trim((string) airsensor_get_setting('public_base_url', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
    return $scheme . '://' . $host . $dir;
}

// Vra\u010da niz z napako (za prikaz uporabniku) ali null, \u010de je prijava uspela.
function airsensor_subscribe(string $email): ?string {
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Vpi\u0161i veljaven e-naslov.';
    }

    $pdo = airsensor_db();
    $existing = $pdo->prepare('SELECT * FROM subscribers WHERE email = :e');
    $existing->execute(['e' => $email]);
    $row = $existing->fetch(PDO::FETCH_ASSOC);

    if ($row && (int) $row['confirmed'] === 1 && (int) $row['unsubscribed'] === 0) {
        return null; // \u017ee prijavljen in potrjen - brez napake, tiho OK
    }

    $token = bin2hex(random_bytes(16));

    if ($row) {
        $pdo->prepare('UPDATE subscribers SET token = :t, confirmed = 0, unsubscribed = 0 WHERE id = :id')
            ->execute(['t' => $token, 'id' => $row['id']]);
    } else {
        $pdo->prepare('INSERT INTO subscribers (email, token, confirmed, unsubscribed, created_at) VALUES (:e, :t, 0, 0, :ts)')
            ->execute(['e' => $email, 't' => $token, 'ts' => time()]);
    }

    $confirmUrl = airsensor_base_url() . '/confirm.php?token=' . urlencode($token);
    $sent = airsensor_send_mail(
        $email,
        'Potrdi prijavo - Lancovo kakovost zraka',
        "Pozdravljeni,\n\nprijavili ste se na alert obvestila o kakovosti zraka na Lancovem.\n"
        . "Prijavo potrdite s klikom na spodnjo povezavo:\n\n{$confirmUrl}\n\n"
        . "\u010ce se niste prijavili vi, to e-po\u0161tno sporo\u010dilo preprosto prezrite."
    );

    if (!$sent) {
        return 'Prijava shranjena, a potrditvenega e-maila trenutno ni bilo mogo\u010de poslati. Poskusi kasneje.';
    }

    return null;
}

function airsensor_confirm_token(string $token): bool {
    $pdo = airsensor_db();
    $stmt = $pdo->prepare('UPDATE subscribers SET confirmed = 1, unsubscribed = 0 WHERE token = :t');
    $stmt->execute(['t' => $token]);
    return $stmt->rowCount() > 0;
}

function airsensor_unsubscribe_token(string $token): bool {
    $pdo = airsensor_db();
    $stmt = $pdo->prepare('UPDATE subscribers SET unsubscribed = 1 WHERE token = :t');
    $stmt->execute(['t' => $token]);
    return $stmt->rowCount() > 0;
}

function airsensor_confirmed_subscribers(): array {
    $pdo = airsensor_db();
    return $pdo->query('SELECT email, token FROM subscribers WHERE confirmed = 1 AND unsubscribed = 0')
        ->fetchAll(PDO::FETCH_ASSOC);
}

function airsensor_subscriber_counts(): array {
    $pdo = airsensor_db();
    $row = $pdo->query('
        SELECT
            SUM(CASE WHEN confirmed = 1 AND unsubscribed = 0 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN confirmed = 0 AND unsubscribed = 0 THEN 1 ELSE 0 END) AS pending
        FROM subscribers
    ')->fetch(PDO::FETCH_ASSOC);
    return [
        'active'  => (int) ($row['active'] ?? 0),
        'pending' => (int) ($row['pending'] ?? 0),
    ];
}

function airsensor_notify_subscribers_alarm(string $metric, ?float $value, ?array $wind = null): void {
    $subscribers = airsensor_confirmed_subscribers();
    if (empty($subscribers)) {
        return;
    }

    $publicUrl = airsensor_base_url() . '/index.php';
    $valueText = $value !== null ? $value . ' \u00b5g/m\u00b3' : 'neznana';
    $windLine = $wind !== null
        ? ("Veter ob sprozitvi: " . airsensor_wind_dir_label($wind['dir']) . ' @ ' . round($wind['speed'], 1) . " m/s\n\n")
        : '';

    foreach ($subscribers as $sub) {
        $unsubUrl = airsensor_base_url() . '/unsubscribe.php?token=' . urlencode($sub['token']);
        airsensor_send_mail(
            $sub['email'],
            '\u26a0\ufe0f Kakovost zraka na Lancovem presega prag',
            "Kakovost zraka na Lancovem trenutno presega nastavljen prag.\n\n"
            . "Merilo: {$metric} = {$valueText}\n\n"
            . $windLine
            . "Trenutno stanje: {$publicUrl}\n\n"
            . "---\nOdjava od teh obvestil: {$unsubUrl}"
        );
    }
}
