<?php
// Import fra CSV (lim inn). Kjøres alltid i én transaksjon; «Test» ruller tilbake til slutt.
const IMPORT_FORMATS = [
    'kunder'  => ['kundenr', 'navn', 'orgnr', 'kontaktperson', 'epost', 'telefon'],
    'siter'   => ['kundenr', 'site', 'adresse', 'postnr', 'sted', 'kontaktperson', 'telefon'],
    'utstyr'  => ['serienummer', 'modell', 'mac', 'kundenr', 'site', 'startdato'],
];
// Engelske kolonnenavn godtas også
const IMPORT_ALIASES = ['customerno' => 'kundenr', 'customernumber' => 'kundenr', 'name' => 'navn', 'orgno' => 'orgnr', 'contact' => 'kontaktperson',
    'contactperson' => 'kontaktperson', 'email' => 'epost', 'phone' => 'telefon', 'address' => 'adresse', 'postcode' => 'postnr', 'zip' => 'postnr',
    'city' => 'sted', 'serial' => 'serienummer', 'serialnumber' => 'serienummer', 'model' => 'modell', 'startdate' => 'startdato'];

/** Les CSV-tekst til rader med kolonnenavn fra første linje. */
function parse_csv(string $text, array $cols): array {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = preg_split('/\R/', trim($text));
    $sep = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
    $head = array_map(fn($h) => (fn($k) => IMPORT_ALIASES[$k] ?? $k)(strtolower(trim(str_replace(['-', ' ', '.', '_'], '', $h)))), str_getcsv(array_shift($lines) ?? '', $sep, '"', ''));
    $missing = array_diff(array_slice($cols, 0, 2), $head);
    if ($missing) throw new RuntimeException(t('Mangler kolonne: %s. Første linje må være overskrifter.', implode(', ', $missing)));
    $rows = [];
    foreach ($lines as $i => $line) {
        if (trim($line) === '') continue;
        $v = str_getcsv($line, $sep, '"', '');
        $r = ['_line' => $i + 2];
        foreach ($cols as $c) { $k = array_search($c, $head, true); $r[$c] = $k === false ? '' : trim((string)($v[$k] ?? '')); }
        $rows[] = $r;
    }
    return $rows;
}

function import_rows(string $kind, array $rows): array {
    $done = 0; $errs = [];
    foreach ($rows as $r) {
        $L = t('Linje %d: ', $r['_line']);
        if ($kind === 'kunder') {
            if (!preg_match('/^\d{6}$/', $r['kundenr'])) { $errs[] = $L . t('kundenummer må være 6 siffer'); continue; }
            if ($r['navn'] === '') { $errs[] = $L . t('navn mangler'); continue; }
            if (qv('SELECT id FROM customers WHERE number = ?', [$r['kundenr']])) { $errs[] = $L . t('kunde %s finnes allerede', $r['kundenr']); continue; }
            exec_sql('INSERT INTO customers(number, name, org_nr, contact_name, email, phone) VALUES(?,?,?,?,?,?)',
                [$r['kundenr'], $r['navn'], preg_replace('/\s+/', '', $r['orgnr']), $r['kontaktperson'], $r['epost'], $r['telefon']]);
            audit('import', 'kunde', (int)db()->lastInsertId(), 'Importert kunde ' . $r['kundenr'] . ' ' . $r['navn']);
        } elseif ($kind === 'siter') {
            $cid = qv("SELECT id FROM customers WHERE number = ? AND status = 'aktiv'", [$r['kundenr']]);
            if (!$cid) { $errs[] = $L . t('fant ikke aktiv kunde %s', $r['kundenr']); continue; }
            if ($r['site'] === '') { $errs[] = $L . t('site-navn mangler'); continue; }
            if (qv('SELECT id FROM sites WHERE customer_id = ? AND name = ? COLLATE NOCASE', [$cid, $r['site']])) { $errs[] = $L . t('siten finnes allerede'); continue; }
            exec_sql('INSERT INTO sites(customer_id, name, address, postal_code, city, contact_name, contact_phone) VALUES(?,?,?,?,?,?,?)',
                [$cid, $r['site'], $r['adresse'], $r['postnr'], $r['sted'], $r['kontaktperson'], $r['telefon']]);
            audit('import', 'site', (int)db()->lastInsertId(), 'Importert site ' . $r['kundenr'] . ' / ' . $r['site']);
        } else {
            $mid = qv('SELECT id FROM models WHERE name = ? COLLATE NOCASE OR (sku != \'\' AND sku = ? COLLATE NOCASE) OR (vendor || \' \' || name) = ? COLLATE NOCASE ORDER BY active DESC LIMIT 1',
                [$r['modell'], $r['modell'], $r['modell']]);
            if (!$mid) { $errs[] = $L . t('fant ikke modell «%s» (legg den til under Modeller)', $r['modell']); continue; }
            $date = $r['startdato'] !== '' ? $r['startdato'] : today();
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $date, $m)) $date = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            if (!valid_date($date)) { $errs[] = $L . t('ugyldig dato «%s» (bruk 2025-01-31 eller 31.01.2025)', $r['startdato']); continue; }
            $sid = null;
            if ($r['kundenr'] !== '' || $r['site'] !== '') {
                $sid = qv("SELECT s.id FROM sites s JOIN customers c ON c.id = s.customer_id WHERE c.number = ? AND s.name = ? COLLATE NOCASE", [$r['kundenr'], $r['site']]);
                if (!$sid) { $errs[] = $L . t('fant ikke site «%1$s» hos kunde %2$s', $r['site'], $r['kundenr']); continue; }
            }
            [$id, $e] = device_create(['model_id' => $mid, 'serial' => $r['serienummer'], 'mac' => $r['mac'], 'asset_tag' => '', 'purchased_on' => '', 'warranty_until' => '', 'notes' => ''], $date);
            if (!$e && $sid) $e = device_place($id, 'utplassert', (int)$sid, $date, t('Importert'));
            if ($e) { $errs[] = $L . $e; continue; }
        }
        $done++;
    }
    return [$done, $errs];
}

