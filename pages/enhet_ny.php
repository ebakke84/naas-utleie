<?php
// Registrer ett eller flere nye enheter av samme modell, valgfritt rett ut på en site
$models = model_options();
$sites = site_options();
$f = ['model_id' => get('modell'), 'lines' => '', 'purchased_on' => '', 'warranty_until' => '', 'notes' => '', 'site_id' => get('site'), 'date' => today()];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($f) as $k) $f[$k] = post($k);
    // Én enhet per linje: «SERIENUMMER» eller «SERIENUMMER MAC» (mellomrom, komma, semikolon eller tab)
    $items = [];
    foreach (preg_split('/\R/', $f['lines']) as $n => $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = preg_split('/[\s,;]+/', $line);
        $items[] = ['line' => $n + 1, 'serial' => $parts[0], 'mac' => $parts[1] ?? ''];
    }
    if (!$items) $err = 'Skriv inn minst ett serienummer.';
    elseif (count($items) > 500) $err = 'Maks 500 enheter om gangen.';
    elseif (!valid_date($f['date'])) $err = 'Ugyldig dato.';
    elseif ($f['site_id'] !== '' && !isset($sites[$f['site_id']])) $err = 'Ugyldig site.';
    elseif (count(array_unique(array_map('strtoupper', array_column($items, 'serial')))) !== count($items)) $err = 'Samme serienummer står flere ganger.';
    if (!$err) {
        $db = db();
        $db->beginTransaction();
        $ids = [];
        foreach ($items as $it) {
            $row = ['model_id' => $f['model_id'], 'serial' => $it['serial'], 'mac' => $it['mac'], 'asset_tag' => '',
                'purchased_on' => $f['purchased_on'], 'warranty_until' => $f['warranty_until'], 'notes' => $f['notes']];
            [$newId, $e] = device_create($row, $f['date']);
            if (!$e && $f['site_id'] !== '') $e = device_place($newId, 'utplassert', (int)$f['site_id'], $f['date'], 'Ny enhet');
            if ($e) { $err = 'Linje ' . $it['line'] . ' (' . $it['serial'] . '): ' . $e; break; }
            $ids[] = $newId;
        }
        if ($err) { $db->rollBack(); }
        else {
            $db->commit();
            flash(count($ids) === 1 ? 'Enheten er registrert.' : count($ids) . ' enheter er registrert.');
            if ($f['site_id'] !== '') redirect(url('site', ['id' => $f['site_id']]));
            redirect(count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('lager'));
        }
    }
}
page_head('Registrer utstyr', 'utstyr');
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>">Utstyr</a> / Registrer</div>
<?php if (!$models): ?>
<div class="flash warn">Det finnes ingen modeller ennå. <?php if (can('admin')): ?><a href="<?= h(url('modeller')) ?>">Legg til modeller under Admin</a>.<?php else: ?>Be en admin legge dem til.<?php endif; ?></div>
<?php else: ?>
<form class="card" method="post" action="<?= h(url('enhet_ny')) ?>">
  <h2>Registrer utstyr</h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide">Modell <?= select('model_id', $models, $f['model_id'], 'Velg modell', 'required') ?></label>
    <label class="wide">Serienummer, ett per linje. MAC kan stå bak, f.eks. «FGT40FTK2209ABCD 04:d5:90:12:34:56». Lim gjerne inn rett fra pakkseddel eller skanner.
      <textarea name="lines" rows="6" class="mono" required><?= h($f['lines']) ?></textarea></label>
    <label>Innkjøpt <input type="date" name="purchased_on" value="<?= h($f['purchased_on']) ?>"></label>
    <label>Garanti til <input type="date" name="warranty_until" value="<?= h($f['warranty_until']) ?>"></label>
    <label class="wide">Notat <input name="notes" value="<?= h($f['notes']) ?>"></label>
    <label class="wide">Plasser rett ut på site (tom = legges på lager) <?= select('site_id', $sites, $f['site_id'], 'Legg på lager') ?></label>
    <label>Dato <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Registrer</button><a class="btn" href="<?= h(url('utstyr')) ?>">Avbryt</a></div>
</form>
<?php endif; ?>
<?php page_foot();
