<?php
// Systemstatus: backup, disk, innlogginger og feil fra PHP-loggen
const LOGINS_SHOWN = 200;
$tabs = ['status' => t('Backup'), 'innlogging' => t('Innlogginger'), 'feil' => t('Systemfeil')];
$tab = isset($tabs[get('vis')]) ? get('vis') : 'status';
page_head(t('Systemstatus'), 'admin');
?>
<div class="crumb"><a href="<?= h(url('admin')) ?>"><?= t('Admin') ?></a> / <?= t('Systemstatus') ?></div>
<div class="bar"><nav class="seg">
<?php foreach ($tabs as $k => $label): ?>
  <a href="<?= h(url('system', ['vis' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= h($label) ?></a>
<?php endforeach; ?>
  <a href="<?= h(url('logg')) ?>"><?= t('Revisjonslogg') ?></a>
</nav></div>
<?php if ($tab === 'status'):
    $b = backup_status();
    $dbPath = cfg('db_path');
    $dbSize = array_sum(array_map(fn($f) => is_file($f) ? (int)filesize($f) : 0, [$dbPath, $dbPath . '-wal']));
    $free = (float)disk_free_space(dirname($dbPath)); $total = (float)disk_total_space(dirname($dbPath));
    $errors = array_filter(php_errors(), fn($e) => $e['last'] >= time() - 7 * 86400);
    $failed = (int)qv("SELECT COUNT(*) FROM login_log WHERE result != 'ok' AND ts >= datetime('now', '-7 days')");
    $version = app_version();
?>
<div class="tiles">
  <div class="tile"><b class="<?= backup_class($b['state']) ?>"><?= h(tv(BACKUP_STATES, $b['state'])) ?></b><span><?= t('Backup') ?></span></div>
  <div class="tile"><b class="<?= $free < DISK_LOW_BYTES ? 'bad' : '' ?>"><?= h(fmt_bytes($free)) ?></b><span><?= h(t('Ledig disk av %s', fmt_bytes($total))) ?></span></div>
  <a class="tile" href="<?= h(url('system', ['vis' => 'innlogging', 'kun' => 'feil'])) ?>"><b><?= $failed ?></b><span><?= t('Feilede innlogginger siste 7 dager') ?></span></a>
  <a class="tile" href="<?= h(url('system', ['vis' => 'feil'])) ?>"><b class="<?= $errors ? 'warnnum' : '' ?>"><?= count($errors) ?></b><span><?= t('Ulike systemfeil siste 7 dager') ?></span></a>
</div>
<div class="card">
  <h2><?= t('Backup') ?></h2>
<?php if ($b['state'] === 'feil'): ?><div class="flash err"><?= h(t('Siste backup feilet: %s', array_values(array_filter($b['runs'], fn($r) => !$r['ok']))[0]['text'])) ?></div>
<?php elseif ($b['state'] === 'gammel'): ?><div class="flash warn"><?= h(t('Det er over et døgn siden siste backup. Sjekk på serveren: systemctl status naasutleie-backup.timer')) ?></div>
<?php elseif ($b['state'] === 'mangler'): ?><div class="flash warn"><?= h(t('Ingen backup er funnet ennå. Den kjøres hver natt, eller ta en nå på serveren: sudo systemctl start naasutleie-backup')) ?></div>
<?php endif; ?>
  <dl class="kv">
    <div><dt><?= t('Siste vellykkede') ?></dt><dd><?= $b['last'] ? h(fmt_ts($b['last'])) : '–' ?></dd></div>
    <div><dt><?= t('Kopier på disk') ?></dt><dd><?= $b['copies'] ?> (<?= h(fmt_bytes($b['size'])) ?>)</dd></div>
    <div><dt><?= t('Tidsplan') ?></dt><dd><?= t('Hver natt kl. 02:30, beholdes i 14 dager') ?></dd></div>
    <div><dt><?= t('Mappe') ?></dt><dd class="mono"><?= h(cfg('backup_dir')) ?></dd></div>
  </dl>
  <p class="small muted"><?= t('Kopiene ligger på samme server som databasen. Kopier mappen til et annet sted jevnlig.') ?></p>
<?php if ($b['runs']): ?>
  <div class="scroll"><table class="list"><thead><tr><th><?= t('Tid') ?></th><th><?= t('Status') ?></th><th><?= t('Fil eller feilmelding') ?></th><th class="r"><?= t('Størrelse') ?></th></tr></thead><tbody>
