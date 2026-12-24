<?php
// NaaS Utleie – database, skjema og migreringer
declare(strict_types=1);

const DEVICE_STATUS = [
    'lager'      => 'På lager',
    'utplassert' => 'Utplassert',
    'kontroll'   => 'Til kontroll',
    'rma'        => 'RMA hos leverandør',
    'utrangert'  => 'Utrangert',
];
const RETURN_REASONS = [
    'defekt'          => 'Defekt / feil',
    'bytte'           => 'Byttet ut',
    'kunde_avsluttet' => 'Kunden har sluttet',
    'oppgradering'    => 'Oppgradering til ny modell',
    'overflodig'      => 'Ikke lenger i bruk hos kunden',
    'annet'           => 'Annet',
];
const RETURN_CONDITIONS = [
    'ukjent' => 'Ikke kontrollert',
    'ok'     => 'OK / fungerer',
    'skadet' => 'Fysisk skadet',
    'defekt' => 'Defekt',
];
const RETURN_STAGES = [
    'kontroll'   => 'Til kontroll',
    'leverandor' => 'Hos leverandør (RMA)',
    'lukket'     => 'Lukket',
];
const RETURN_OUTCOMES = [
    'lager'    => 'Tilbake på lager',
    'reparert' => 'Reparert av leverandør, på lager',
    'erstattet'=> 'Erstattet av leverandør',
    'kreditert'=> 'Kreditert av leverandør',
    'kassert'  => 'Kassert / utrangert',
];
const ROLES = [
    'admin'   => 'Admin',
    'tekniker'=> 'Tekniker',
    'les'     => 'Lesetilgang',
];

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = cfg('db_path', __DIR__ . '/../data/naasutleie.sqlite');
    $dir = dirname($path);
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

