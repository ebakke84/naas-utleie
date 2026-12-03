<?php
// Rediger en enhet (ikke plassering – det gjøres med Flytt)
$id = (int)get('id');
$d = q1('SELECT * FROM devices WHERE id = ?', [$id]);
if (!$d) { http_response_code(404); exit(t('Fant ikke enheten.')); }
$f = $d; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['model_id', 'serial', 'mac', 'asset_tag', 'purchased_on', 'warranty_until', 'notes'] as $k) $f[$k] = post($k);
    $err = device_validate($f);
    if (!$err && qv('SELECT id FROM devices WHERE serial = ? AND id != ?', [$f['serial'], $id])) $err = t('Serienummeret %s finnes allerede.', $f['serial']);
    if (!$err) {
        exec_sql('UPDATE devices SET model_id=?, serial=?, mac=?, asset_tag=?, purchased_on=?, warranty_until=?, notes=? WHERE id=?',
            [$f['model_id'], $f['serial'], $f['mac'], $f['asset_tag'], $f['purchased_on'] ?: null, $f['warranty_until'] ?: null, $f['notes'], $id]);
        audit('endre', 'enhet', $id, 'Endret ' . $f['serial'], $d, $f);
        flash(t('Enheten er lagret.'));
        redirect(url('enhet', ['id' => $id]));
    }
}
page_head(t('Rediger %s', $d['serial']), 'utstyr');
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>"><?= t('Utstyr') ?></a> / <a href="<?= h(url('enhet', ['id' => $id])) ?>"><?= h($d['serial']) ?></a></div>
<form class="card" method="post" action="<?= h(url('enhet_rediger', ['id' => $id])) ?>">
  <h2><?= t('Rediger enhet') ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide"><?= t('Modell') ?> <?= select('model_id', model_options(false), $f['model_id'], t('Velg modell'), 'required') ?></label>
    <label><?= t('Serienummer') ?> <input name="serial" value="<?= h($f['serial']) ?>" required></label>
    <label>MAC <input name="mac" value="<?= h($f['mac']) ?>" placeholder="aa:bb:cc:dd:ee:ff"></label>
    <label><?= t('Inventarnr') ?> <input name="asset_tag" value="<?= h($f['asset_tag']) ?>"></label>
    <label><?= t('Innkjøpt') ?> <input type="date" name="purchased_on" value="<?= h($f['purchased_on'] ?? '') ?>"></label>
    <label><?= t('Garanti til') ?> <input type="date" name="warranty_until" value="<?= h($f['warranty_until'] ?? '') ?>"></label>
    <label class="wide"><?= t('Notat') ?> <textarea name="notes" rows="3"><?= h($f['notes']) ?></textarea></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button><a class="btn" href="<?= h(url('enhet', ['id' => $id])) ?>"><?= t('Avbryt') ?></a></div>
</form>
<?php page_foot();
