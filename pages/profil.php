<?php
// Egen profil: språk, bytt passord og logg ut
$u = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('form') === 'lang') {
        $l = post('lang');
        if ($l === '' || isset(LANGS[$l])) {
            exec_sql('UPDATE users SET lang = ? WHERE id = ?', [$l, $u['id']]);
            audit('endre', 'bruker', (int)$u['id'], 'Byttet språk til ' . ($l ?: 'standard'));
            set_lang($l ?: setting('default_lang', LANG_DEFAULT));
            flash(t('Språket er lagret.'));
        }
        redirect(url('profil'));
    }
    $row = q1('SELECT pw_hash FROM users WHERE id = ?', [$u['id']]);
    $new = (string)($_POST['new'] ?? '');
    if (!password_verify((string)($_POST['old'] ?? ''), $row['pw_hash'])) flash(t('Nåværende passord er feil.'), 'err');
    elseif (strlen($new) < 12) flash(t('Nytt passord må ha minst 12 tegn.'), 'err');
    elseif ($new !== (string)($_POST['new2'] ?? '')) flash(t('Passordene er ikke like.'), 'err');
    else {
        exec_sql('UPDATE users SET pw_hash = ? WHERE id = ?', [$hash = password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        session_keep($hash);
        audit('endre', 'bruker', (int)$u['id'], 'Byttet eget passord');
        flash(t('Passordet er byttet. Andre steder du var logget inn, er logget ut.'));
    }
    redirect(url('profil'));
}
$default = LANGS[setting('default_lang', LANG_DEFAULT)] ?? LANGS[LANG_DEFAULT];
page_head(t('Profil'), 'profil', $u['name']);
?>
<div class="card">
  <dl class="kv">
    <div><dt><?= t('Navn') ?></dt><dd><?= h($u['name']) ?></dd></div>
    <div><dt><?= t('E-post') ?></dt><dd><?= h($u['email']) ?></dd></div>
    <div><dt><?= t('Rolle') ?></dt><dd><?= h(tv(ROLES, $u['role'])) ?></dd></div>
  </dl>
  <form method="post" action="<?= h(url('logout')) ?>" class="form-actions"><?= csrf_field() ?><button type="submit"><?= t('Logg ut') ?></button></form>
</div>
<form class="card stack form-narrow" method="post" action="<?= h(url('profil')) ?>">
  <h2><?= t('Språk') ?></h2>
  <?= csrf_field() ?>
  <input type="hidden" name="form" value="lang">
  <label><?= t('Språk') ?> <?= select('lang', ['' => t('Standard (%s)', $default)] + LANGS, $u['lang']) ?></label>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button></div>
</form>
<form class="card stack form-narrow" method="post" action="<?= h(url('profil')) ?>">
  <h2><?= t('Bytt passord') ?></h2>
  <?= csrf_field() ?>
  <label><?= t('Nåværende passord') ?> <input type="password" name="old" autocomplete="current-password" required></label>
  <label><?= t('Nytt passord (minst 12 tegn)') ?> <input type="password" name="new" minlength="12" autocomplete="new-password" required></label>
  <label><?= t('Gjenta nytt passord') ?> <input type="password" name="new2" minlength="12" autocomplete="new-password" required></label>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button></div>
</form>
<?php page_foot();
