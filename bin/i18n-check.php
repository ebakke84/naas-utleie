<?php
// Finn tekster som mangler oversettelse.  php bin/i18n-check.php [språk]   (standard: en)
// Leser alle t(), tn() og tl()-kall i koden og listene i lib/db.php, og sammenligner med lang/<språk>.php.
// Avslutter med kode 1 hvis noe mangler, så den kan brukes i CI.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
$lang = $argv[1] ?? 'en';
$table = require "$root/lang/$lang.php";

function strings_in(string $file): array {
    $tok = array_values(array_filter(token_get_all(file_get_contents($file)), fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $out = [];
    $str = fn($t) => is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && $t[1][0] === "'" ? stripcslashes(str_replace(["\\'", '\\\\'], ["'", '\\'], substr($t[1], 1, -1))) : null;
    $n = count($tok);
    for ($i = 0; $i < $n - 2; $i++) {
        if (!is_array($tok[$i]) || $tok[$i][0] !== T_STRING || $tok[$i + 1] !== '(') continue;
        $fn = $tok[$i][1];
        $prev = $tok[$i - 1] ?? null;
        if ($prev === '->' || (is_array($prev) && $prev[0] === T_FUNCTION)) continue;
        if ($fn === 't' && ($s = $str($tok[$i + 2])) !== null) $out[] = $s;
        if ($fn === 'tn') {
            // tn($n, 'en', 'flere'): finn de to første strengene etter første komma
            $found = 0;
            for ($j = $i + 2; $j < $n && $found < 2; $j++) if (($s = $str($tok[$j])) !== null) { $out[] = $s; $found++; }
        }
        if ($fn === 'tl' && $tok[$i + 2] === '[') {
            $depth = 0;
            for ($j = $i + 2; $j < $n; $j++) {
                if ($tok[$j] === '[') $depth++;
                if ($tok[$j] === ']' && --$depth === 0) break;
                // verdier (ikke nøkler): strenger som ikke står foran =>
                if ($depth === 1 && ($s = $str($tok[$j])) !== null && $tok[$j + 1] !== null && !(is_array($tok[$j + 1]) && $tok[$j + 1][0] === T_DOUBLE_ARROW)) $out[] = $s;
            }
        }
    }
    return $out;
}

$files = array_merge(glob("$root/*.php"), glob("$root/lib/*.php"), glob("$root/pages/*.php"));
$need = [];
foreach ($files as $f) foreach (strings_in($f) as $s) $need[$s][] = basename($f);
// Lister som oversettes med tl()/tv() der de brukes, og navn som vises via t($verdi)
require_once "$root/lib/db.php";
require_once "$root/lib/devices.php";
require_once "$root/lib/system.php";
$extra = array_merge(array_values(DEVICE_STATUS), array_values(RETURN_REASONS), array_values(RETURN_CONDITIONS), array_values(RETURN_STAGES),
    array_values(RETURN_OUTCOMES), array_values(ROLES), array_values(AGE_BASIS), array_values(BACKUP_STATES), array_values(LOGIN_RESULTS),
    ['Oversikt', 'Kunder', 'Utstyr', 'Lager', 'Retur', 'Admin'],                   // menyen
    ['Brannmur', 'Switch', 'Aksesspunkt'],                                         // standard utstyrstyper
    ['Aktiv', 'Avsluttet', 'Registrert'],                                          // kundestatus og første historikklinje
    ['kunder', 'utstyr', 'retur', 'levetid', 'historikk'],                         // filnavn ved eksport
    ['opprett', 'endre', 'slett', 'flytt', 'utplasser', 'hent_inn', 'bytte', 'eksport', 'import', // revisjonslogg
     'kunde', 'site', 'avtale', 'enhet', 'modell', 'type', 'bruker', 'innstillinger', 'plassering', 'tillegg',
     'Kunde', 'Site', 'Avtale', 'Enhet', 'Modell', 'Type', 'Bruker', 'Innstillinger', 'Plassering', 'Retur', 'Tillegg']);
foreach ($extra as $s) $need[$s][] = 'lister';

$missing = array_diff_key($need, $table);
$unused = array_diff_key($table, $need);
foreach ($missing as $s => $where) echo "MANGLER: " . var_export($s, true) . "  (" . implode(', ', array_unique($where)) . ")\n";
foreach ($unused as $s => $_) echo "UBRUKT:  " . var_export($s, true) . "\n";
// Plassholdere må stemme
foreach ($table as $k => $v) {
    preg_match_all('/%(\d+\$)?[sd]/', $k, $a); preg_match_all('/%(\d+\$)?[sd]/', $v, $b);
    $norm = fn($m) => count(array_unique($m[0]));
    if ($norm($a) !== $norm($b)) echo "PLASSHOLDERE: " . var_export($k, true) . "\n";
}
echo count($need) . " tekster, " . count($missing) . " mangler, " . count($unused) . " ubrukte.\n";
exit($missing ? 1 : 0);
