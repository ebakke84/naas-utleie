<?php
// Bytt en utplassert enhet: ny enhet inn på samme site, gammel går i retur. Begge kobles sammen.
$id = (int)($_REQUEST['id'] ?? 0);
$old = device_get($id);
if (!$old) { http_response_code(404); page_head('Fant ikke enheten', 'utstyr'); echo '<div class="card"><p>Fant ikke enheten.</p></div>'; page_foot(); exit; }
if ($old['status'] !== 'utplassert') { flash($old['serial'] . ' er ikke utplassert, og kan ikke byttes.', 'warn'); redirect(url('enhet', ['id' => $id])); }

// Ledige enheter av samme type på lager, samme modell først
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager' AND t.id = ? ORDER BY (m.id = ?) DESC, m.name, d.since, d.id", [$old['type_id'], $old['model_id']]);
$opts = [];
foreach ($stock as $s) $opts[$s['id']] = $s['serial'] . ' – ' . trim($s['vendor'] . ' ' . $s['model']) . ($s['mac'] ? ' (' . $s['mac'] . ')' : '');

$f = ['new_id' => '', 'new_serial' => '', 'new_mac' => '', 'new_model_id' => (string)$old['model_id'], 'date' => today(),
    'reason' => 'defekt', 'condition' => 'defekt', 'to' => 'kontroll', 'rma_number' => '', 'vendor' => '', 'notes' => ''];
$errs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['new_id', 'new_serial', 'new_mac', 'new_model_id', 'date'] as $k) $f[$k] = post($k);
    $f = return_post() + $f;
    if (!valid_date($f['date'])) $errs[] = 'Ugyldig dato.';
    elseif ($f['date'] > today()) $errs[] = 'Datoen kan ikke være fram i tid.';
    $newSerial = strtoupper($f['new_serial']);
    if (!$errs && $newSerial !== '') {
        // Skannet/skrevet serienummer: bruk enheten om den finnes, ellers registrer den
        $ex = q1('SELECT id, status FROM devices WHERE serial = ?', [$newSerial]);
        if ($ex) $f['new_id'] = (string)$ex['id'];
    }
    if (!$errs && $f['new_id'] === '' && $newSerial === '') $errs[] = 'Velg ny enhet fra lager, eller skriv serienummeret på den nye enheten.';
    if (!$errs) {
        $err = in_tx(function () use (&$f, $id, $newSerial) {
            $newId = (int)$f['new_id'];
            if (!$newId) {
                $row = ['model_id' => $f['new_model_id'], 'serial' => $newSerial, 'mac' => $f['new_mac'], 'asset_tag' => '', 'purchased_on' => '', 'warranty_until' => '', 'notes' => ''];
                [$newId, $e] = device_create($row, $f['date']);
                if ($e) return $e;
                $f['new_id'] = (string)$newId;
            }
            return device_swap($id, $newId, $f['date'], $f['to'], $f);
        });
        if ($err) $errs[] = $err;
        else {
            $new = device_get((int)$f['new_id']);
            flash($old['serial'] . ' er byttet med ' . $new['serial'] . ' på ' . $old['site'] . '. ' . $old['serial'] . ' er lagt i retur.');
            redirect(url('site', ['id' => $old['site_id']]));
        }
    }
}

page_head('Bytt ' . $old['serial'], 'utstyr', $old['cust_number'] . ' ' . $old['customer'] . ' / ' . $old['site']);
?>
<div class="crumb"><a href="<?= h(url('kunde', ['id' => $old['customer_id']])) ?>"><?= h($old['cust_number'] . ' ' . $old['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $old['site_id']])) ?>"><?= h($old['site']) ?></a> / <a href="<?= h(url('enhet', ['id' => $id])) ?>"><?= h($old['serial']) ?></a> / Bytt</div>
<form class="card" method="post" action="<?= h(url('bytte', ['id' => $id])) ?>">
  <h2>Bytt <span class="mono"><?= h($old['serial']) ?></span> <span class="muted"><?= h($old['type'] . ' – ' . trim($old['vendor'] . ' ' . $old['model'])) ?></span></h2>
  <p class="muted small">Den nye enheten settes inn på <?= h($old['site']) ?> fra samme dato, og <?= h($old['serial']) ?> går i retur. Begge enhetene får en kobling til hverandre i historikken.</p>
  <?= csrf_field() ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <h3>Ny enhet</h3>
  <div class="grid">
    <label class="wide">Fra lager (<?= count($opts) ?> ledige <?= h(mb_strtolower($old['type'])) ?>) <?= select('new_id', $opts, $f['new_id'], $opts ? 'Velg enhet fra lager' : 'Ingen på lager – skriv serienummer under') ?></label>
    <label>… eller skann / skriv serienummer <input name="new_serial" value="<?= h($f['new_serial']) ?>" maxlength="64" class="mono" placeholder="Brukes om den ikke er valgt over"></label>
    <label>MAC (hvis ny i systemet) <input name="new_mac" value="<?= h($f['new_mac']) ?>" maxlength="20" class="mono"></label>
    <label>Modell (hvis ny i systemet) <?= select('new_model_id', model_options(), $f['new_model_id']) ?></label>
    <label>Dato byttet <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
  </div>
  <h3>Gammel enhet (<?= h($old['serial']) ?>)</h3>
  <div class="grid">
    <?php return_fields($f); ?>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Bytt enhet</button><a class="btn" href="<?= h(url('enhet', ['id' => $id])) ?>">Avbryt</a></div>
</form>
<?php page_foot();
