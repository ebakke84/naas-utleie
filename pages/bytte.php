<?php
// Bytt en utplassert enhet: ny enhet inn på samme site, gammel går i retur. Begge kobles sammen.
$id = (int)($_REQUEST['id'] ?? 0);
$old = device_get($id);
if (!$old) { http_response_code(404); page_head(t('Fant ikke enheten'), 'utstyr'); echo '<div class="card"><p>' . h(t('Fant ikke enheten.')) . '</p></div>'; page_foot(); exit; }
if ($old['status'] !== 'utplassert') { flash(t('%s er ikke utplassert, og kan ikke byttes.', $old['serial']), 'warn'); redirect(url('enhet', ['id' => $id])); }

// Ledige enheter av samme type på lager, samme modell først
$stock = q(DEVICE_LIST_SQL . " WHERE d.status = 'lager' AND t.id = ? ORDER BY (m.id = ?) DESC, m.name, d.since, d.id", [$old['type_id'], $old['model_id']]);
$opts = [];
foreach ($stock as $s) $opts[$s['id']] = $s['serial'] . ' – ' . trim($s['vendor'] . ' ' . $s['model']) . ($s['mac'] ? ' (' . $s['mac'] . ')' : '');

$f = ['new_id' => '', 'new_serial' => '', 'new_mac' => '', 'new_model' => model_text((int)$old['model_id']), 'new_model_type' => (string)$old['type_id'], 'new_model_vendor' => '', 'date' => today(),
    'reason' => 'defekt', 'condition' => 'defekt', 'to' => 'kontroll', 'rma_number' => '', 'vendor' => '', 'notes' => ''];
$errs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['new_id', 'new_serial', 'new_mac', 'new_model', 'new_model_type', 'new_model_vendor', 'date'] as $k) $f[$k] = post($k);
    $f = return_post() + $f;
    if (!valid_date($f['date'])) $errs[] = t('Ugyldig dato.');
    elseif ($f['date'] > today()) $errs[] = t('Datoen kan ikke være fram i tid.');
    $newSerial = strtoupper($f['new_serial']);
    if (!$errs && $newSerial !== '') {
        // Skannet/skrevet serienummer: bruk enheten om den finnes, ellers registrer den
        $ex = q1('SELECT id, status FROM devices WHERE serial = ?', [$newSerial]);
        if ($ex) $f['new_id'] = (string)$ex['id'];
    }
    if (!$errs && $f['new_id'] === '' && $newSerial === '') $errs[] = t('Velg ny enhet fra lager, eller skriv serienummeret på den nye enheten.');
    if (!$errs) {
        $err = in_tx(function () use (&$f, $id, $newSerial) {
            $newId = (int)$f['new_id'];
            if (!$newId) {
                [$mid, $e] = model_resolve($f['new_model'], $f['new_model_type'], $f['new_model_vendor']);
                if ($e) return $e;
                if (!$mid) return t('Velg modell.');
                $row = ['model_id' => $mid, 'serial' => $newSerial, 'mac' => $f['new_mac'], 'asset_tag' => '', 'purchased_on' => '', 'warranty_until' => '', 'notes' => ''];
                [$newId, $e] = device_create($row, $f['date']);
                if ($e) return $e;
                $f['new_id'] = (string)$newId;
            }
            return device_swap($id, $newId, $f['date'], $f['to'], $f);
        });
        if ($err) $errs[] = $err;
        else {
            $new = device_get((int)$f['new_id']);
            flash(t('%1$s er byttet med %2$s på %3$s. %1$s er lagt i retur.', $old['serial'], $new['serial'], $old['site']));
            redirect(url('site', ['id' => $old['site_id']]));
        }
    }
}

page_head(t('Bytt %s', $old['serial']), 'utstyr', $old['cust_number'] . ' ' . $old['customer'] . ' / ' . $old['site']);
?>
<div class="crumb"><a href="<?= h(url('kunde', ['id' => $old['customer_id']])) ?>"><?= h($old['cust_number'] . ' ' . $old['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $old['site_id']])) ?>"><?= h($old['site']) ?></a> / <a href="<?= h(url('enhet', ['id' => $id])) ?>"><?= h($old['serial']) ?></a> / <?= t('Bytt') ?></div>
<form class="card" method="post" action="<?= h(url('bytte', ['id' => $id])) ?>">
  <h2><?= t('Bytt %s', '<span class="mono">' . h($old['serial']) . '</span>') ?> <span class="muted"><?= h(t($old['type']) . ' – ' . trim($old['vendor'] . ' ' . $old['model'])) ?></span></h2>
  <p class="muted small"><?= h(t('Den nye enheten settes inn på %1$s fra samme dato, og %2$s går i retur. Begge enhetene får en kobling til hverandre i historikken.', $old['site'], $old['serial'])) ?></p>
  <?= csrf_field() ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <h3><?= t('Ny enhet') ?></h3>
  <div class="grid">
    <label class="wide"><?= h(t('Fra lager (%1$d ledige: %2$s)', count($opts), mb_strtolower(t($old['type'])))) ?> <?= select('new_id', $opts, $f['new_id'], $opts ? t('Velg enhet fra lager') : t('Ingen på lager – skriv serienummer under')) ?></label>
    <label><?= t('… eller skann / skriv serienummer') ?> <input name="new_serial" value="<?= h($f['new_serial']) ?>" maxlength="64" class="mono" placeholder="<?= h(t('Brukes om den ikke er valgt over')) ?>"></label>
    <label><?= t('MAC (hvis ny i systemet)') ?> <input name="new_mac" value="<?= h($f['new_mac']) ?>" maxlength="20" class="mono"></label>
    <label><?= t('Modell (hvis ny i systemet)') ?> <?= model_field('new_model', $f['new_model'], $f['new_model_type'], $f['new_model_vendor']) ?></label>
    <label><?= t('Dato byttet') ?> <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
  </div>
  <h3><?= h(t('Gammel enhet (%s)', $old['serial'])) ?></h3>
  <div class="grid">
    <?php return_fields($f); ?>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Bytt enhet') ?></button><a class="btn" href="<?= h(url('enhet', ['id' => $id])) ?>"><?= t('Avbryt') ?></a></div>
</form>
<?php page_foot();
