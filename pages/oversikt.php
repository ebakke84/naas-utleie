<?php
// Oversikt: nøkkeltall, siste flyttinger og avtaler som snart utløper
$byType = q("SELECT t.name, SUM(d.status = 'utplassert') AS ute, SUM(d.status = 'lager') AS lager
    FROM device_types t LEFT JOIN models m ON m.type_id = t.id LEFT JOIN devices d ON d.model_id = m.id GROUP BY t.id ORDER BY t.sort, t.name");
$customers = (int)qv("SELECT COUNT(*) FROM customers WHERE status = 'aktiv'");
$sites = (int)qv("SELECT COUNT(*) FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.active = 1 AND c.status = 'aktiv'");
$deployed = (int)qv("SELECT COUNT(*) FROM devices WHERE status = 'utplassert'");
$stock = (int)qv("SELECT COUNT(*) FROM devices WHERE status = 'lager'");
$openRet = q1("SELECT COUNT(*) AS n, SUM(stage = 'leverandor') AS lev FROM returns WHERE stage != 'lukket'");
$ageYears = 5;
$old = count(array_filter(device_ages('kunde'), fn($d) => $d['years'] >= $ageYears));
$recent = q("SELECT p.*, d.serial, m.name AS model, t.name AS type, s.name AS site, c.id AS customer_id, c.number, c.name AS customer, u.name AS user
    FROM placements p JOIN devices d ON d.id = p.device_id JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    LEFT JOIN sites s ON s.id = p.site_id LEFT JOIN customers c ON c.id = s.customer_id LEFT JOIN users u ON u.id = p.user_id
    ORDER BY p.from_date DESC, p.id DESC LIMIT 12");
$expiring = q("SELECT k.*, c.number, c.name AS customer, date(k.start_date, '+' || k.months || ' months') AS bind_to
    FROM contracts k JOIN customers c ON c.id = k.customer_id
    WHERE k.end_date IS NULL AND c.status = 'aktiv' AND date(k.start_date, '+' || k.months || ' months') <= date('now', '+90 days')
    ORDER BY bind_to LIMIT 20");
$warranty = (int)qv("SELECT COUNT(*) FROM devices WHERE status IN ('utplassert','lager') AND warranty_until IS NOT NULL AND warranty_until <= date('now', '+60 days')");

page_head('Oversikt', 'oversikt', 'Utleid NaaS-utstyr');
?>
<div class="tiles">
  <a class="tile" href="<?= h(url('kunder')) ?>"><b><?= $customers ?></b><span>Aktive kunder</span></a>
  <div class="tile"><b><?= $sites ?></b><span>Aktive siter</span></div>
  <a class="tile" href="<?= h(url('utstyr', ['status' => 'utplassert'])) ?>"><b><?= $deployed ?></b><span>Enheter utplassert</span></a>
  <a class="tile" href="<?= h(url('lager')) ?>"><b><?= $stock ?></b><span>På lager</span></a>
  <a class="tile" href="<?= h(url('retur')) ?>"><b><?= (int)$openRet['n'] ?></b><span>Åpne returer<?= (int)$openRet['lev'] ? ' · ' . (int)$openRet['lev'] . ' hos leverandør' : '' ?></span></a>
  <a class="tile" href="<?= h(url('levetid', ['ar' => $ageYears])) ?>"><b><?= $old ?></b><span>Utplassert over <?= $ageYears ?> år</span></a>
</div>
<div class="card">
  <h2>Utplassert per type</h2>
  <table class="list admin"><thead><tr><th>Type</th><th class="r">Utplassert</th><th class="r">På lager</th></tr></thead><tbody>
<?php foreach ($byType as $t): ?>
  <tr><td><?= h($t['name']) ?></td><td class="r"><?= (int)$t['ute'] ?></td><td class="r"><?= (int)$t['lager'] ?></td></tr>
<?php endforeach; ?>
  </tbody></table>
</div>
<?php if ($expiring || $warranty): ?>
<div class="card">
  <h2>Trenger oppfølging</h2>
<?php if ($warranty): ?><p><a href="<?= h(url('utstyr')) ?>"><?= $warranty ?> enheter</a> har garanti som går ut innen 60 dager.</p><?php endif; ?>
<?php if ($expiring): ?>
  <table class="list admin"><thead><tr><th>Kunde</th><th>Avtale</th><th>Binding til</th></tr></thead><tbody>
<?php foreach ($expiring as $k): ?>
  <tr><td><a href="<?= h(url('kunde', ['id' => $k['customer_id']])) ?>"><?= h($k['number'] . ' ' . $k['customer']) ?></a></td><td><?= h($k['name']) ?></td>
  <td class="nowrap"><?= h(fmt_date($k['bind_to'])) ?> <span class="tag <?= $k['bind_to'] < today() ? 'gone' : 'warn' ?>"><?= $k['bind_to'] < today() ? 'Utløpt' : 'Snart' ?></span></td></tr>
<?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</div>
<?php endif; ?>
<div class="card">
  <h2>Siste hendelser</h2>
<?php if (!$recent): ?><p class="empty">Ingen hendelser ennå. Start med å <a href="<?= h(url('kunde_rediger')) ?>">opprette en kunde</a> og <a href="<?= h(url('enhet_ny')) ?>">registrere utstyr</a>.</p><?php else: ?>
  <div class="scroll"><table class="list admin"><thead><tr><th>Dato</th><th>Enhet</th><th>Til</th><th>Av</th><th>Kommentar</th></tr></thead><tbody>
<?php foreach ($recent as $p): ?>
  <tr>
    <td class="nowrap"><?= h(fmt_date($p['from_date'])) ?></td>
    <td><a class="mono" href="<?= h(url('enhet', ['id' => $p['device_id']])) ?>"><?= h($p['serial']) ?></a> <span class="muted"><?= h($p['type']) ?></span></td>
    <td><?php if ($p['site_id']): ?><a href="<?= h(url('kunde', ['id' => $p['customer_id']])) ?>"><?= h($p['number'] . ' ' . $p['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $p['site_id']])) ?>"><?= h($p['site']) ?></a><?php else: ?><?= status_tag($p['status']) ?><?php endif; ?></td>
    <td class="muted"><?= h($p['user']) ?></td>
    <td class="muted"><?= h($p['comment']) ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
<?php page_foot();
