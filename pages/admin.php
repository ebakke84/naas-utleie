<?php
// Admin: innstillinger og snarveier
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = post('site_title'); $start = post('customer_start');
    if ($title === '' || mb_strlen($title) > 60) flash('Tittel må ha 1–60 tegn.', 'err');
    elseif (!preg_match('/^\d{6}$/', $start)) flash('Første kundenummer må være 6 siffer.', 'err');
    else {
        $before = ['site_title' => setting('site_title', 'NaaS Utleie'), 'customer_start' => setting('customer_start', '100001')];
        set_setting('site_title', $title); set_setting('customer_start', $start);
        audit('endre', 'innstillinger', null, 'Endret innstillinger', $before, ['site_title' => $title, 'customer_start' => $start]);
        flash('Innstillingene er lagret.');
    }
    redirect(url('admin'));
}
$counts = [
    'brukere' => (int)qv('SELECT COUNT(*) FROM users WHERE active = 1'),
    'modeller' => (int)qv('SELECT COUNT(*) FROM models WHERE active = 1'),
    'logg' => (int)qv('SELECT COUNT(*) FROM audit'),
];
page_head('Admin', 'admin');
?>
<div class="tiles">
  <a class="tile" href="<?= h(url('modeller')) ?>"><b><?= $counts['modeller'] ?></b><span>Modeller og typer →</span></a>
  <a class="tile" href="<?= h(url('brukere')) ?>"><b><?= $counts['brukere'] ?></b><span>Brukere →</span></a>
  <a class="tile" href="<?= h(url('import')) ?>"><b>CSV</b><span>Importer kunder, siter og utstyr →</span></a>
  <a class="tile" href="<?= h(url('logg')) ?>"><b><?= $counts['logg'] ?></b><span>Hendelser i revisjonsloggen →</span></a>
</div>
<form class="card" method="post" action="<?= h(url('admin')) ?>">
  <h2>Innstillinger</h2>
  <?= csrf_field() ?>
  <div class="grid">
    <label>Tittel øverst på siden <input name="site_title" value="<?= h(setting('site_title', 'NaaS Utleie')) ?>" maxlength="60" required></label>
    <label>Første kundenummer (forslag for nye kunder) <input name="customer_start" value="<?= h(setting('customer_start', '100001')) ?>" pattern="\d{6}" maxlength="6" required></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Lagre</button></div>
</form>
<div class="card">
  <h2>Eksport</h2>
  <div class="bar">
    <a class="btn" href="<?= h(url('eksport', ['type' => 'kunder'])) ?>">Alle kunder</a>
    <a class="btn" href="<?= h(url('eksport', ['type' => 'utstyr'])) ?>">Alt utstyr</a>
    <a class="btn" href="<?= h(url('eksport', ['type' => 'historikk'])) ?>">Full flyttehistorikk</a>
  </div>
</div>
<?php page_foot();
