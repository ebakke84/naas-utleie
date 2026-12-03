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
    if (!$items) $err = t('Skriv inn minst ett serienummer.');
    elseif (count($items) > 500) $err = t('Maks 500 enheter om gangen.');
    elseif (!valid_date($f['date'])) $err = t('Ugyldig dato.');
    elseif ($f['site_id'] !== '' && !isset($sites[$f['site_id']])) $err = t('Ugyldig site.');
    elseif (count(array_unique(array_map('strtoupper', array_column($items, 'serial')))) !== count($items)) $err = t('Samme serienummer står flere ganger.');
    if (!$err) {
        $db = db();
        $db->beginTransaction();
        $ids = [];
        foreach ($items as $it) {
            $row = ['model_id' => $f['model_id'], 'serial' => $it['serial'], 'mac' => $it['mac'], 'asset_tag' => '',
                'purchased_on' => $f['purchased_on'], 'warranty_until' => $f['warranty_until'], 'notes' => $f['notes']];
            [$newId, $e] = device_create($row, $f['date']);
            if (!$e && $f['site_id'] !== '') $e = device_place($newId, 'utplassert', (int)$f['site_id'], $f['date'], t('Ny enhet'));
            if ($e) { $err = t('Linje %1$d (%2$s): %3$s', $it['line'], $it['serial'], $e); break; }
            $ids[] = $newId;
        }
        if ($err) { $db->rollBack(); }
        else {
            $db->commit();
            flash(count($ids) === 1 ? t('Enheten er registrert.') : t('%d enheter er registrert.', count($ids)));
            if ($f['site_id'] !== '') redirect(url('site', ['id' => $f['site_id']]));
            redirect(count($ids) === 1 ? url('enhet', ['id' => $ids[0]]) : url('lager'));
        }
    }
}
page_head(t('Registrer utstyr'), 'utstyr');
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>"><?= t('Utstyr') ?></a> / <?= t('Registrer') ?></div>
<?php if (!$models): ?>
<div class="flash warn"><?= t('Det finnes ingen modeller ennå.') ?> <?= can('admin') ? a(url('modeller'), t('Legg til modeller under Admin')) . '.' : h(t('Be en admin legge dem til.')) ?></div>
<?php else: ?>
<form class="card" method="post" action="<?= h(url('enhet_ny')) ?>">
  <h2><?= t('Registrer utstyr') ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide"><?= t('Modell') ?> <?= select('model_id', $models, $f['model_id'], t('Velg modell'), 'required') ?></label>
    <label class="wide"><?= t('Serienummer, ett per linje. MAC kan stå bak, f.eks. «FGT40FTK2209ABCD 04:d5:90:12:34:56». Lim gjerne inn rett fra pakkseddel eller skanner.') ?>
      <textarea name="lines" rows="6" class="mono" required><?= h($f['lines']) ?></textarea></label>
    <label><?= t('Innkjøpt') ?> <input type="date" name="purchased_on" value="<?= h($f['purchased_on']) ?>"></label>
    <label><?= t('Garanti til') ?> <input type="date" name="warranty_until" value="<?= h($f['warranty_until']) ?>"></label>
    <label class="wide"><?= t('Notat') ?> <input name="notes" value="<?= h($f['notes']) ?>"></label>
    <label class="wide"><?= t('Plasser rett ut på site (tom = legges på lager)') ?> <?= select('site_id', $sites, $f['site_id'], t('Legg på lager')) ?></label>
    <label><?= t('Dato') ?> <input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Registrer') ?></button><a class="btn" href="<?= h(url('utstyr')) ?>"><?= t('Avbryt') ?></a></div>
</form>
<?php endif; ?>
<?php page_foot();
