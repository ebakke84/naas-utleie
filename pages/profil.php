<?php
// Egen profil: bytt passord og logg ut
$u = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $row = q1('SELECT pw_hash FROM users WHERE id = ?', [$u['id']]);
    $new = (string)($_POST['new'] ?? '');
    if (!password_verify((string)($_POST['old'] ?? ''), $row['pw_hash'])) flash('Nåværende passord er feil.', 'err');
    elseif (strlen($new) < 12) flash('Nytt passord må ha minst 12 tegn.', 'err');
    elseif ($new !== (string)($_POST['new2'] ?? '')) flash('Passordene er ikke like.', 'err');
    else {
        exec_sql('UPDATE users SET pw_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        audit('endre', 'bruker', (int)$u['id'], 'Byttet eget passord');
        flash('Passordet er byttet.');
    }
    redirect(url('profil'));
}
page_head('Profil', 'profil', $u['name']);
?>
<div class="card">
  <dl class="kv">
    <div><dt>Navn</dt><dd><?= h($u['name']) ?></dd></div>
    <div><dt>E-post</dt><dd><?= h($u['email']) ?></dd></div>
    <div><dt>Rolle</dt><dd><?= h(ROLES[$u['role']] ?? $u['role']) ?></dd></div>
  </dl>
  <form method="post" action="<?= h(url('logout')) ?>" class="form-actions"><?= csrf_field() ?><button type="submit">Logg ut</button></form>
</div>
<form class="card stack form-narrow" method="post" action="<?= h(url('profil')) ?>">
  <h2>Bytt passord</h2>
  <?= csrf_field() ?>
  <label>Nåværende passord <input type="password" name="old" autocomplete="current-password" required></label>
  <label>Nytt passord (minst 12 tegn) <input type="password" name="new" minlength="12" autocomplete="new-password" required></label>
  <label>Gjenta nytt passord <input type="password" name="new2" minlength="12" autocomplete="new-password" required></label>
  <div class="form-actions"><button class="primary" type="submit">Lagre</button></div>
</form>
<?php page_foot();
