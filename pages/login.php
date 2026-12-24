<?php
// Innlogging
if (isset(LANGS[get('lang')])) $_SESSION['lang'] = get('lang');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (login_blocked(post('email'))) {
        log_login(post('email'), 'sperret');
        $err = t('For mange feilede forsøk. Vent 15 minutter.');
    } elseif (attempt_login(post('email'), (string)($_POST['password'] ?? ''))) {
        login_reset(post('email'));
        log_login(post('email'), 'ok');
        $to = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        // Bare lokale adresser til index.php (hindrer åpen videresending)
        redirect(preg_match('#^/(index\.php)?(\?[^/\\\\]*)?$#', $to) ? $to : url('oversikt'));
    } else {
        login_failed(post('email'));
        log_login(post('email'), 'feil');
        $err = t('Feil e-post eller passord.');
    }
}
if (current_user()) redirect(url('oversikt'));
page_head(t('Logg inn'));
?>
<form class="card narrow" method="post" action="<?= h(url('login')) ?>">
  <h2><?= t('Logg inn') ?></h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <label><?= t('E-post') ?> <input type="email" name="email" value="<?= h(post('email')) ?>" autocomplete="username" required autofocus></label>
  <label><?= t('Passord') ?> <input type="password" name="password" autocomplete="current-password" required></label>
  <button class="primary" type="submit"><?= t('Logg inn') ?></button>
  <p class="langpick small"><?php foreach (LANGS as $k => $name): ?><a href="<?= h(url('login', ['lang' => $k])) ?>" class="<?= lang() === $k ? 'on' : '' ?>" lang="<?= $k ?>" hreflang="<?= $k ?>"><?= h($name) ?></a><?php endforeach; ?></p>
</form>
<?php page_foot();
