<?php
// Enhetsside: detaljer, nåværende plassering og hele historikken
$id = (int)get('id');
$d = device_get($id);
if (!$d) { http_response_code(404); page_head('Fant ikke enheten', 'utstyr'); echo '<div class="card"><p>Fant ikke enheten.</p></div>'; page_foot(); exit; }
$hist = device_history($id);
$returns = q('SELECT r.*, c.number AS cust_number, c.name AS customer FROM returns r LEFT JOIN customers c ON c.id = r.customer_id WHERE r.device_id = ? ORDER BY r.opened_date DESC, r.id DESC', [$id]);
$openRet = null;
foreach ($returns as $r) if ($r['stage'] !== 'lukket') $openRet = $r;
$swaps = device_swaps($id);
$log = can('admin') ? q("SELECT * FROM audit WHERE entity = 'enhet' AND entity_id = ? ORDER BY id DESC LIMIT 30", [$id]) : [];

page_head($d['serial'], 'utstyr', $d['type'] . ' – ' . trim($d['vendor'] . ' ' . $d['model']));
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>">Utstyr</a> / <?= h($d['serial']) ?></div>
<div class="card">
  <div class="cardhead">
    <h2><span class="mono"><?= h($d['serial']) ?></span> <?= status_tag($d['status']) ?></h2>
    <?php if (can('tekniker')): ?>
    <div class="bar">
      <?php if ($d['status'] === 'utplassert'): ?>
      <a class="btn primary" href="<?= h(url('flytt', ['devices' => [$id]])) ?>">Flytt</a>
      <a class="btn" href="<?= h(url('bytte', ['id' => $id])) ?>">Bytt</a>
      <a class="btn" href="<?= h(url('retur_ny', ['devices' => [$id]])) ?>">Retur</a>
      <?php elseif ($d['status'] === 'lager'): ?>
      <a class="btn primary" href="<?= h(url('flytt', ['devices' => [$id]])) ?>">Utplasser</a>
      <a class="btn" href="<?= h(url('retur_ny', ['devices' => [$id], 'to' => 'kontroll'])) ?>">Til kontroll / kasser</a>
      <?php elseif ($openRet): ?>
      <a class="btn primary" href="<?= h(url('retur_sak', ['id' => $openRet['id']])) ?>">Retursak #<?= (int)$openRet['id'] ?></a>
      <?php endif; ?>
      <a class="btn" href="<?= h(url('enhet_rediger', ['id' => $id])) ?>">Rediger</a>
    </div>
    <?php endif; ?>
  </div>
  <dl class="kv">
    <div><dt>Står nå</dt><dd><?php if ($d['site_id']): ?><a href="<?= h(url('kunde', ['id' => $d['customer_id']])) ?>"><?= h($d['cust_number'] . ' ' . $d['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $d['site_id']])) ?>"><?= h($d['site']) ?></a><?php else: ?><?= h(DEVICE_STATUS[$d['status']]) ?><?php endif; ?></dd></div>
    <div><dt>Siden</dt><dd><?= h(fmt_date($d['since'])) ?></dd></div>
    <div><dt>Type</dt><dd><?= h($d['type']) ?></dd></div>
    <div><dt>Modell</dt><dd><?= h(trim($d['vendor'] . ' ' . $d['model'])) ?><?= $d['sku'] ? ' <span class="muted mono">' . h($d['sku']) . '</span>' : '' ?></dd></div>
    <div><dt>MAC</dt><dd class="mono"><?= h($d['mac']) ?: '–' ?></dd></div>
    <div><dt>Inventarnr</dt><dd><?= h($d['asset_tag']) ?: '–' ?></dd></div>
    <div><dt>Innkjøpt</dt><dd><?= h(fmt_date($d['purchased_on'])) ?: '–' ?></dd></div>
    <div><dt>Garanti til</dt><dd><?= h(fmt_date($d['warranty_until'])) ?: '–' ?><?= $d['warranty_until'] && $d['warranty_until'] < today() ? ' <span class="tag gone">Utløpt</span>' : '' ?></dd></div>
    <div><dt>Pris per måned</dt><dd><?= h(fmt_price($d['monthly_price'] !== null ? (float)$d['monthly_price'] : null)) ?: '–' ?></dd></div>
  </dl>
  <?php if ($d['notes'] !== ''): ?><p class="notes"><?= h($d['notes']) ?></p><?php endif; ?>
</div>

<?php if ($returns || array_filter($swaps)): ?>
<div class="card">
  <h2>Retur og bytte</h2>
  <?php if (array_filter($swaps)): ?><p class="linkrow">
    <?php if ($swaps['erstattet_av']): ?><span>Byttet ut <?= h(fmt_date($swaps['erstattet_av']['opened_date'])) ?>, erstattet av <a class="mono" href="<?= h(url('enhet', ['id' => $swaps['erstattet_av']['id']])) ?>"><?= h($swaps['erstattet_av']['serial']) ?></a></span><?php endif; ?>
    <?php if ($swaps['erstatter']): ?><span>Satt inn <?= h(fmt_date($swaps['erstatter']['opened_date'])) ?> som erstatning for <a class="mono" href="<?= h(url('enhet', ['id' => $swaps['erstatter']['id']])) ?>"><?= h($swaps['erstatter']['serial']) ?></a></span><?php endif; ?>
    <?php if ($swaps['fra_leverandor_for']): ?><span>Mottatt fra leverandør som erstatning for <a class="mono" href="<?= h(url('enhet', ['id' => $swaps['fra_leverandor_for']['id']])) ?>"><?= h($swaps['fra_leverandor_for']['serial']) ?></a> (<a href="<?= h(url('retur_sak', ['id' => $swaps['fra_leverandor_for']['return_id']])) ?>">retur #<?= (int)$swaps['fra_leverandor_for']['return_id'] ?></a>)</span><?php endif; ?>
  </p><?php endif; ?>
  <?php if ($returns): ?>
  <table class="list admin"><thead><tr><th>Sak</th><th>Mottatt</th><th>Fra</th><th>Årsak</th><th>Status</th><th>RMA-nr</th></tr></thead><tbody>
<?php foreach ($returns as $r): ?>
    <tr><td><a href="<?= h(url('retur_sak', ['id' => $r['id']])) ?>">#<?= (int)$r['id'] ?></a></td><td class="nowrap"><?= h(fmt_date($r['opened_date'])) ?></td>
    <td><?= $r['customer_id'] ? h($r['cust_number'] . ' ' . $r['customer']) : '<span class="muted">Lager</span>' ?></td>
    <td><?= h(RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></td><td class="nowrap"><?= return_stage_tag($r) ?></td><td class="mono"><?= h($r['rma_number']) ?></td></tr>
<?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <h2>Historikk</h2>
  <ol class="timeline">
<?php foreach ($hist as $p): ?>
    <li class="<?= $p['to_date'] ? '' : 'now' ?>">
      <div class="when"><?= h(fmt_date($p['from_date'])) ?> – <?= $p['to_date'] ? h(fmt_date($p['to_date'])) : 'nå' ?><?= $p['user'] ? ' · ' . h($p['user']) : '' ?></div>
      <div class="what"><?php if ($p['site_id']): ?><a href="<?= h(url('kunde', ['id' => $p['customer_id']])) ?>"><?= h($p['cust_number'] . ' ' . $p['customer']) ?></a> / <a href="<?= h(url('site', ['id' => $p['site_id']])) ?>"><?= h($p['site']) ?></a><?php else: ?><?= h(DEVICE_STATUS[$p['status']]) ?><?php endif; ?></div>
      <?php if ($p['comment'] !== ''): ?><div class="muted"><?= h($p['comment']) ?></div><?php endif; ?>
    </li>
<?php endforeach; ?>
  </ol>
</div>

<?php if ($log): ?>
<details class="card">
  <summary>Revisjonslogg (<?= count($log) ?>)</summary>
  <table class="list admin"><thead><tr><th>Tid</th><th>Bruker</th><th>Hendelse</th></tr></thead><tbody>
<?php foreach ($log as $a): ?>
  <tr><td class="nowrap"><?= h(fmt_dt($a['ts'])) ?></td><td><?= h($a['user_name']) ?></td><td><?= h($a['summary']) ?></td></tr>
<?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>
<?php page_foot();
