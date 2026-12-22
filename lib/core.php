<?php
// NaaS Utleie – felles funksjoner: sikkerhet, innlogging, hjelpere og layout
declare(strict_types=1);

$cfg = require __DIR__ . '/../config.php';
function cfg(string $k, $default = null) { global $cfg; return $cfg[$k] ?? $default; }

// get_cfg_var, ikke ini_get: nyere PHP svarer «UTC» også når php.ini ikke har noen verdi
if (!get_cfg_var('date.timezone')) date_default_timezone_set(cfg('timezone', 'Europe/Oslo'));

require __DIR__ . '/db.php';
require __DIR__ . '/i18n.php';

const IDLE_SECONDS = 28800;     // logges ut etter 8 t uten aktivitet
const LOGIN_MAX_FAILS = 5;      // maks 5 feilede innlogginger per IP …
const LOGIN_WINDOW = 900;       // … per 15 min
const LOGIN_LOG_DAYS = 90;      // innloggingsloggen har IP-adresser og ryddes derfor

if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header_remove('X-Powered-By');

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name($https ? '__Host-naasutleie' : 'naasutleie');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
    if (!empty($_SESSION['uid']) && time() - ($_SESSION['last'] ?? 0) > IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last'] = time();
}

// ---------- Små hjelpere ----------
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
/** Lenke med escapet tekst, til bruk i oversatte setninger: t('Bruk %s i stedet', a(url('retur'), t('Retur'))) */
function a(string $href, string $text, string $cls = ''): string { return '<a href="' . h($href) . '"' . ($cls !== '' ? ' class="' . h($cls) . '"' : '') . '>' . h($text) . '</a>'; }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function url(string $page, array $args = []): string {
    return 'index.php?' . http_build_query(['p' => $page] + $args);
}
function post(string $k, string $default = ''): string { return trim((string)($_POST[$k] ?? $default)); }
function get(string $k, string $default = ''): string { return trim((string)($_GET[$k] ?? $default)); }
function today(): string { return date('Y-m-d'); }
function valid_date(string $d): bool {
    $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return $x !== false && $x->format('Y-m-d') === $d;
}
// Datoer og tall etter språk: norsk 03.12.2026 og «1 234 kr», engelsk 3 Dec 2026 og «NOK 1,234»
function fmt_date(?string $d): string {
    if (!$d) return '';
    $x = DateTimeImmutable::createFromFormat('!Y-m-d', substr($d, 0, 10));
    return $x ? $x->format(lang() === 'en' ? 'j M Y' : 'd.m.Y') : $d;
}
function fmt_dt(?string $d): string {
    if (!$d) return '';
    try { return (new DateTimeImmutable($d . ' UTC'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format(lang() === 'en' ? 'j M Y H:i' : 'd.m.Y H:i'); }
    catch (Throwable $e) { return $d; }
}
function fmt_num(float $v, int $dec = 0): string {
    return lang() === 'en' ? number_format($v, $dec, '.', ',') : number_format($v, $dec, ',', "\u{00A0}");
}
function fmt_price(?float $v): string { return $v === null ? '' : (lang() === 'en' ? 'NOK ' . fmt_num($v) : fmt_num($v) . ' kr'); }
function num_or_null(string $v): ?float { $v = trim(str_replace([',', ' '], ['.', ''], $v)); return $v === '' ? null : (float)$v; }
/** Normaliser MAC til aa:bb:cc:dd:ee:ff (tom hvis ugyldig/tom). */
function norm_mac(string $v): ?string {
    $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $v));
    if ($hex === '') return '';
    if (strlen($hex) !== 12) return null;
    return implode(':', str_split($hex, 2));
}
function status_tag(string $status): string {
    $cls = ['lager' => '', 'utplassert' => 'new', 'kontroll' => 'chg', 'rma' => 'warn', 'utrangert' => 'gone'][$status] ?? '';
    return '<span class="tag ' . $cls . '">' . h(tv(DEVICE_STATUS, $status)) . '</span>';
}
function months_between(string $from, string $to): int {
    $a = new DateTimeImmutable($from); $b = new DateTimeImmutable($to);
    $d = $a->diff($b); return $d->y * 12 + $d->m;
}

// ---------- CSRF og meldinger ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit(t('Ugyldig skjema (CSRF). Last siden på nytt.'));
    }
}
function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}

