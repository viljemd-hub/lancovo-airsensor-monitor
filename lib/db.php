<?php
// Skupna SQLite povezava za AirSensor Monitor (Lancovo).
// Lastno od CM - povsem lo\u010den projekt, brez odvisnosti od obstoje\u010dih CM podatkovnih baz.

define('AIRSENSOR_DB_PATH', __DIR__ . '/../data/airsensor.sqlite');

function airsensor_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $pdo = new PDO('sqlite:' . AIRSENSOR_DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA busy_timeout=5000');

    // Vse spodnje je idempotentno (IF NOT EXISTS / OR IGNORE), zato varno kli\u010demo ob vsaki povezavi -
    // tako nove tabele/nastavitve pridejo tudi na \u017ee obstoje\u010do podatkovno bazo brez ro\u010dne migracije.
    airsensor_init_schema($pdo);

    return $pdo;
}

// CREATE TABLE IF NOT EXISTS ne doda novih stolpcev na \u017ee obstoje\u010do tabelo -
// zato stolpce, dodane po prvotni izdaji (npr. veter), dodajamo ro\u010dno in idempotentno.
function airsensor_add_column_if_missing(PDO $pdo, string $table, string $column, string $type): void {
    $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        if ($c['name'] === $column) {
            return;
        }
    }
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$type}");
}

function airsensor_init_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS readings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            pm1 REAL,
            pm25 REAL,
            pm10 REAL,
            air_quality_level INTEGER,
            raw_json TEXT
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_readings_ts ON readings(ts);");
    airsensor_add_column_if_missing($pdo, 'readings', 'wind_dir', 'REAL');
    airsensor_add_column_if_missing($pdo, 'readings', 'wind_speed', 'REAL');
    airsensor_add_column_if_missing($pdo, 'readings', 'wind_source', 'TEXT');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS alarm_state (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            active INTEGER NOT NULL DEFAULT 0,
            triggered_at INTEGER,
            trigger_metric TEXT,
            trigger_value REAL,
            acknowledged_at INTEGER,
            consecutive_over INTEGER NOT NULL DEFAULT 0,
            consecutive_under INTEGER NOT NULL DEFAULT 0
        );
    ");
    $pdo->exec("INSERT OR IGNORE INTO alarm_state (id, active) VALUES (1, 0);");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS alarm_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            event TEXT NOT NULL,
            metric TEXT,
            value REAL,
            note TEXT
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS page_views (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ts INTEGER NOT NULL,
            ip TEXT,
            day TEXT NOT NULL
        );
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_page_views_day ON page_views(day);");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS subscribers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            token TEXT NOT NULL UNIQUE,
            confirmed INTEGER NOT NULL DEFAULT 0,
            unsubscribed INTEGER NOT NULL DEFAULT 0,
            created_at INTEGER NOT NULL
        );
    ");

    $defaults = [
        'pm1_threshold'       => '20',
        'pm25_threshold'      => '35',
        'pm10_threshold'      => '50',
        'hysteresis_pct'      => '10',
        'confirm_readings'    => '2',
        'sensor_ip'           => '192.168.2.157',
        'siren_relay_ip'      => '',
        'siren_relay_key'     => '',
        'siren_enabled'       => '0',
        'public_title'        => 'Lancovo - kakovost zraka',
        'wind_lat'            => '',
        'wind_lon'            => '',
        'public_base_url'     => '',
    ];
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)");
    foreach ($defaults as $k => $v) {
        $stmt->execute(['k' => $k, 'v' => $v]);
    }
}

function airsensor_get_setting(string $key, ?string $default = null): ?string {
    $stmt = airsensor_db()->prepare("SELECT value FROM settings WHERE key = :k");
    $stmt->execute(['k' => $key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? $row['value'] : $default;
}

function airsensor_set_setting(string $key, string $value): void {
    $stmt = airsensor_db()->prepare("
        INSERT INTO settings (key, value) VALUES (:k, :v)
        ON CONFLICT(key) DO UPDATE SET value = :v
    ");
    $stmt->execute(['k' => $key, 'v' => $value]);
}

function airsensor_all_settings(): array {
    $rows = airsensor_db()->query("SELECT key, value FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    return $rows;
}
