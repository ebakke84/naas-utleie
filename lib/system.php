<?php
// NaaS Utleie – status for backup, disk og logger (Admin → Systemstatus)
//
// PHP-FPM-poolen kan ikke kjøre kommandoer eller lese systemd-loggen. Alt her leses derfor fra
// backupmappen og loggmappen, som appbrukeren eier.
declare(strict_types=1);

const BACKUP_MAX_AGE = 26 * 3600;    // nattlig kopi med opptil 20 min forsinkelse, pluss litt slingring
const LOG_TAIL_BYTES = 262144;       // leser bare slutten av store loggfiler
const DISK_LOW_BYTES = 1073741824;   // advarsel under 1 GB ledig
const LOGIN_RESULTS = ['ok' => 'Innlogget', 'feil' => 'Feilet', 'sperret' => 'Sperret'];
const BACKUP_STATES = ['ok' => 'OK', 'feil' => 'Feilet', 'gammel' => 'Forsinket', 'mangler' => 'Mangler'];

function fmt_bytes(float $b): string {
    foreach (['B', 'kB', 'MB', 'GB'] as $u) {
        if ($b < 1024) return fmt_num($b, $u === 'B' || $b >= 100 ? 0 : 1) . "\u{00A0}" . $u;
        $b /= 1024;
    }
    return fmt_num($b, 1) . "\u{00A0}TB";
}
function fmt_ts(int $ts): string { return fmt_dt(gmdate('Y-m-d H:i:s', $ts)); }

/** Linjene på slutten av en logg, eldste først. Tar med forrige roterte fil (.1), så loggen ikke er tom rett etter rotering. */
function log_lines(string $name): array {
    $out = [];
    foreach (['.1', ''] as $suffix) {
        $f = cfg('log_dir') . '/' . $name . $suffix;
        if (!is_file($f) || !is_readable($f)) continue;
        $size = (int)filesize($f);
        $from = max(0, $size - LOG_TAIL_BYTES);
        $txt = (string)file_get_contents($f, false, null, $from);
        if ($from > 0) $txt = (string)substr($txt, (int)strpos($txt, "\n") + 1);   // første linje er trolig kuttet
        foreach (explode("\n", mb_scrub($txt, 'UTF-8')) as $l) if (trim($l) !== '') $out[] = rtrim($l);
    }
    return $out;
}

/** Kopier på disk og feilede kjøringer, nyeste først, med samlet tilstand (se BACKUP_STATES). */
function backup_status(): array {
    $dir = cfg('backup_dir');
    $runs = []; $size = 0; $copies = 0; $last = 0; $lastFail = 0;
    foreach (is_dir($dir) ? (glob($dir . '/naasutleie-*.sqlite.gz') ?: []) : [] as $f) {
        $ts = (int)filemtime($f); $b = (int)filesize($f);
        $runs[] = ['ts' => $ts, 'ok' => true, 'text' => basename($f), 'size' => $b];
        $size += $b; $copies++; $last = max($last, $ts);
    }
    foreach (log_lines('backup.log') as $l) {
        [$when, $res, $msg] = explode("\t", $l, 3) + ['', '', ''];
        $ts = strtotime($when);
        if ($res !== 'FEIL' || $ts === false) continue;
        $runs[] = ['ts' => $ts, 'ok' => false, 'text' => $msg, 'size' => null];
        $lastFail = max($lastFail, $ts);
    }
    usort($runs, fn($a, $b) => $b['ts'] <=> $a['ts']);
    $state = match (true) {
        $lastFail > $last => 'feil',
        $last === 0 => 'mangler',
        time() - $last > BACKUP_MAX_AGE => 'gammel',
        default => 'ok',
    };
    return ['state' => $state, 'last' => $last, 'copies' => $copies, 'size' => $size, 'runs' => $runs];
}
function backup_class(string $state): string { return ['ok' => 'good', 'feil' => 'bad'][$state] ?? 'warnnum'; }

/** Feil fra PHP-loggen. Like feil slås sammen: antall, første og siste tidspunkt. Sist sett først. */
function php_errors(): array {
    $entries = [];
    foreach (log_lines('php-error.log') as $l) {
        if (preg_match('/^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2} [^\]]+)\] (.*)$/', $l, $m) && ($ts = strtotime($m[1])) !== false) {
            $entries[] = ['ts' => $ts, 'text' => preg_replace('/^PHP /', '', $m[2]), 'trace' => ''];
        } elseif ($entries) {
            // Argumenter i stack trace kan inneholde passord og kundedata, og vises derfor ikke
            $entries[count($entries) - 1]['trace'] .= preg_replace('/^(#\d+ .*?: [^(]*)\(.*$/', '$1(…)', $l) . "\n";
        }
    }
    $out = [];
    foreach ($entries as $e) {
        $k = $e['text'];
        $out[$k] ??= ['first' => $e['ts'], 'count' => 0];
        $out[$k] = ['last' => $e['ts'], 'count' => $out[$k]['count'] + 1] + $e + $out[$k];
    }
    usort($out, fn($a, $b) => $b['last'] <=> $a['last']);
    return $out;
}

/** Versjonen install.sh la ut, f.eks. «a1b2c3d 2026-12-22». Tom ved utvikling. */
function app_version(): string {
    $f = __DIR__ . '/../VERSION';
    return is_file($f) ? trim((string)file_get_contents($f)) : '';
}
