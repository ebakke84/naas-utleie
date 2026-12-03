<?php
// Ny kunde / rediger kunde
$id = (int)get('id');
$c = $id ? q1('SELECT * FROM customers WHERE id = ?', [$id]) : null;
if ($id && !$c) { http_response_code(404); exit('Fant ikke kunden.'); }

function next_customer_number(): string {
    $max = (int)qv('SELECT MAX(CAST(number AS INTEGER)) FROM customers');
    $start = (int)setting('customer_start', '100001');
    return str_pad((string)max($max + 1, $start), 6, '0', STR_PAD_LEFT);
}

$f = $c ?? ['number' => next_customer_number(), 'name' => '', 'org_nr' => '', 'contact_name' => '', 'email' => '', 'phone' => '', 'status' => 'aktiv', 'notes' => ''];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['number', 'name', 'org_nr', 'contact_name', 'email', 'phone', 'notes'] as $k) $f[$k] = post($k);
    $f['org_nr'] = preg_replace('/\s+/', '', $f['org_nr']);
    $f['status'] = post('status') === 'avsluttet' ? 'avsluttet' : 'aktiv';
    if (!preg_match('/^\d{6}$/', $f['number'])) $err = 'Kundenummer må være nøyaktig 6 siffer.';
    elseif ($f['name'] === '') $err = 'Navn mangler.';
    elseif ($f['org_nr'] !== '' && !preg_match('/^\d{9}$/', $f['org_nr'])) $err = 'Org.nr må være 9 siffer.';
    elseif ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $err = 'Ugyldig e-post.';
    elseif (qv('SELECT id FROM customers WHERE number = ? AND id != ?', [$f['number'], $id])) $err = 'Kundenummer ' . $f['number'] . ' er allerede i bruk.';
    elseif ($c && $f['status'] === 'avsluttet' && $c['status'] === 'aktiv'
        && qv("SELECT COUNT(*) FROM devices d JOIN sites s ON s.id = d.site_id WHERE s.customer_id = ? AND d.status = 'utplassert'", [$id])) {
        $err = 'Kunden har fortsatt utplassert utstyr. Hent inn eller flytt det først.';
    }
    if (!$err) {
        $vals = [$f['number'], $f['name'], $f['org_nr'], $f['contact_name'], $f['email'], $f['phone'], $f['status'], $f['notes']];
        if ($c) {
            exec_sql('UPDATE customers SET number=?, name=?, org_nr=?, contact_name=?, email=?, phone=?, status=?, notes=? WHERE id=?', [...$vals, $id]);
            audit('endre', 'kunde', $id, 'Endret kunde ' . $f['number'] . ' ' . $f['name'], $c, $f);
            flash('Kunden er lagret.');
        } else {
            exec_sql('INSERT INTO customers(number, name, org_nr, contact_name, email, phone, status, notes) VALUES(?,?,?,?,?,?,?,?)', $vals);
            $id = (int)db()->lastInsertId();
            audit('opprett', 'kunde', $id, 'Ny kunde ' . $f['number'] . ' ' . $f['name'], null, $f);
            flash('Kunden er opprettet. Legg til en site.');
        }
        redirect(url('kunde', ['id' => $id]));
    }
}
page_head($c ? 'Rediger kunde' : 'Ny kunde', 'kunder');
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>">Kunder</a><?php if ($c): ?> / <a href="<?= h(url('kunde', ['id' => $id])) ?>"><?= h($c['number'] . ' ' . $c['name']) ?></a><?php endif; ?></div>
<form class="card" method="post" action="<?= h(url('kunde_rediger', $id ? ['id' => $id] : [])) ?>">
  <h2><?= $c ? 'Rediger kunde' : 'Ny kunde' ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div class="grid">
    <label>Kundenummer (6 siffer) <input name="number" value="<?= h($f['number']) ?>" inputmode="numeric" pattern="\d{6}" maxlength="6" required></label>
    <label class="wide">Navn <input name="name" value="<?= h($f['name']) ?>" required></label>
    <label>Org.nr <input name="org_nr" value="<?= h($f['org_nr']) ?>" inputmode="numeric"></label>
    <label>Kontaktperson <input name="contact_name" value="<?= h($f['contact_name']) ?>"></label>
    <label>E-post <input type="email" name="email" value="<?= h($f['email']) ?>"></label>
    <label>Telefon <input name="phone" value="<?= h($f['phone']) ?>"></label>
    <label>Status <?= select('status', ['aktiv' => 'Aktiv', 'avsluttet' => 'Avsluttet'], $f['status']) ?></label>
    <label class="wide">Notat <textarea name="notes" rows="3"><?= h($f['notes']) ?></textarea></label>
  </div>
  <div class="form-actions">
    <button class="primary" type="submit">Lagre</button>
    <a class="btn" href="<?= h($c ? url('kunde', ['id' => $id]) : url('kunder')) ?>">Avbryt</a>
  </div>
</form>
<?php page_foot();
