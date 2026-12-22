<?php
// Kundeside: info, avtaler, siter og alt utstyr hos kunden
$id = (int)get('id');
$c = q1('SELECT * FROM customers WHERE id = ?', [$id]);
if (!$c) { http_response_code(404); page_head(t('Fant ikke kunden'), 'kunder'); echo '<div class="card"><p>' . h(t('Fant ikke kunden.')) . '</p></div>'; page_foot(); exit; }

$sites = q("SELECT s.*, (SELECT COUNT(*) FROM devices d WHERE d.site_id = s.id AND d.status = 'utplassert') AS devices,
        (SELECT MIN(p.from_date) FROM placements p WHERE p.site_id = s.id) AS first_date
    FROM sites s WHERE s.customer_id = ? ORDER BY s.active DESC, s.name", [$id]);
$devices = q(DEVICE_LIST_SQL . " WHERE s.customer_id = ? AND d.status = 'utplassert' ORDER BY s.name, t.sort, m.name, d.serial", [$id]);
$counts = count_by_type('s.customer_id = ?', [$id]);
$contracts = q('SELECT * FROM contracts WHERE customer_id = ? ORDER BY start_date DESC', [$id]);
$additions = q('SELECT a.*, k.name AS contract, m.vendor, m.name AS model FROM contract_additions a JOIN contracts k ON k.id = a.contract_id
    JOIN models m ON m.id = a.model_id WHERE k.customer_id = ? ORDER BY a.start_date DESC, a.id DESC', [$id]);
$monthly = array_sum(array_map(fn($d) => (float)($d['monthly_price'] ?? 0), $devices));
$history = q('SELECT p.*, d.serial, s.name AS site, u.name AS user FROM placements p JOIN devices d ON d.id = p.device_id
    JOIN sites s ON s.id = p.site_id LEFT JOIN users u ON u.id = p.user_id
    WHERE s.customer_id = ? ORDER BY p.from_date DESC, p.id DESC LIMIT 15', [$id]);

page_head($c['number'] . ' ' . $c['name'], 'kunder', t('Kunde %s', $c['number']));
?>
<div class="crumb"><a href="<?= h(url('kunder')) ?>"><?= t('Kunder') ?></a> / <?= h($c['number'] . ' ' . $c['name']) ?></div>
<div class="card">
  <div class="cardhead">
    <h2><?= h($c['name']) ?> <span class="tag <?= $c['status'] === 'aktiv' ? 'new' : '' ?>"><?= h(t(ucfirst($c['status']))) ?></span></h2>
    <div class="bar">
      <a class="btn" href="<?= h(url('retur', ['stage' => 'alle', 'kunde' => $id])) ?>"><?= t('Returer') ?><?php $nr = (int)qv("SELECT COUNT(*) FROM returns WHERE customer_id = ? AND stage != 'lukket'", [$id]); echo $nr ? ' ' . h(t('(%d åpne)', $nr)) : ''; ?></a>
      <a class="btn" href="<?= h(url('eksport', ['type' => 'utstyr', 'kunde' => $id])) ?>"><?= t('Eksporter utstyr') ?></a>
      <?php if (can('tekniker')): ?><a class="btn" href="<?= h(url('kunde_rediger', ['id' => $id])) ?>"><?= t('Rediger') ?></a><?php endif; ?>
    </div>
  </div>
  <dl class="kv">
    <div><dt><?= t('Kundenummer') ?></dt><dd class="mono"><?= h($c['number']) ?></dd></div>
    <div><dt><?= t('Org.nr') ?></dt><dd><?= h($c['org_nr']) ?: '–' ?></dd></div>
    <div><dt><?= t('Kontaktperson') ?></dt><dd><?= h($c['contact_name']) ?: '–' ?></dd></div>
    <div><dt><?= t('E-post') ?></dt><dd><?= $c['email'] ? '<a href="mailto:' . h($c['email']) . '">' . h($c['email']) . '</a>' : '–' ?></dd></div>
    <div><dt><?= t('Telefon') ?></dt><dd><?= h($c['phone']) ?: '–' ?></dd></div>
  </dl>
  <?php if ($c['notes'] !== ''): ?><p class="notes"><?= h($c['notes']) ?></p><?php endif; ?>
</div>

<div class="tiles">
  <div class="tile"><b><?= count(array_filter($sites, fn($s) => $s['active'])) ?></b><span><?= t('Aktive siter') ?></span></div>
  <div class="tile"><b><?= count($devices) ?></b><span><?= t('Enheter utplassert') ?></span></div>
<?php foreach ($counts as $t): ?>
  <div class="tile"><b><?= (int)$t['n'] ?></b><span><?= h(t($t['type'])) ?></span></div>
<?php endforeach; ?>
  <?php if ($monthly > 0): ?><div class="tile"><b><?= h(fmt_price($monthly)) ?></b><span><?= t('per måned (listepris)') ?></span></div><?php endif; ?>
</div>

<div class="card">
  <div class="cardhead"><h2><?= t('Siter') ?></h2><?php if (can('tekniker') && $c['status'] === 'aktiv'): ?><a class="btn primary small" href="<?= h(url('site_rediger', ['kunde' => $id])) ?>"><?= t('Ny site') ?></a><?php endif; ?></div>
<?php if (!$sites): ?><p class="empty"><?= t('Ingen siter ennå.') ?></p><?php else: ?>
  <table class="list admin">
  <thead><tr><th><?= t('Site') ?></th><th><?= t('Adresse') ?></th><th><?= t('Kontakt') ?></th><th class="r"><?= t('Enheter') ?></th><th><?= t('Siden') ?></th></tr></thead><tbody>
<?php foreach ($sites as $s): ?>
  <tr class="<?= $s['active'] ? '' : 'inactive' ?>">
    <td><a href="<?= h(url('site', ['id' => $s['id']])) ?>"><?= h($s['name']) ?></a><?= $s['active'] ? '' : ' <span class="tag">' . h(t('Avsluttet')) . '</span>' ?></td>
    <td class="muted"><?= h(trim($s['address'] . ', ' . trim($s['postal_code'] . ' ' . $s['city']), ', ')) ?></td>
    <td class="muted"><?= h(trim($s['contact_name'] . ' ' . $s['contact_phone'])) ?></td>
    <td class="r"><?= (int)$s['devices'] ?></td>
    <td class="nowrap"><?= h(fmt_date($s['first_date'])) ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</div>

<h2><?= t('Utstyr hos kunden') ?></h2>
<div class="card"><?php device_table($devices, ['site', 'pris'], t('Ingen utstyr utplassert hos kunden.')); ?></div>

<div class="card" id="avtaler">
  <div class="cardhead"><h2><?= t('Avtaler') ?></h2><?php if (can('tekniker')): ?><a class="btn small" href="<?= h(url('avtale_rediger', ['kunde' => $id])) ?>"><?= t('Ny avtale') ?></a><?php endif; ?></div>
<?php if (!$contracts): ?><p class="empty"><?= t('Ingen avtaler registrert.') ?></p><?php else: ?>
  <table class="list admin"><thead><tr><th><?= t('Avtale') ?></th><th><?= t('Start') ?></th><th><?= t('Bindingstid') ?></th><th><?= t('Binding til') ?></th><th><?= t('Oppsigelse') ?></th><th><?= t('Avsluttet') ?></th><th></th></tr></thead><tbody>
<?php foreach ($contracts as $k): $bind = (new DateTimeImmutable($k['start_date']))->modify('+' . (int)$k['months'] . ' months')->format('Y-m-d'); ?>
  <tr class="<?= $k['end_date'] ? 'inactive' : '' ?>">
    <td><?= h($k['name']) ?><?php if ($k['notes'] !== ''): ?><div class="desc"><?= h($k['notes']) ?></div><?php endif; ?></td>
    <td class="nowrap"><?= h(fmt_date($k['start_date'])) ?></td>
    <td><?= h(t('%d mnd', (int)$k['months'])) ?></td>
    <td class="nowrap"><?= h(fmt_date($bind)) ?><?= !$k['end_date'] && $bind <= date('Y-m-d', strtotime('+90 days')) ? ' <span class="tag warn">' . h(t('Snart')) . '</span>' : '' ?></td>
    <td><?= h(t('%d mnd', (int)$k['notice_months'])) ?></td>
    <td class="nowrap"><?= h(fmt_date($k['end_date'])) ?: '–' ?></td>
    <td class="r nowrap"><?php if (can('tekniker')): ?><?php if (contract_until($k) > today()): ?><a class="btn small" href="<?= h(url('tillegg', ['avtale' => $k['id']])) ?>"><?= t('Beregn tillegg') ?></a> <?php endif; ?><a class="btn small" href="<?= h(url('avtale_rediger', ['id' => $k['id']])) ?>"><?= t('Rediger') ?></a><?php endif; ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
</div>

<?php if ($additions): ?>
<div class="card">
  <h2><?= t('Tillegg i avtaleperioden') ?></h2>
  <table class="list admin"><thead><tr><th><?= t('Utstyr') ?></th><th><?= t('Avtale') ?></th><th><?= t('Start') ?></th><th><?= t('Fordelt over') ?></th><th class="r"><?= t('Innkjøp') ?></th><th class="r"><?= t('Restverdi i dag') ?></th><th class="r"><?= t('Pris/mnd') ?></th><th></th></tr></thead><tbody>
<?php foreach ($additions as $a):
    $cost = (int)$a['qty'] * (float)$a['unit_cost'];
    $elapsed = $a['start_date'] < today() ? months_between($a['start_date'], today()) : 0; ?>
  <tr class="<?= $elapsed >= (int)$a['months'] ? 'inactive' : '' ?>">
    <td><?= (int)$a['qty'] ?> × <?= h(trim($a['vendor'] . ' ' . $a['model'])) ?><?php if ($a['notes'] !== ''): ?><div class="desc"><?= h($a['notes']) ?></div><?php endif; ?></td>
    <td><?= h($a['contract']) ?></td>
    <td class="nowrap"><?= h(fmt_date($a['start_date'])) ?></td>
    <td><?= h(t('%d mnd', (int)$a['months'])) ?></td>
    <td class="r"><?= h(fmt_price($cost)) ?></td>
    <td class="r"><?= h(fmt_price(addition_book_value($cost, (int)$a['months'], $elapsed))) ?></td>
    <td class="r"><?= h(fmt_price((float)$a['monthly_price'])) ?></td>
    <td class="r"><?php if (can('tekniker')): ?><form class="inline" method="post" action="<?= h(url('tillegg', ['avtale' => $a['contract_id']])) ?>" data-confirm="<?= h(t('Slette tillegget?')) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="slett"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="small danger" type="submit"><?= t('Slett') ?></button></form><?php endif; ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php if ($history): ?>
<div class="card">
  <h2><?= t('Siste hendelser') ?></h2>
  <table class="list admin"><thead><tr><th><?= t('Dato') ?></th><th><?= t('Enhet') ?></th><th><?= t('Site') ?></th><th><?= t('Til') ?></th><th><?= t('Av') ?></th><th><?= t('Kommentar') ?></th></tr></thead><tbody>
<?php foreach ($history as $p): ?>
  <tr>
    <td class="nowrap"><?= h(fmt_date($p['from_date'])) ?></td>
    <td class="mono"><a href="<?= h(url('enhet', ['id' => $p['device_id']])) ?>"><?= h($p['serial']) ?></a></td>
    <td><?= h($p['site']) ?></td>
    <td class="nowrap"><?= h(fmt_date($p['to_date'])) ?: '<span class="tag new">' . h(t('Nå')) . '</span>' ?></td>
    <td class="muted"><?= h($p['user']) ?></td>
    <td class="muted"><?= h(t($p['comment'])) ?></td>
  </tr>
<?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<?php page_foot();