// ---------- Innlogging og roller ----------
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0'); }
function login_blocked(): bool {
    exec_sql('DELETE FROM login_attempts WHERE ts < ?', [time() - LOGIN_WINDOW]);
    return (int)qv('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [client_ip()]) >= LOGIN_MAX_FAILS;
}
function login_failed(): void { exec_sql('INSERT INTO login_attempts(ip, ts) VALUES(?, ?)', [client_ip(), time()]); }
function login_reset(): void { exec_sql('DELETE FROM login_attempts WHERE ip = ?', [client_ip()]); }

/** Logg et innloggingsforsøk. $result: ok, feil eller sperret. Vises under Admin → Systemstatus. */
function log_login(string $email, string $result): void {
    // Bare gyldige adresser lagres, i tilfelle noen skriver passordet i e-postfeltet
    $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : '';
    // En sperret IP logges én gang per sperreperiode, ellers kan den fylle loggen
    if ($result === 'sperret' && qv("SELECT 1 FROM login_log WHERE ip = ? AND result = 'sperret' AND ts > datetime('now', ?)", [client_ip(), '-' . LOGIN_WINDOW . ' seconds'])) return;
    exec_sql("DELETE FROM login_log WHERE ts < datetime('now', ?)", ['-' . LOGIN_LOG_DAYS . ' days']);
    exec_sql('INSERT INTO login_log(ip, email, user_id, result) VALUES(?, ?, (SELECT id FROM users WHERE email = ?), ?)', [client_ip(), $email, $email, $result]);
}

function attempt_login(string $email, string $pw): bool {
    $u = q1('SELECT * FROM users WHERE email = ? AND active = 1', [$email]);
    // Kjør password_verify også når brukeren ikke finnes, så svartiden ikke avslører hvilke e-poster som finnes
    $hash = $u['pw_hash'] ?? password_hash(random_bytes(8), PASSWORD_DEFAULT);
    if (!password_verify($pw, $hash) || !$u) return false;
    if (password_needs_rehash($u['pw_hash'], PASSWORD_DEFAULT)) {
        exec_sql('UPDATE users SET pw_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['last'] = time();
    unset($_SESSION['csrf']);
    exec_sql("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]);
    return true;
}
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null : q1('SELECT id, name, email, role, lang FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
    }
    return $u;
}
function role_rank(string $r): int { return ['les' => 1, 'tekniker' => 2, 'admin' => 3][$r] ?? 0; }
function can(string $role): bool { $u = current_user(); return $u !== null && role_rank($u['role']) >= role_rank($role); }
function require_role(string $role): void {
    if (!can($role)) { http_response_code(403); page_head(t('Ingen tilgang')); echo '<div class="card"><p>' . h(t('Du har ikke tilgang til denne siden.')) . '</p></div>'; page_foot(); exit; }
}

// ---------- Revisjonslogg ----------
/** Logg en endring. $before/$after er rader; bare felter som faktisk endret seg lagres. */
function audit(string $action, string $entity, ?int $id, string $summary, ?array $before = null, ?array $after = null): void {
    $diff = [];
    if ($before !== null || $after !== null) {
        foreach (array_unique(array_merge(array_keys($before ?? []), array_keys($after ?? []))) as $k) {
            if (in_array($k, ['created_at', 'pw_hash'], true)) continue;
            $a = $before[$k] ?? null; $b = $after[$k] ?? null;
            if ((string)$a !== (string)$b) $diff[$k] = [$a, $b];
        }
    }
    $u = current_user();
    exec_sql('INSERT INTO audit(user_id, user_name, action, entity, entity_id, summary, details) VALUES(?,?,?,?,?,?,?)', [
        $u['id'] ?? null, $u['name'] ?? (PHP_SAPI === 'cli' ? 'kommandolinje' : ''), $action, $entity, $id, $summary,
        $diff ? json_encode($diff, JSON_UNESCAPED_UNICODE) : '',
    ]);
}

// ---------- Layout ----------
const NAV = [
    'oversikt' => 'Oversikt',
    'kunder'   => 'Kunder',
    'utstyr'   => 'Utstyr',
    'lager'    => 'Lager',
    'retur'    => 'Retur',
    'admin'    => 'Admin',
];
function page_head(string $title, string $active = '', string $sub = ''): void {
    $site = setting('site_title', 'NaaS Utleie');
    $u = current_user(); ?>
<!DOCTYPE html>
<html lang="<?= lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> – <?= h($site) ?></title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body>
<main>
<div class="top">
  <a class="mark" href="index.php" title="<?= h($site) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="6" rx="1.5"/><rect x="3" y="14" width="18" height="6" rx="1.5"/><path d="M7 7h.01M7 17h.01M11 7h6M11 17h6"/></svg></a>
  <div class="grow"><h1><?= h($site) ?></h1><?php if ($sub !== ''): ?><div class="sub"><?= h($sub) ?></div><?php endif; ?></div>
<?php if ($u): ?>
  <form class="search noprint" method="get" action="index.php" role="search">
    <input type="hidden" name="p" value="sok">
    <input type="search" name="q" value="<?= h($active === 'sok' ? get('q') : '') ?>" placeholder="<?= h(t('Søk kunde, site, serienr, MAC …')) ?>" aria-label="<?= h(t('Søk')) ?>">
  </form>
  <nav class="seg noprint">
<?php foreach (NAV as $k => $label): if ($k === 'admin' && !can('admin')) continue; ?>
    <a href="<?= h(url($k)) ?>" class="<?= $active === $k ? 'on' : '' ?>"><?= h(t($label)) ?></a>
<?php endforeach; ?>
  </nav>
  <a class="btn icon noprint" href="<?= h(url('profil')) ?>" title="<?= h($u['name'] . ' (' . tv(ROLES, $u['role']) . ')') ?>"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></a>
<?php endif; ?>
  <button type="button" id="theme" class="icon noprint" title="<?= h(t('Bytt lys/mørk')) ?>"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg></button>
</div>
<?php foreach (flash() as [$t, $m]): ?><div class="flash <?= h($t) ?>"><?= h($m) ?></div><?php endforeach;
}
function page_foot(): void { ?>
</main>
<script src="app.js"></script>
</body>
</html>
<?php }

/** <select> med valg. $opts: verdi => tekst */
function select(string $name, array $opts, $selected, string $empty = '', string $attrs = ''): string {
    $o = '<select name="' . h($name) . '" ' . $attrs . '>';
    if ($empty !== '') $o .= '<option value="">' . h($empty) . '</option>';
    foreach ($opts as $v => $t) $o .= '<option value="' . h($v) . '"' . ((string)$v === (string)$selected ? ' selected' : '') . '>' . h($t) . '</option>';
    return $o . '</select>';
}
