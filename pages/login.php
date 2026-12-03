<?php
// Innlogging
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (login_blocked()) {
        $err = 'For mange feilede forsøk. Vent 15 minutter.';
    } elseif (attempt_login(post('email'), (string)($_POST['password'] ?? ''))) {
        login_reset();
        $to = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        // Bare lokale adresser til index.php (hindrer åpen videresending)
        redirect(preg_match('#^/(index\.php)?(\?[^/\\\\]*)?$#', $to) ? $to : url('oversikt'));
    } else {
        login_failed();
        $err = 'Feil e-post eller passord.';
    }
}
if (current_user()) redirect(url('oversikt'));
page_head('Logg inn');
?>
<form class="card narrow" method="post" action="<?= h(url('login')) ?>">
  <h2>Logg inn</h2>
  <?= csrf_field() ?>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <label>E-post <input type="email" name="email" value="<?= h(post('email')) ?>" autocomplete="username" required autofocus></label>
  <label>Passord <input type="password" name="password" autocomplete="current-password" required></label>
  <button class="primary" type="submit">Logg inn</button>
</form>
<?php page_foot();