$kind = post('kind', get('type', 'kunder'));
if (!isset(IMPORT_FORMATS[$kind])) $kind = 'kunder';
$text = (string)($_POST['csv'] ?? '');
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dry = post('run') !== 'import';
    try {
        if (strlen($text) > 1_000_000) throw new RuntimeException(t('For mye tekst (maks 1 MB). Del opp filen.'));
        $rows = parse_csv($text, IMPORT_FORMATS[$kind]);
        if (!$rows) throw new RuntimeException(t('Ingen rader å importere.'));
        $db = db();
        $db->beginTransaction();
        [$done, $errs] = import_rows($kind, $rows);
        if ($dry || $errs) $db->rollBack(); else $db->commit();
        $result = ['dry' => $dry, 'done' => $done, 'errs' => $errs, 'total' => count($rows)];
        if (!$dry && !$errs) { flash(t('%d rader importert.', $done)); redirect(url('import', ['type' => $kind])); }
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        $result = ['dry' => true, 'done' => 0, 'errs' => [$e->getMessage()], 'total' => 0];
    }
}
page_head(t('Import'), 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>"><?= t('Admin') ?></a> / <?= t('Import') ?></div>
<nav class="seg">
<?php foreach (tl(['kunder' => 'Kunder', 'siter' => 'Siter', 'utstyr' => 'Utstyr']) as $k => $l): ?>
  <a href="<?= h(url('import', ['type' => $k])) ?>" class="<?= $k === $kind ? 'on' : '' ?>"><?= h($l) ?></a>
<?php endforeach; ?>
</nav>
<?php if ($result): ?>
  <?php if ($result['errs']): ?>
  <div class="flash err"><b><?= h(t('%d feil – ingenting er lagret.', count($result['errs']))) ?></b><br><?= implode('<br>', array_map('h', array_slice($result['errs'], 0, 50))) ?><?= count($result['errs']) > 50 ? '<br>…' : '' ?></div>
  <?php elseif ($result['dry']): ?>
  <div class="flash ok"><?= h(t('Test OK: alle %d rader kan importeres. Trykk «Importer» for å lagre.', (int)$result['total'])) ?></div>
  <?php endif; ?>
<?php endif; ?>
<form class="card" method="post" action="<?= h(url('import', ['type' => $kind])) ?>">
  <h2><?= h(t('Importer %s', mb_strtolower(t(ucfirst($kind))))) ?></h2>
  <?= csrf_field() ?><input type="hidden" name="kind" value="<?= h($kind) ?>">
  <p class="muted"><?= t('Lim inn fra Excel (lagret som CSV) eller tekst. Første linje er overskrifter. Semikolon eller komma. Rekkefølgen på kolonnene spiller ingen rolle. Importer kunder først, så siter, så utstyr.') ?></p>
  <pre><code><?= h(implode(';', IMPORT_FORMATS[$kind])) ?>
<?= h(['kunder' => '100001;Eksempel AS;912345678;Kari Nordmann;kari@eksempel.no;99887766',
       'siter' => '100001;Hovedkontor;Storgata 1;0155;Oslo;Ola Nordmann;99887766',
       'utstyr' => 'FGT40FTK2209ABCD;FortiGate 40F;04:d5:90:12:34:56;100001;Hovedkontor;2025-01-15'][$kind]) ?></code></pre>
  <?php if ($kind === 'utstyr'): ?><p class="small muted"><?= t('«modell» matcher modellnavn, SKU eller «Produsent Modell». Uten kundenr og site legges enheten på lager.') ?></p><?php endif; ?>
  <label>CSV <textarea name="csv" rows="12" class="mono" required><?= h($text) ?></textarea></label>
  <div class="form-actions">
    <button type="submit" name="run" value="test"><?= t('Test') ?></button>
    <button class="primary" type="submit" name="run" value="import"><?= t('Importer') ?></button>
  </div>
</form>
<?php page_foot();
