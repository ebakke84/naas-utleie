<?php
// Rediger en enhet (ikke plassering – det gjøres med Flytt)
$id = (int)get('id');
$d = q1('SELECT * FROM devices WHERE id = ?', [$id]);
if (!$d) { http_response_code(404); exit('Fant ikke enheten.'); }
$f = $d; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['model_id', 'serial', 'mac', 'asset_tag', 'purchased_on', 'warranty_until', 'notes'] as $k) $f[$k] = post($k);
    $err = device_validate($f);
    if (!$err && qv('SELECT id FROM devices WHERE serial = ? AND id != ?', [$f['serial'], $id])) $err = 'Serienummeret ' . $f['serial'] . ' finnes allerede.';
    if (!$err) {
        exec_sql('UPDATE devices SET model_id=?, serial=?, mac=?, asset_tag=?, purchased_on=?, warranty_until=?, notes=? WHERE id=?',
            [$f['model_id'], $f['serial'], $f['mac'], $f['asset_tag'], $f['purchased_on'] ?: null, $f['warranty_until'] ?: null, $f['notes'], $id]);
        audit('endre', 'enhet', $id, 'Endret ' . $f['serial'], $d, $f);
        flash('Enheten er lagret.');
        redirect(url('enhet', ['id' => $id]));
    }
}
page_head('Rediger ' . $d['serial'], 'utstyr');
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>">Utstyr</a> / <a href="<?= h(url('enhet', ['id' => $id])) ?>"><?= h($d['serial']) ?></a></div>
<form class="card" method="post" action="<?= h(url('enhet_rediger', ['id' => $id])) ?>">
  <h2>Rediger enhet</h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide">Modell <?= select('model_id', model_options(false), $f['model_id'], 'Velg modell', 'required') ?></label>
    <label>Serienummer <input name="serial" value="<?= h($f['serial']) ?>" required></label>
    <label>MAC <input name="mac" value="<?= h($f['mac']) ?>" placeholder="aa:bb:cc:dd:ee:ff"></label>
    <label>Inventarnr <input name="asset_tag" value="<?= h($f['asset_tag']) ?>"></label>
    <label>Innkjøpt <input type="date" name="purchased_on" value="<?= h($f['purchased_on'] ?? '') ?>"></label>
    <label>Garanti til <input type="date" name="warranty_until" value="<?= h($f['warranty_until'] ?? '') ?>"></label>
    <label class="wide">Notat <textarea name="notes" rows="3"><?= h($f['notes']) ?></textarea></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Lagre</button><a class="btn" href="<?= h(url('enhet', ['id' => $id])) ?>">Avbryt</a></div>
</form>
<?php page_foot();