/** Migreringer kjøres i rekkefølge. Legg ALLTID til nye på slutten – endre aldri en eksisterende. */
function migrations(): array {
    return [
        1 => <<<SQL
CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE login_attempts (ip TEXT NOT NULL, ts INTEGER NOT NULL);

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  role TEXT NOT NULL CHECK (role IN ('admin','tekniker','les')),
  pw_hash TEXT NOT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  last_login TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE customers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  number TEXT NOT NULL UNIQUE CHECK (length(number) = 6 AND number GLOB '[0-9][0-9][0-9][0-9][0-9][0-9]'),
  name TEXT NOT NULL,
  org_nr TEXT NOT NULL DEFAULT '',
  contact_name TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'aktiv' CHECK (status IN ('aktiv','avsluttet')),
  notes TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE sites (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL REFERENCES customers(id),
  name TEXT NOT NULL,
  address TEXT NOT NULL DEFAULT '',
  postal_code TEXT NOT NULL DEFAULT '',
  city TEXT NOT NULL DEFAULT '',
  contact_name TEXT NOT NULL DEFAULT '',
  contact_phone TEXT NOT NULL DEFAULT '',
  notes TEXT NOT NULL DEFAULT '',
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX sites_customer ON sites(customer_id);

CREATE TABLE contracts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL REFERENCES customers(id),
  name TEXT NOT NULL DEFAULT 'NaaS-avtale',
  start_date TEXT NOT NULL,
  months INTEGER NOT NULL DEFAULT 36,
  notice_months INTEGER NOT NULL DEFAULT 3,
  end_date TEXT,
  notes TEXT NOT NULL DEFAULT ''
);
CREATE INDEX contracts_customer ON contracts(customer_id);

CREATE TABLE device_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 100
);

CREATE TABLE models (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  type_id INTEGER NOT NULL REFERENCES device_types(id),
  vendor TEXT NOT NULL DEFAULT '',
  name TEXT NOT NULL,
  sku TEXT NOT NULL DEFAULT '',
  monthly_price REAL,
  active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE devices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  model_id INTEGER NOT NULL REFERENCES models(id),
  serial TEXT NOT NULL UNIQUE COLLATE NOCASE,
  mac TEXT NOT NULL DEFAULT '',
  asset_tag TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'lager' CHECK (status IN ('lager','utplassert','rma','utrangert')),
  site_id INTEGER REFERENCES sites(id),
  since TEXT,
  purchased_on TEXT,
  warranty_until TEXT,
  notes TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  CHECK ((status = 'utplassert') = (site_id IS NOT NULL))
);
CREATE INDEX devices_site ON devices(site_id);
CREATE INDEX devices_model ON devices(model_id);
CREATE INDEX devices_mac ON devices(mac);

-- Historikk: én rad per periode en enhet har vært et sted. Åpen rad (to_date IS NULL) = nå.
CREATE TABLE placements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  device_id INTEGER NOT NULL REFERENCES devices(id),
  status TEXT NOT NULL CHECK (status IN ('lager','utplassert','rma','utrangert')),
  site_id INTEGER REFERENCES sites(id),
  from_date TEXT NOT NULL,
  to_date TEXT,
  user_id INTEGER REFERENCES users(id),
  comment TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX placements_device ON placements(device_id);
CREATE INDEX placements_site ON placements(site_id);
CREATE UNIQUE INDEX placements_open ON placements(device_id) WHERE to_date IS NULL;

CREATE TABLE audit (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts TEXT NOT NULL DEFAULT (datetime('now')),
  user_id INTEGER REFERENCES users(id),
  user_name TEXT NOT NULL DEFAULT '',
  action TEXT NOT NULL,
  entity TEXT NOT NULL,
  entity_id INTEGER,
  summary TEXT NOT NULL DEFAULT '',
  details TEXT NOT NULL DEFAULT ''
);
CREATE INDEX audit_entity ON audit(entity, entity_id);

INSERT INTO device_types(name, sort) VALUES ('Brannmur', 10), ('Switch', 20), ('Aksesspunkt', 30);
SQL,
        // 2: ny status «kontroll», retursaker og bytte. devices/placements bygges om for ny CHECK.
        2 => <<<SQL
CREATE TABLE devices_new (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  model_id INTEGER NOT NULL REFERENCES models(id),
  serial TEXT NOT NULL UNIQUE COLLATE NOCASE,
  mac TEXT NOT NULL DEFAULT '',
  asset_tag TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'lager' CHECK (status IN ('lager','utplassert','kontroll','rma','utrangert')),
  site_id INTEGER REFERENCES sites(id),
  since TEXT,
  purchased_on TEXT,
  warranty_until TEXT,
  notes TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  CHECK ((status = 'utplassert') = (site_id IS NOT NULL))
);
INSERT INTO devices_new SELECT * FROM devices;
DROP TABLE devices;
ALTER TABLE devices_new RENAME TO devices;
CREATE INDEX devices_site ON devices(site_id);
CREATE INDEX devices_model ON devices(model_id);
CREATE INDEX devices_mac ON devices(mac);
CREATE INDEX devices_status ON devices(status);

CREATE TABLE placements_new (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  device_id INTEGER NOT NULL REFERENCES devices(id),
  status TEXT NOT NULL CHECK (status IN ('lager','utplassert','kontroll','rma','utrangert')),
  site_id INTEGER REFERENCES sites(id),
  from_date TEXT NOT NULL,
  to_date TEXT,
  user_id INTEGER REFERENCES users(id),
  comment TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
INSERT INTO placements_new SELECT * FROM placements;
DROP TABLE placements;
ALTER TABLE placements_new RENAME TO placements;
CREATE INDEX placements_device ON placements(device_id);
CREATE INDEX placements_site ON placements(site_id);
CREATE UNIQUE INDEX placements_open ON placements(device_id) WHERE to_date IS NULL;

-- Retursak: én per gang en enhet tas ut av drift (fra kunde eller fra lager)
CREATE TABLE returns (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  device_id INTEGER NOT NULL REFERENCES devices(id),
  customer_id INTEGER REFERENCES customers(id),
  site_id INTEGER REFERENCES sites(id),
  opened_date TEXT NOT NULL,
  reason TEXT NOT NULL,
  condition TEXT NOT NULL DEFAULT 'ukjent',
  stage TEXT NOT NULL CHECK (stage IN ('kontroll','leverandor','lukket')),
  rma_number TEXT NOT NULL DEFAULT '',
  vendor TEXT NOT NULL DEFAULT '',
  sent_date TEXT,
  closed_date TEXT,
  outcome TEXT CHECK (outcome IS NULL OR outcome IN ('lager','reparert','erstattet','kreditert','kassert')),
  replaced_by INTEGER REFERENCES devices(id),        -- ny enhet satt inn hos kunden (bytte)
  vendor_replacement INTEGER REFERENCES devices(id), -- enhet mottatt fra leverandør som erstatning
  notes TEXT NOT NULL DEFAULT '',
  user_id INTEGER REFERENCES users(id),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  CHECK ((stage = 'lukket') = (outcome IS NOT NULL))
);
CREATE INDEX returns_device ON returns(device_id);
CREATE INDEX returns_stage ON returns(stage);
CREATE INDEX returns_customer ON returns(customer_id);
CREATE UNIQUE INDEX returns_open ON returns(device_id) WHERE stage != 'lukket';
SQL,
        3 => <<<SQL
-- Språk per bruker ('' = systemets standardspråk)
ALTER TABLE users ADD COLUMN lang TEXT NOT NULL DEFAULT '';
SQL,
        4 => <<<SQL
-- Utstyr som kommer til underveis i en avtale. months og monthly_price er det som ble avtalt, og endres ikke om avtalen endres.
CREATE TABLE contract_additions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contract_id INTEGER NOT NULL REFERENCES contracts(id) ON DELETE CASCADE,
  model_id INTEGER NOT NULL REFERENCES models(id),
  qty INTEGER NOT NULL CHECK (qty > 0),
  unit_cost REAL NOT NULL,
  markup REAL NOT NULL DEFAULT 0,
  start_date TEXT NOT NULL,
  months INTEGER NOT NULL CHECK (months > 0),
  monthly_price REAL NOT NULL,
  notes TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX contract_additions_contract ON contract_additions(contract_id);
SQL,
        5 => <<<SQL
-- Innloggingslogg, vises under Admin → Systemstatus. Ryddes etter LOGIN_LOG_DAYS.
CREATE TABLE login_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts TEXT NOT NULL DEFAULT (datetime('now')),
  ip TEXT NOT NULL,
  email TEXT NOT NULL DEFAULT '',
  user_id INTEGER REFERENCES users(id),
  result TEXT NOT NULL CHECK (result IN ('ok','feil','sperret'))
);
CREATE INDEX login_log_ts ON login_log(ts);
SQL,
        6 => <<<SQL
-- Feilede forsøk telles per konto i tillegg til per IP. Radene er borte etter LOGIN_WINDOW.
ALTER TABLE login_attempts ADD COLUMN email TEXT NOT NULL DEFAULT '';
SQL,
    ];
}

