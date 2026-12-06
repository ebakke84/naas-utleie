<?php
// NaaS Utleie – språk
//
// Norsk er kildespråket: teksten i koden er den norske teksten, og t('Kunder') slår den opp i
// lang/<språk>.php. Finnes ingen oversettelse, vises den norske teksten. bin/i18n-check.php
// lister tekster som mangler oversettelse.
//
// Tekster med verdier bruker sprintf-plassholdere: t('%d enheter', $n). Bruk %1$s, %2$s når
// rekkefølgen kan bli forskjellig mellom språkene.
declare(strict_types=1);

const LANGS = ['nb' => 'Norsk', 'en' => 'English'];
const LANG_DEFAULT = 'nb';

/** Aktivt språk: brukerens valg, ellers valg på innloggingssiden, ellers systemets standard. */
function lang(): string {
    static $default = null;
    if (isset($GLOBALS['__lang_override'])) return $GLOBALS['__lang_override'];
    if (PHP_SAPI !== 'cli') {
        $u = current_user();
        if ($u && isset(LANGS[$u['lang'] ?? ''])) return $u['lang'];
        if (isset(LANGS[$_SESSION['lang'] ?? ''])) return $_SESSION['lang'];
    }
    if ($default === null) { $d = setting('default_lang', LANG_DEFAULT); $default = isset(LANGS[$d]) ? $d : LANG_DEFAULT; }
    return $default;
}
/** Bytt språk for resten av forespørselen (f.eks. rett etter at brukeren har lagret nytt språk). */
function set_lang(string $l): void { if (isset(LANGS[$l])) $GLOBALS['__lang_override'] = $l; }

function i18n_table(string $lang): array {
    static $tables = [];
    if (!isset($tables[$lang])) {
        $f = __DIR__ . '/../lang/' . $lang . '.php';
        $tables[$lang] = $lang !== 'nb' && is_file($f) ? require $f : [];
    }
    return $tables[$lang];
}

/** Oversett en tekst. Ekstra argumenter settes inn med sprintf. */
function t(string $s, ...$args): string {
    $x = i18n_table(lang())[$s] ?? $s;
    return $args ? vsprintf($x, $args) : $x;
}
/** Entall/flertall: tn($n, '%d enhet', '%d enheter') */
function tn(int $n, string $one, string $many, ...$args): string {
    return t($n === 1 ? $one : $many, $n, ...$args);
}
/** Oversett verdiene i en liste (statuser, årsaker, roller …). */
function tl(array $labels): array { return array_map('t', $labels); }
/** Én verdi fra en liste, oversatt. */
function tv(array $labels, ?string $key): string { return $key !== null && isset($labels[$key]) ? t($labels[$key]) : (string)$key; }
