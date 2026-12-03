<?php
// Siteside: utstyr på siten, utplassering fra lager, flytting og historikk
$id = (int)get('id');
$s = q1('SELECT s.*, c.number, c.name AS customer, c.status AS cust_status FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?', [$id]);
if (!$s) { http_response_code(404); page_head(t('Fant ikke siten'), 'kunder'); echo '<div class="card"><p>' . h(t('Fant ikke siten.')) . '</p></div>'; page_foot(); exit; }

$devices = q(DEVICE_LIST_SQL . " WHERE d.site_id = ? AND d.status = 'utplassert' ORDER BY t.sort, m.name, d.serial", [$id]);
$counts = count_by_type('s.id = ?', [$id]);
$history = q("SELECT p.*, d.serial, m.name AS model, t.name AS type, u.name AS user FROM placements p
    JOIN devices d ON d.id = p.device_id JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    LEFT JOIN users u ON u.id = p.user_id WHERE p.site_id = ? ORDER BY COALESCE(p.to_date, p.from_date) DESC, p.id DESC LIMIT 50", [$id]);
$open = $s['active'] && $s['cust_status'] === 'aktiv';
$stock = (int)qv("SELECT COUNT(*) FROM devices WHERE status = 'lager'");

page_head($s['name'], 'kunder', $s['number'] . ' ' . $s['customer']);
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>"><?= t('Kunder') ?></a> / <a href="<?= h(url('kunde', ['id' => $s['customer_id']])) ?>"><?= h($s['number'] . ' ' . $s['customer']) ?></a> / <?= h($s['name']) ?></div>
<div class="card">
  <div class="cardhead">
    <h2><?= h($s['name']) ?><?= $s['active'] ? '' : ' <span class="tag">' . h(t('Avsluttet')) . '</span>' ?></h2>
    <div class="bar">
      <a class="btn" href="<?= h(url('eksport', ['type' => 'utstyr', 'site' => $id])) ?>"><?= t('Eksporter') ?></a>
      <button type="button" data-print><?= t('Skriv ut') ?></button>
      <?php if (can('tekniker')): ?><a class="btn" href="<?= h(url('site_rediger', ['id' => $id])) ?>"><?= t('Rediger') ?></a><?php endif; ?>
    </div>
  </div>
  <dl class="kv">
    <div><dt><?= t('Kunde') ?></dt><dd><a href="<?= h(url('kunde', ['id' => $s['customer_id']])) ?>"><?= h($s['number'] . ' ' . $s['customer']) ?></a></dd></div>
    <div><dt><?= t('Adresse') ?></dt><dd><?= h(trim($s['address'] . ', ' . trim($s['postal_code'] . ' ' . $s['city']), ', ')) ?: '–' ?></dd></div>
    <div><dt><?= t('Kontakt') ?></dt><dd><?= h(trim($s['contact_name'] . ' ' . $s['contact_phone'])) ?: '–' ?></dd></div>
    <div><dt><?= t('Utstyr nå') ?></dt><dd><?php if (!$counts): ?>–<?php else: foreach ($counts as $t): ?><span class="tag chg"><?= (int)$t['n'] ?> <?= h(t($t['type'])) ?></span> <?php endforeach; endif; ?></dd></div>
  </dl>
  <?php if ($s['notes'] !== ''): ?><p class="notes"><?= h($s['notes']) ?></p><?php endif; ?>
</div>

<form method="get" action="index.php">
<input type="hidden" name="fra" value="<?= $id ?>">
<div class="cardhead">
  <h2><?= h(t('Utstyr på siten (%d)', count($devices))) ?></h2>
  <?php if (can('tekniker')): ?>
  <div class="bar noprint">
    <?php if ($devices): ?><button type="submit" name="p" value="flytt"><?= t('Flytt valgte') ?></button><button type="submit" name="p" value="retur_ny"><?= t('Retur valgte') ?></button><?php endif; ?>
    <?php if ($open): ?><a class="btn primary" href="<?= h(url('utplasser', ['site' => $id])) ?>"><?= t('Legg til utstyr') ?><?= $stock ? ' ' . h(t('(%d på lager)', $stock)) : '' ?></a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<div class="card"><?php device_table($devices, can('tekniker') ? ['velg', 'pris'] : ['pris'], t('Ingen utstyr på siten.')); ?></div>
</form>

<?php $rets = q('SELECT r.*, d.serial, nd.serial AS replaced_by_serial FROM returns r JOIN devices d ON d.id = r.device_id LEFT JOIN devices nd ON nd.id = r.replaced_by WHERE r.site_id = ? ORDER BY r.opened_date DESC, r.id DESC LIMIT 20', [$id]); ?>
<?php if ($rets): ?>
<div class="card">
  <h2><?= t('Returer og bytter fra siten') ?></h2>
  <table class="list admin"><thead><tr><th><?= t('Sak') ?></th><th><?= t('Mottatt') ?></th><th><?= t('Enhet') ?></th><th><?= t('Årsak') ?></th><th><?= t('Erstattet av') ?></th><th><?= t('Status') ?></th></tr></thead><tbody>
<?php foreach ($rets as $r): ?>
  <tr><td><a href="<?= h(url('retur_sak', ['id' => $r['id']])) ?>">#<?= (int)$r['id'] ?></a></td><td class="nowrap"><?= h(fmt_date($r['opened_date'])) ?></td>
  <td class="mono"><a href="<?= h(url('enhet', ['id' => $r['device_id']])) ?>"><?= h($r['serial']) ?></a></td><td><?= h(tv(RETURN_REASONS, $r['reason'])) ?></td>
  <td class="mono"><?= $r['replaced_by'] ? '<a href="' . h(url('enhet', ['id' => $r['replaced_by']])) . '">' . h($r['replaced_by_serial']) . '</a>' : '<span class="muted">–</span>' ?></td><td class="nowrap"><?= return_stage_tag($r) ?></td></tr>
<?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php if ($history): ?>
<div class="card">
  <h2><?= t('Historikk') ?></h2>
  <table class="list admin"><thead><tr><th><?= t('Enhet') ?></th><th><?= t('Type') ?></th><th><?= t('Fra') ?></th><th><?= t('Til') ?></th><th><?= t('Av') ?></th><th><?= t('Kommentar') ?></th></tr></thead><tbody>
<?php foreach ($history as $p): ?>
  <tr>
    <td class="mono"><a href="<?= h(url('enhet', ['id' => $p['device_id']])) ?>"><?= h($p['serial']) ?></a></td>
    <td><?= h($p['type'] . ' ' . $p['model']) ?></td>
    <td class="nowrap"><?= h(fmt_date($p['from_date'])) ?></td>
    <td class="nowrap"><?= $p['to_date'] ? h(fmt_date($p['to_date'])) : '<span class="tag new">' . h(t('Står her nå')) . '</span>' ?></td>
    <td class="muted"><?= h($p['user']) ?></td>
    <td class="muted"><?= h(t($p['comment'])) ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<?php page_foot();