<?php foreach (array_slice($b['runs'], 0, 30) as $r): ?>
  <tr><td class="nowrap"><?= h(fmt_ts($r['ts'])) ?></td><td><span class="tag <?= $r['ok'] ? 'new' : 'gone' ?>"><?= h($r['ok'] ? t('OK') : t('Feilet')) ?></span></td>
    <td class="<?= $r['ok'] ? 'mono' : '' ?>"><?= h($r['text']) ?></td><td class="r"><?= $r['size'] === null ? '' : h(fmt_bytes($r['size'])) ?></td></tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<div class="card">
  <h2><?= t('System') ?></h2>
  <dl class="kv">
    <div><dt><?= t('Versjon') ?></dt><dd><?= $version !== '' ? h($version) : h(t('Ukjent')) ?></dd></div>
    <div><dt><?= t('Database') ?></dt><dd><?= h(fmt_bytes($dbSize)) ?></dd></div>
    <div><dt>PHP</dt><dd><?= h(PHP_VERSION) ?></dd></div>
    <div><dt>SQLite</dt><dd><?= h((string)qv('SELECT sqlite_version()')) ?></dd></div>
    <div><dt><?= t('Tidssone') ?></dt><dd><?= h(date_default_timezone_get()) ?></dd></div>
  </dl>
</div>
<?php elseif ($tab === 'innlogging'):
    $only = get('kun') === 'feil';
    $rows = q('SELECT l.*, u.name FROM login_log l LEFT JOIN users u ON u.id = l.user_id' . ($only ? " WHERE l.result != 'ok'" : '') . ' ORDER BY l.id DESC LIMIT ' . LOGINS_SHOWN);
?>
<div class="card">
  <div class="cardhead"><h2><?= t('Innlogginger') ?></h2>
    <nav class="seg"><a href="<?= h(url('system', ['vis' => 'innlogging'])) ?>" class="<?= $only ? '' : 'on' ?>"><?= t('Alle') ?></a><a href="<?= h(url('system', ['vis' => 'innlogging', 'kun' => 'feil'])) ?>" class="<?= $only ? 'on' : '' ?>"><?= t('Kun feilede') ?></a></nav></div>
  <p class="small muted"><?= h(t('Viser de siste %1$d. Slettes etter %2$d dager. Sperret betyr at kontoen eller IP-adressen har hatt for mange feil og må vente 15 minutter.', LOGINS_SHOWN, LOGIN_LOG_DAYS)) ?></p>
<?php if (!$rows): ?><p class="empty"><?= t('Ingen innlogginger er logget ennå.') ?></p><?php else: ?>
  <div class="scroll"><table class="list"><thead><tr><th><?= t('Tid') ?></th><th><?= t('Status') ?></th><th><?= t('Bruker') ?></th><th><?= t('IP-adresse') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td class="nowrap"><?= h(fmt_dt($r['ts'])) ?></td><td><span class="tag <?= ['ok' => 'new', 'feil' => 'warn', 'sperret' => 'gone'][$r['result']] ?>"><?= h(tv(LOGIN_RESULTS, $r['result'])) ?></span></td>
    <td><?= h($r['name'] ?? '') ?> <span class="muted"><?= h($r['email']) ?></span></td><td class="mono"><?= h($r['ip']) ?></td></tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<?php else: $errors = php_errors(); ?>
<div class="card">
  <h2><?= t('Systemfeil') ?></h2>
  <p class="small muted"><?= t('Feil appen selv har skrevet til PHP-loggen. Like feil er slått sammen.') ?></p>
<?php if (!$errors): ?><p class="empty"><?= t('Ingen feil i loggen.') ?></p><?php else: ?>
  <div class="scroll"><table class="list"><thead><tr><th><?= t('Sist') ?></th><th class="r"><?= t('Antall') ?></th><th><?= t('Feil') ?></th></tr></thead><tbody>
<?php foreach (array_slice($errors, 0, 100) as $e): ?>
  <tr><td class="nowrap"><?= h(fmt_ts($e['last'])) ?></td><td class="r"><?= $e['count'] ?></td>
    <td class="logtext"><?= h($e['text']) ?><?php if ($e['trace'] !== ''): ?><details><summary class="small"><?= t('Detaljer') ?></summary><pre><?= h($e['trace']) ?></pre></details><?php endif; ?></td></tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php page_foot();
