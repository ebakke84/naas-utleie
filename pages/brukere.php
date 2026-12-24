<?php
// Brukere og roller
$me = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    $old = $id ? q1('SELECT * FROM users WHERE id = ?', [$id]) : null;
    $f = ['name' => post('name'), 'email' => strtolower(post('email')), 'role' => post('role'), 'active' => post('active', '1') === '1' ? 1 : 0];
    $pw = (string)($_POST['password'] ?? '');
    $err = '';
    if ($id && !$old) $err = t('Fant ikke brukeren.');
    elseif ($f['name'] === '') $err = t('Navn mangler.');
    elseif (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $err = t('Ugyldig e-post.');
    elseif (!isset(ROLES[$f['role']])) $err = t('Velg rolle.');
    elseif (qv('SELECT id FROM users WHERE email = ? AND id != ?', [$f['email'], $id])) $err = t('E-posten er allerede i bruk.');
    elseif (!$old && strlen($pw) < 12) $err = t('Passord må ha minst 12 tegn.');
    elseif ($old && $pw !== '' && strlen($pw) < 12) $err = t('Passord må ha minst 12 tegn.');
    elseif ($old && (int)$old['id'] === (int)$me['id'] && ($f['role'] !== 'admin' || !$f['active'])) $err = t('Du kan ikke fjerne din egen admin-tilgang.');
    if ($err) { flash($err, 'err'); redirect(url('brukere', $id ? ['id' => $id] : [])); }
    if ($old) {
        exec_sql('UPDATE users SET name=?, email=?, role=?, active=? WHERE id=?', [$f['name'], $f['email'], $f['role'], $f['active'], $id]);
        if ($pw !== '') {
            exec_sql('UPDATE users SET pw_hash = ? WHERE id = ?', [$hash = password_hash($pw, PASSWORD_DEFAULT), $id]);
            if ($id === (int)$me['id']) session_keep($hash);
        }
        audit('endre', 'bruker', $id, 'Endret bruker ' . $f['email'] . ($pw !== '' ? ' (nytt passord)' : ''), $old, $f);
    } else {
        exec_sql('INSERT INTO users(name, email, role, active, pw_hash) VALUES(?,?,?,?,?)', [$f['name'], $f['email'], $f['role'], $f['active'], password_hash($pw, PASSWORD_DEFAULT)]);
        audit('opprett', 'bruker', (int)db()->lastInsertId(), 'Ny bruker ' . $f['email'] . ' (' . ROLES[$f['role']] . ')', null, $f);
    }
    flash(t('Brukeren er lagret.'));
    redirect(url('brukere'));
}
$users = q('SELECT * FROM users ORDER BY active DESC, name');
$edit = (int)get('id');
$u = $edit ? (array_values(array_filter($users, fn($x) => (int)$x['id'] === $edit))[0] ?? null) : null;
$u = $u ?? ['id' => 0, 'name' => '', 'email' => '', 'role' => 'tekniker', 'active' => 1];
page_head(t('Brukere'), 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>"><?= t('Admin') ?></a> / <?= t('Brukere') ?></div>
<div class="card">
  <h2><?= t('Brukere') ?></h2>
  <table class="list admin"><thead><tr><th><?= t('Navn') ?></th><th><?= t('E-post') ?></th><th><?= t('Rolle') ?></th><th><?= t('Sist innlogget') ?></th><th></th></tr></thead><tbody>
<?php foreach ($users as $x): ?>
  <tr class="<?= $x['active'] ? '' : 'inactive' ?>">
    <td><?= h($x['name']) ?><?= $x['active'] ? '' : ' <span class="tag">' . h(t('Deaktivert')) . '</span>' ?></td>
    <td><?= h($x['email']) ?></td>
    <td><?= h(tv(ROLES, $x['role'])) ?></td>
    <td class="nowrap muted"><?= h(fmt_dt($x['last_login'])) ?: h(t('Aldri')) ?></td>
    <td class="r"><a class="btn small" href="<?= h(url('brukere', ['id' => $x['id']])) ?>#skjema"><?= t('Rediger') ?></a></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
  <p class="small muted"><?= t('Admin: alt. Tekniker: registrere, flytte og redigere kunder, siter og utstyr. Lesetilgang: se, søke og eksportere.') ?></p>
</div>
<form class="card" id="skjema" method="post" action="<?= h(url('brukere')) ?>">
  <h2><?= $u['id'] ? t('Rediger bruker') : t('Ny bruker') ?></h2>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
  <div class="grid">
    <label><?= t('Navn') ?> <input name="name" value="<?= h($u['name']) ?>" required></label>
    <label><?= t('E-post (brukes som brukernavn)') ?> <input type="email" name="email" value="<?= h($u['email']) ?>" required></label>
    <label><?= t('Rolle') ?> <?= select('role', tl(ROLES), $u['role']) ?></label>
    <label><?= t('Status') ?> <?= select('active', tl(['1' => 'Aktiv', '0' => 'Deaktivert']), (string)$u['active']) ?></label>
    <label><?= $u['id'] ? t('Nytt passord (tom = uendret)') : t('Passord (minst 12 tegn)') ?> <input type="password" name="password" minlength="12" autocomplete="new-password" <?= $u['id'] ? '' : 'required' ?>></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button><?php if ($u['id']): ?><a class="btn" href="<?= h(url('brukere')) ?>"><?= t('Avbryt') ?></a><?php endif; ?></div>
</form>
<?php page_foot();
