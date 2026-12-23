<?php
// Admin: innstillinger og snarveier
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = post('site_title'); $start = post('customer_start'); $dl = post('default_lang', LANG_DEFAULT);
    if ($title === '' || mb_strlen($title) > 60) flash(t('Tittel må ha 1–60 tegn.'), 'err');
    elseif (!preg_match('/^\d{6}$/', $start)) flash(t('Første kundenummer må være 6 siffer.'), 'err');
    elseif (!isset(LANGS[$dl])) flash(t('Ugyldig språk.'), 'err');
    else {
        $before = ['site_title' => setting('site_title', 'NaaS Utleie'), 'customer_start' => setting('customer_start', '100001'), 'default_lang' => setting('default_lang', LANG_DEFAULT)];
        set_setting('site_title', $title); set_setting('customer_start', $start); set_setting('default_lang', $dl);
        audit('endre', 'innstillinger', null, 'Endret innstillinger', $before, ['site_title' => $title, 'customer_start' => $start, 'default_lang' => $dl]);
        flash(t('Innstillingene er lagret.'));
    }
    redirect(url('admin'));
}
$counts = [
    'brukere' => (int)qv('SELECT COUNT(*) FROM users WHERE active = 1'),
    'modeller' => (int)qv('SELECT COUNT(*) FROM models WHERE active = 1'),
    'logg' => (int)qv('SELECT COUNT(*) FROM audit'),
];
$backup = backup_status()['state'];
page_head(t('Admin'), 'admin');
?>
<div class="tiles">
  <a class="tile" href="<?= h(url('modeller')) ?>"><b><?= $counts['modeller'] ?></b><span><?= t('Modeller og typer →') ?></span></a>
  <a class="tile" href="<?= h(url('brukere')) ?>"><b><?= $counts['brukere'] ?></b><span><?= t('Brukere →') ?></span></a>
  <a class="tile" href="<?= h(url('import')) ?>"><b>CSV</b><span><?= t('Importer kunder, siter og utstyr →') ?></span></a>
  <a class="tile" href="<?= h(url('logg')) ?>"><b><?= $counts['logg'] ?></b><span><?= t('Hendelser i revisjonsloggen →') ?></span></a>
  <a class="tile" href="<?= h(url('system')) ?>"><b class="<?= backup_class($backup) ?>"><?= h(tv(BACKUP_STATES, $backup)) ?></b><span><?= t('Backup, systemstatus og logger →') ?></span></a>
</div>
<form class="card" method="post" action="<?= h(url('admin')) ?>">
  <h2><?= t('Innstillinger') ?></h2>
  <?= csrf_field() ?>
  <div class="grid">
    <label><?= t('Tittel øverst på siden') ?> <input name="site_title" value="<?= h(setting('site_title', 'NaaS Utleie')) ?>" maxlength="60" required></label>
    <label><?= t('Første kundenummer (forslag for nye kunder)') ?> <input name="customer_start" value="<?= h(setting('customer_start', '100001')) ?>" pattern="\d{6}" maxlength="6" required></label>
    <label><?= t('Standardspråk (for brukere som ikke har valgt selv)') ?> <?= select('default_lang', LANGS, setting('default_lang', LANG_DEFAULT)) ?></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit"><?= t('Lagre') ?></button></div>
</form>
<div class="card">
  <h2><?= t('Eksport') ?></h2>
  <div class="bar">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'kunder'])) ?>"><?= t('Alle kunder') ?></a>
    <a class="btn" href="<?= h(url('eksport', ['type' => 'utstyr'])) ?>"><?= t('Alt utstyr') ?></a>
    <a class="btn" href="<?= h(url('eksport', ['type' => 'historikk'])) ?>"><?= t('Full flyttehistorikk') ?></a>
  </div>
</div>
<?php page_foot();
