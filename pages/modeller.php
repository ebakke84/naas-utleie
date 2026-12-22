<?php
// Utstyrstyper og modeller
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('a');
    if ($a === 'ny_type') {
        $name = post('name');
        if ($name === '') flash(t('Navn mangler.'), 'err');
        elseif (qv('SELECT id FROM device_types WHERE name = ? COLLATE NOCASE', [$name])) flash(t('Typen finnes allerede.'), 'err');
        else {
            exec_sql('INSERT INTO device_types(name, sort) VALUES(?, ?)', [$name, (int)qv('SELECT COALESCE(MAX(sort), 0) + 10 FROM device_types')]);
            audit('opprett', 'type', (int)db()->lastInsertId(), 'Ny utstyrstype ' . $name);
            flash(t('Typen er lagt til.'));
        }
    } elseif ($a === 'slett_modell') {
        // Bare modeller som ikke er brukt på noen enhet kan slettes (f.eks. feilskrevne modeller lagt til ved registrering)
        $old = q1('SELECT * FROM models WHERE id = ?', [(int)post('id')]);
        if (!$old) flash(t('Fant ikke modellen.'), 'err');
        elseif (qv('SELECT (SELECT COUNT(*) FROM devices WHERE model_id = ?) + (SELECT COUNT(*) FROM contract_additions WHERE model_id = ?)', [$old['id'], $old['id']])) flash(t('Modellen er brukt på enheter eller tillegg og kan ikke slettes. Sett den som inaktiv i stedet.'), 'err');
        else {
            exec_sql('DELETE FROM models WHERE id = ?', [$old['id']]);
            audit('slett', 'modell', (int)$old['id'], 'Slettet modell ' . trim($old['vendor'] . ' ' . $old['name']), $old, null);
            flash(t('Modellen %s er slettet.', trim($old['vendor'] . ' ' . $old['name'])));
        }
    } elseif ($a === 'lagre_modell') {
        $id = (int)post('id');
        $old = $id ? q1('SELECT * FROM models WHERE id = ?', [$id]) : null;
        $f = ['type_id' => (int)post('type_id'), 'vendor' => post('vendor'), 'name' => post('name'), 'sku' => post('sku'),
              'monthly_price' => num_or_null(post('monthly_price')), 'active' => post('active', '1') === '1' ? 1 : 0];
        if ($id && !$old) flash(t('Fant ikke modellen.'), 'err');
        elseif (!q1('SELECT id FROM device_types WHERE id = ?', [$f['type_id']])) flash(t('Velg type.'), 'err');
        elseif ($f['name'] === '') flash(t('Modellnavn mangler.'), 'err');
        elseif ($f['monthly_price'] !== null && $f['monthly_price'] < 0) flash(t('Ugyldig pris.'), 'err');
        elseif (qv('SELECT id FROM models WHERE vendor = ? COLLATE NOCASE AND name = ? COLLATE NOCASE AND id != ?', [$f['vendor'], $f['name'], $id])) flash(t('Modellen finnes allerede.'), 'err');
        else {
            $vals = [$f['type_id'], $f['vendor'], $f['name'], $f['sku'], $f['monthly_price'], $f['active']];
            if ($old) {
                exec_sql('UPDATE models SET type_id=?, vendor=?, name=?, sku=?, monthly_price=?, active=? WHERE id=?', [...$vals, $id]);
                audit('endre', 'modell', $id, 'Endret modell ' . $f['vendor'] . ' ' . $f['name'], $old, $f);
            } else {
                exec_sql('INSERT INTO models(type_id, vendor, name, sku, monthly_price, active) VALUES(?,?,?,?,?,?)', $vals);
                audit('opprett', 'modell', (int)db()->lastInsertId(), 'Ny modell ' . $f['vendor'] . ' ' . $f['name'], null, $f);
            }
            flash(t('Modellen er lagret.'));
        }
    }
    redirect(url('modeller'));
}
$types = [];
foreach (q('SELECT id, name FROM device_types ORDER BY sort, name') as $t) $types[$t['id']] = t($t['name']);
$models = q('SELECT m.*, t.name AS type, (SELECT COUNT(*) FROM devices d WHERE d.model_id = m.id) AS n
    FROM models m JOIN device_types t ON t.id = m.type_id ORDER BY t.sort, m.vendor, m.name');
$edit = (int)get('id');
page_head(t('Modeller'), 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>"><?= t('Admin') ?></a> / <?= t('Modeller') ?></div>
<div class="card">
  <h2><?= t('Modeller') ?></h2>
<?php if (!$models): ?><p class="empty"><?= t('Ingen modeller ennå. Legg til den første under.') ?></p><?php else: ?>
  <div class="scroll"><table class="list admin"><thead><tr><th><?= t('Type') ?></th><th><?= t('Produsent') ?></th><th><?= t('Modell') ?></th><th>SKU</th><th class="r"><?= t('Pris/mnd') ?></th><th class="r"><?= t('Enheter') ?></th><th></th></tr></thead><tbody>
<?php foreach ($models as $m): ?>
  <tr class="<?= $m['active'] ? '' : 'inactive' ?>">
    <td><?= h(t($m['type'])) ?></td><td><?= h($m['vendor']) ?></td>
    <td><?= h($m['name']) ?><?= $m['active'] ? '' : ' <span class="tag">' . h(t('Inaktiv')) . '</span>' ?></td>
    <td class="mono muted"><?= h($m['sku']) ?></td>
    <td class="r"><?= h(fmt_price($m['monthly_price'] !== null ? (float)$m['monthly_price'] : null)) ?></td>
    <td class="r"><a href="<?= h(url('utstyr', ['modell' => $m['id']])) ?>"><?= (int)$m['n'] ?></a></td>
    <td class="r nowrap"><a class="btn small" href="<?= h(url('modeller', ['id' => $m['id']])) ?>#skjema"><?= t('Rediger') ?></a>
      <?php if (!(int)$m['n']): ?><form class="inline" method="post" action="<?= h(url('modeller')) ?>" data-confirm="<?= h(t('Slette modellen %s?', trim($m['vendor'] . ' ' . $m['name']))) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="slett_modell"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="small danger" type="submit"><?= t('Slett') ?></button></form><?php endif; ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<?php $m = $edit ? (array_values(array_filter($models, fn($x) => (int)$x['id'] === $edit))[0] ?? null) : null;
      $m = $m ?? ['id' => 0, 'type_id' => '', 'vendor' => '', 'name' => '', 'sku' => '', 'monthly_price' => null, 'active' => 1]; ?>
<form class="card" id="skjema" method="post" action="<?= h(url('modeller')) ?>">
  <h2><?= $m['id'] ? t('Rediger modell') : t('Ny modell') ?></h2>
  <?= csrf_field() ?><input type="hidden" name="a" value="lagre_modell"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
  <div class="grid">
    <label><?= t('Type') ?> <?= select('type_id', $types, $m['type_id'], t('Velg type'), 'required') ?></label>
    <label><?= t('Produsent') ?> <input name="vendor" value="<?= h($m['vendor']) ?>" placeholder="<?= h(t('Ubiquiti, Fortinet …')) ?>"></label>
    <label><?= t('Modell') ?> <input name="name" value="<?= h($m['name']) ?>" placeholder="USW-Pro-Max-24-PoE" required></label>
    <label><?= t('SKU / varenr') ?> <input name="sku" value="<?= h($m['sku']) ?>"></label>
    <label><?= t('Pris per måned (kr)') ?> <input name="monthly_price" value="<?= h($m['monthly_price'] === null ? '' : str_replace('.', ',', (string)(float)$m['monthly_price'])) ?>" inputmode="decimal"></label>
    <label><?= t('Status') ?> <?= select('active', tl(['1' => 'Aktiv', '0' => 'Inaktiv (skjules ved registrering)']), (string)$m['active']) ?></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button><?php if ($m['id']): ?><a class="btn" href="<?= h(url('modeller')) ?>"><?= t('Avbryt') ?></a><?php endif; ?></div>
</form>
<form class="card" method="post" action="<?= h(url('modeller')) ?>">
  <h2><?= t('Utstyrstyper') ?></h2>
  <p class="muted"><?= h(implode(', ', $types)) ?></p>
  <?= csrf_field() ?><input type="hidden" name="a" value="ny_type">
  <div class="row"><input name="name" placeholder="<?= h(t('Ny type, f.eks. Router eller UPS')) ?>" required><button type="submit"><?= t('Legg til') ?></button></div>
</form>
<?php page_foot();
