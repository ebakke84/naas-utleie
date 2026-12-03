<?php
// Ny site / rediger site
$id = (int)get('id');
$s = $id ? q1('SELECT * FROM sites WHERE id = ?', [$id]) : null;
if ($id && !$s) { http_response_code(404); exit('Fant ikke siten.'); }
$cid = $s ? (int)$s['customer_id'] : (int)get('kunde');
$c = q1('SELECT * FROM customers WHERE id = ?', [$cid]);
if (!$c) { http_response_code(404); exit('Fant ikke kunden.'); }

$f = $s ?? ['name' => '', 'address' => '', 'postal_code' => '', 'city' => '', 'contact_name' => '', 'contact_phone' => '', 'notes' => '', 'active' => 1];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['name', 'address', 'postal_code', 'city', 'contact_name', 'contact_phone', 'notes'] as $k) $f[$k] = post($k);
    $f['active'] = post('active') === '0' ? 0 : 1;
    if ($f['name'] === '') $err = 'Navn mangler.';
    elseif ($f['postal_code'] !== '' && !preg_match('/^\d{4}$/', $f['postal_code'])) $err = 'Postnummer må være 4 siffer.';
    elseif (qv('SELECT id FROM sites WHERE customer_id = ? AND name = ? COLLATE NOCASE AND id != ?', [$cid, $f['name'], $id])) $err = 'Kunden har allerede en site med dette navnet.';
    elseif ($s && !$f['active'] && $s['active'] && qv("SELECT COUNT(*) FROM devices WHERE site_id = ? AND status = 'utplassert'", [$id])) $err = 'Siten har fortsatt utstyr. Flytt eller hent det inn først.';
    elseif (!$s && $c['status'] !== 'aktiv') $err = 'Kunden er avsluttet.';
    if (!$err) {
        $vals = [$f['name'], $f['address'], $f['postal_code'], $f['city'], $f['contact_name'], $f['contact_phone'], $f['notes'], $f['active']];
        if ($s) {
            exec_sql('UPDATE sites SET name=?, address=?, postal_code=?, city=?, contact_name=?, contact_phone=?, notes=?, active=? WHERE id=?', [...$vals, $id]);
            audit('endre', 'site', $id, 'Endret site ' . $c['number'] . ' / ' . $f['name'], $s, $f);
        } else {
            exec_sql('INSERT INTO sites(name, address, postal_code, city, contact_name, contact_phone, notes, active, customer_id) VALUES(?,?,?,?,?,?,?,?,?)', [...$vals, $cid]);
            $id = (int)db()->lastInsertId();
            audit('opprett', 'site', $id, 'Ny site ' . $c['number'] . ' / ' . $f['name'], null, $f);
        }
        flash('Siten er lagret.');
        redirect(url('site', ['id' => $id]));
    }
}
page_head($s ? 'Rediger site' : 'Ny site', 'kunder');
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>">Kunder</a> / <a href="<?= h(url('kunde', ['id' => $cid])) ?>"><?= h($c['number'] . ' ' . $c['name']) ?></a><?php if ($s): ?> / <a href="<?= h(url('site', ['id' => $id])) ?>"><?= h($s['name']) ?></a><?php endif; ?></div>
<form class="card" method="post" action="<?= h(url('site_rediger', $s ? ['id' => $id] : ['kunde' => $cid])) ?>">
  <h2><?= $s ? 'Rediger site' : 'Ny site for ' . h($c['name']) ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label class="wide">Navn (f.eks. «Hovedkontor» eller «Lager Drammen») <input name="name" value="<?= h($f['name']) ?>" required></label>
    <label class="wide">Adresse <input name="address" value="<?= h($f['address']) ?>"></label>
    <label>Postnr <input name="postal_code" value="<?= h($f['postal_code']) ?>" inputmode="numeric" maxlength="4"></label>
    <label>Sted <input name="city" value="<?= h($f['city']) ?>"></label>
    <label>Kontaktperson på site <input name="contact_name" value="<?= h($f['contact_name']) ?>"></label>
    <label>Telefon <input name="contact_phone" value="<?= h($f['contact_phone']) ?>"></label>
    <?php if ($s): ?><label>Status <?= select('active', ['1' => 'Aktiv', '0' => 'Avsluttet'], (string)$f['active']) ?></label><?php endif; ?>
    <label class="wide">Notat (tilgang, rack, nøkkel …) <textarea name="notes" rows="3"><?= h($f['notes']) ?></textarea></label>
  </div>
  <div class="form-actions">
    <button class="primary" type="submit">Lagre</button>
    <a class="btn" href="<?= h($s ? url('site', ['id' => $id]) : url('kunde', ['id' => $cid])) ?>">Avbryt</a>
  </div>
</form>
<?php page_foot();
