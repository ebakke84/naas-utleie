<?php
// Brukere og roller
$me = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    $old = $id ? q1('SELECT * FROM users WHERE id = ?', [$id]) : null;
    $f = ['name' => post('name'), 'email' => strtolower(post('email')), 'role' => post('role'), 'active' => post('active', '1') === '1' ? 1 : 0];
    $pw = (string)($_POST['password'] ?? '');
    $err = '';
    if ($id && !$old) $err = 'Fant ikke brukeren.';
    elseif ($f['name'] === '') $err = 'Navn mangler.';
    elseif (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $err = 'Ugyldig e-post.';
    elseif (!isset(ROLES[$f['role']])) $err = 'Velg rolle.';
    elseif (qv('SELECT id FROM users WHERE email = ? AND id != ?', [$f['email'], $id])) $err = 'E-posten er allerede i bruk.';
    elseif (!$old && strlen($pw) < 12) $err = 'Passord må ha minst 12 tegn.';
    elseif ($old && $pw !== '' && strlen($pw) < 12) $err = 'Passord må ha minst 12 tegn.';
    elseif ($old && (int)$old['id'] === (int)$me['id'] && ($f['role'] !== 'admin' || !$f['active'])) $err = 'Du kan ikke fjerne din egen admin-tilgang.';
    if ($err) { flash($err, 'err'); redirect(url('brukere', $id ? ['id' => $id] : [])); }
    if ($old) {
        exec_sql('UPDATE users SET name=?, email=?, role=?, active=? WHERE id=?', [$f['name'], $f['email'], $f['role'], $f['active'], $id]);
        if ($pw !== '') exec_sql('UPDATE users SET pw_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
        audit('endre', 'bruker', $id, 'Endret bruker ' . $f['email'] . ($pw !== '' ? ' (nytt passord)' : ''), $old, $f);
    } else {
        exec_sql('INSERT INTO users(name, email, role, active, pw_hash) VALUES(?,?,?,?,?)', [$f['name'], $f['email'], $f['role'], $f['active'], password_hash($pw, PASSWORD_DEFAULT)]);
        audit('opprett', 'bruker', (int)db()->lastInsertId(), 'Ny bruker ' . $f['email'] . ' (' . ROLES[$f['role']] . ')', null, $f);
    }
    flash('Brukeren er lagret.');
    redirect(url('brukere'));
}
$users = q('SELECT * FROM users ORDER BY active DESC, name');
$edit = (int)get('id');
$u = $edit ? (array_values(array_filter($users, fn($x) => (int)$x['id'] === $edit))[0] ?? null) : null;
$u = $u ?? ['id' => 0, 'name' => '', 'email' => '', 'role' => 'tekniker', 'active' => 1];
page_head('Brukere', 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>">Admin</a> / Brukere</div>
<div class="card">
  <h2>Brukere</h2>
  <table class="list admin"><thead><tr><th>Navn</th><th>E-post</th><th>Rolle</th><th>Sist innlogget</th><th></th></tr></thead><tbody>
<?php foreach ($users as $x): ?>
  <tr class="<?= $x['active'] ? '' : 'inactive' ?>">
    <td><?= h($x['name']) ?><?= $x['active'] ? '' : ' <span class="tag">Deaktivert</span>' ?></td>
    <td><?= h($x['email']) ?></td>
    <td><?= h(ROLES[$x['role']] ?? $x['role']) ?></td>
    <td class="nowrap muted"><?= h(fmt_dt($x['last_login'])) ?: 'Aldri' ?></td>
    <td class="r"><a class="btn small" href="<?= h(url('brukere', ['id' => $x['id']])) ?>#skjema">Rediger</a></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
  <p class="small muted">Admin: alt. Tekniker: registrere, flytte og redigere kunder, siter og utstyr. Lesetilgang: se, søke og eksportere.</p>
</div>
<form class="card" id="skjema" method="post" action="<?= h(url('brukere')) ?>">
  <h2><?= $u['id'] ? 'Rediger bruker' : 'Ny bruker' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
  <div class="grid">
    <label>Navn <input name="name" value="<?= h($u['name']) ?>" required></label>
    <label>E-post (brukes som brukernavn) <input type="email" name="email" value="<?= h($u['email']) ?>" required></label>
    <label>Rolle <?= select('role', ROLES, $u['role']) ?></label>
    <label>Status <?= select('active', ['1' => 'Aktiv', '0' => 'Deaktivert'], (string)$u['active']) ?></label>
    <label><?= $u['id'] ? 'Nytt passord (tom = uendret)' : 'Passord (minst 12 tegn)' ?> <input type="password" name="password" minlength="12" autocomplete="new-password" <?= $u['id'] ? '' : 'required' ?>></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Lagre</button><?php if ($u['id']): ?><a class="btn" href="<?= h(url('brukere')) ?>">Avbryt</a><?php endif; ?></div>
</form>
<?php page_foot();
