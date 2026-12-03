<?php
// Ny avtale / rediger avtale
$id = (int)get('id');
$k = $id ? q1('SELECT * FROM contracts WHERE id = ?', [$id]) : null;
if ($id && !$k) { http_response_code(404); exit(t('Fant ikke avtalen.')); }
$cid = $k ? (int)$k['customer_id'] : (int)get('kunde');
$c = q1('SELECT * FROM customers WHERE id = ?', [$cid]);
if (!$c) { http_response_code(404); exit(t('Fant ikke kunden.')); }

$f = $k ?? ['name' => t('NaaS-avtale'), 'start_date' => today(), 'months' => 36, 'notice_months' => 3, 'end_date' => '', 'notes' => ''];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('slett') === '1' && $k && can('admin')) {
        exec_sql('DELETE FROM contracts WHERE id = ?', [$id]);
        audit('slett', 'avtale', $id, 'Slettet avtale for ' . $c['number'], $k, null);
        flash(t('Avtalen er slettet.'));
        redirect(url('kunde', ['id' => $cid]));
    }
    foreach (['name', 'start_date', 'end_date', 'notes'] as $x) $f[$x] = post($x);
    $f['months'] = (int)post('months'); $f['notice_months'] = (int)post('notice_months');
    if ($f['name'] === '') $err = t('Navn mangler.');
    elseif (!valid_date($f['start_date'])) $err = t('Ugyldig startdato.');
    elseif ($f['end_date'] !== '' && (!valid_date($f['end_date']) || $f['end_date'] < $f['start_date'])) $err = t('Ugyldig sluttdato.');
    elseif ($f['months'] < 0 || $f['months'] > 240 || $f['notice_months'] < 0 || $f['notice_months'] > 36) $err = t('Ugyldig antall måneder.');
    if (!$err) {
        $vals = [$f['name'], $f['start_date'], $f['months'], $f['notice_months'], $f['end_date'] ?: null, $f['notes']];
        if ($k) {
            exec_sql('UPDATE contracts SET name=?, start_date=?, months=?, notice_months=?, end_date=?, notes=? WHERE id=?', [...$vals, $id]);
            audit('endre', 'avtale', $id, 'Endret avtale for ' . $c['number'], $k, $f);
        } else {
            exec_sql('INSERT INTO contracts(name, start_date, months, notice_months, end_date, notes, customer_id) VALUES(?,?,?,?,?,?,?)', [...$vals, $cid]);
            audit('opprett', 'avtale', (int)db()->lastInsertId(), 'Ny avtale for ' . $c['number'], null, $f);
        }
        flash(t('Avtalen er lagret.'));
        redirect(url('kunde', ['id' => $cid]));
    }
}
page_head($k ? t('Rediger avtale') : t('Ny avtale'), 'kunder');
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>"><?= t('Kunder') ?></a> / <a href="<?= h(url('kunde', ['id' => $cid])) ?>"><?= h($c['number'] . ' ' . $c['name']) ?></a></div>
<form class="card" method="post" action="<?= h(url('avtale_rediger', $k ? ['id' => $id] : ['kunde' => $cid])) ?>">
  <h2><?= $k ? t('Rediger avtale') : t('Ny avtale') ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label><?= t('Navn') ?> <input name="name" value="<?= h($f['name']) ?>" required></label>
    <label><?= t('Startdato') ?> <input type="date" name="start_date" value="<?= h($f['start_date']) ?>" required></label>
    <label><?= t('Bindingstid (måneder)') ?> <input type="number" name="months" min="0" max="240" value="<?= (int)$f['months'] ?>"></label>
    <label><?= t('Oppsigelsestid (måneder)') ?> <input type="number" name="notice_months" min="0" max="36" value="<?= (int)$f['notice_months'] ?>"></label>
    <label><?= t('Avsluttet dato (tom = løpende)') ?> <input type="date" name="end_date" value="<?= h($f['end_date'] ?? '') ?>"></label>
    <label class="wide"><?= t('Notat') ?> <textarea name="notes" rows="2"><?= h($f['notes']) ?></textarea></label>
  </div>
  <div class="form-actions">
    <button class="primary" type="submit"><?= t('Lagre') ?></button>
    <a class="btn" href="<?= h(url('kunde', ['id' => $cid])) ?>"><?= t('Avbryt') ?></a>
  </div>
</form>
<?php if ($k && can('admin')): ?>
<form class="card danger-zone" method="post" action="<?= h(url('avtale_rediger', ['id' => $id])) ?>" data-confirm="<?= h(t('Slette avtalen?')) ?>">
  <?= csrf_field() ?><input type="hidden" name="slett" value="1">
  <button class="danger" type="submit"><?= t('Slett avtale') ?></button>
</form>
<?php endif; ?>
<?php page_foot();