function migrate(PDO $db): void {
    $v = (int)$db->query('PRAGMA user_version')->fetchColumn();
    $all = migrations();
    if ($v >= max(array_keys($all))) return;
    // Fremmednøkler av mens tabeller bygges om (SQLite sin anbefalte framgangsmåte), sjekkes før commit
    $db->exec('PRAGMA foreign_keys = OFF');
    try {
        foreach ($all as $n => $sql) {
            if ($n <= $v) continue;
            $db->beginTransaction();
            try {
                $db->exec($sql);
                if ($db->query('PRAGMA foreign_key_check')->fetch()) throw new RuntimeException("Migrering $n bryter fremmednøkler");
                $db->exec('PRAGMA user_version = ' . (int)$n);
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
    } finally {
        $db->exec('PRAGMA foreign_keys = ON');
    }
}

function setting(string $k, ?string $default = null): ?string {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}
function set_setting(string $k, string $v): void {
    db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, $v]);
}

/** Kjør en spørring og hent alle rader. */
function q(string $sql, array $args = []): array {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}
/** Én rad eller null. */
function q1(string $sql, array $args = []): ?array {
    $st = db()->prepare($sql);
    $st->execute($args);
    $r = $st->fetch();
    return $r === false ? null : $r;
}
/** Én verdi. */
function qv(string $sql, array $args = []) {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchColumn();
}
function exec_sql(string $sql, array $args = []): int {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}
