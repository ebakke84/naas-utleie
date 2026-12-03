<?php
// Enhetsside: detaljer, nåværende plassering og hele historikken
$id = (int)get('id');
$d = device_get($id);
if (!$d) { http_response_code(404); page_head('Fant ikke enheten', 'utstyr'); echo '<div class="card"><p>Fant ikke enheten.</p></div>'; page_foot(); exit; }
$hist = device_history($id);
$log = can('admin') ? q("SELECT * FROM audit WHERE entity = 'enhet' AND entity_id = ? ORDER BY id DESC LIMIT 30", [$id]) : [];

page_head($d['serial'], 'utstyr', $d['type'] . ' – ' . trim($d['vendor'] . ' ' . $d['model']));
?>
<div class="crumb"><a href="<?= h(url('utstyr')) ?>">Utstyr</a> / <?= h($d['serial']) ?></div>
<div class="card">
  <div class="cardhead">
    <h2><span class="mono"><?= h($d['serial']) ?></span> <?= status_tag($d['status']) ?></h2>
    <?php if (can('tekniker')): ?>
    <div class="bar">
      <?php if ($d['status'] !== 'utrangert'): ?><a class="btn primary" href="<?= h(url('flytt', ['devices' => [$id]])) ?>"><?= $d['status'] === 'utplassert' ? 'Flytt / hent inn' : 'Utplasser / endre status' ?></a><?php endif; ?>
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
