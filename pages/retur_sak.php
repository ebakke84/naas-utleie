<?php
// Én retursak: detaljer, neste steg og historikk
$id = (int)($_REQUEST['id'] ?? 0);
$r = return_get($id);
if (!$r) { http_response_code(404); page_head('Fant ikke retursaken', 'retur'); echo '<div class="card"><p>Fant ikke retursaken.</p></div>'; page_foot(); exit; }
$errs = [];
$f = ['date' => today(), 'condition' => $r['condition'], 'notes' => '', 'rma_number' => $r['rma_number'], 'vendor' => $r['vendor'] ?: (string)$r['model_vendor'],
    'new_serial' => '', 'new_mac' => '', 'new_model_id' => '', 'new_warranty' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!can('tekniker')) { http_response_code(403); exit('Ingen tilgang.'); }
    foreach (array_keys($f) as $k) $f[$k] = post($k);
    $action = post('action');
    if ($f['date'] > today()) $errs[] = 'Datoen kan ikke være fram i tid.';
    elseif ($action === 'erstattet' && $f['new_serial'] === '') $errs[] = 'Skriv serienummeret på enheten leverandøren sendte.';
    else {
        $e = return_step($id, $action, $f['date'], $f);
        if ($e) $errs[] = $e;
        else {
            $msg = ['info' => 'Saken er oppdatert.', 'ok' => $r['serial'] . ' er kontrollert og lagt tilbake på lager.', 'send' => $r['serial'] . ' er registrert sendt til leverandør.',
                'kasser' => $r['serial'] . ' er kassert.', 'reparert' => $r['serial'] . ' er reparert og lagt på lager.', 'kreditert' => 'Saken er lukket som kreditert.',
                'erstattet' => 'Erstatningsenheten ' . strtoupper($f['new_serial']) . ' er lagt på lager.'][$action] ?? 'Lagret.';
            flash($msg);
            redirect(url('retur_sak', ['id' => $id]));
        }
    }
}
$log = q("SELECT * FROM audit WHERE entity = 'retur' AND entity_id = ? ORDER BY id DESC", [$id]);
$hist = q("SELECT p.*, u.name AS user FROM placements p LEFT JOIN users u ON u.id = p.user_id WHERE p.device_id = ? AND p.comment LIKE ? ORDER BY p.from_date, p.id",
    [$r['device_id'], 'Retur #' . $id . ':%']);
$open = $r['stage'] !== 'lukket';

page_head('Retur #' . $id, 'retur', $r['serial'] . ' – ' . $r['type'] . ' ' . $r['model']);
?>
<div class="crumb"><a href="<?= h(url('retur')) ?>">Retur</a> / #<?= $id ?></div>
<div class="card">
  <div class="cardhead">
    <h2>Retur #<?= $id ?> <?= return_stage_tag($r) ?></h2>
    <div class="bar noprint"><button type="button" data-print>Skriv ut</button></div>
  </div>
  <dl class="kv">
    <div><dt>Enhet</dt><dd><a class="mono" href="<?= h(url('enhet', ['id' => $r['device_id']])) ?>"><?= h($r['serial']) ?></a> <?= status_tag($r['device_status']) ?></dd></div>
    <div><dt>Modell</dt><dd><?= h($r['type'] . ' – ' . trim($r['model_vendor'] . ' ' . $r['model'])) ?></dd></div>
    <div><dt>MAC</dt><dd class="mono"><?= h($r['mac']) ?: '–' ?></dd></div>
    <div><dt>Fra</dt><dd><?php if ($r['customer_id']): ?><a href="<?= h(url('kunde', ['id' => $r['customer_id']])) ?>"><?= h($r['cust_number'] . ' ' . $r['customer']) ?></a><?php if ($r['site_id']): ?> / <a href="<?= h(url('site', ['id' => $r['site_id']])) ?>"><?= h($r['site']) ?></a><?php endif; ?><?php else: ?>Lager<?php endif; ?></dd></div>
    <div><dt>Mottatt</dt><dd><?= h(fmt_date($r['opened_date'])) ?><?= $r['user'] ? ' <span class="muted">av ' . h($r['user']) . '</span>' : '' ?></dd></div>
    <div><dt>Årsak</dt><dd><?= h(RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></dd></div>
    <div><dt>Tilstand</dt><dd><?= h(RETURN_CONDITIONS[$r['condition']] ?? $r['condition']) ?></dd></div>
    <?php if ($r['replaced_by']): ?><div><dt>Erstattet hos kunden av</dt><dd><a class="mono" href="<?= h(url('enhet', ['id' => $r['replaced_by']])) ?>"><?= h($r['replaced_by_serial']) ?></a></dd></div><?php endif; ?>
    <?php if ($r['sent_date'] || $r['rma_number'] !== '' || $r['vendor'] !== ''): ?>
    <div><dt>Leverandør / RMA-nr</dt><dd><?= h($r['vendor']) ?: '–' ?> <span class="mono"><?= h($r['rma_number']) ?></span></dd></div>
    <div><dt>Sendt</dt><dd><?= h(fmt_date($r['sent_date'])) ?: '–' ?></dd></div>
    <?php endif; ?>
    <?php if (!$open): ?><div><dt>Lukket</dt><dd><?= h(fmt_date($r['closed_date'])) ?> – <?= h(RETURN_OUTCOMES[$r['outcome']] ?? '') ?></dd></div><?php endif; ?>
    <?php if ($r['vendor_replacement']): ?><div><dt>Erstatning fra leverandør</dt><dd><a class="mono" href="<?= h(url('enhet', ['id' => $r['vendor_replacement']])) ?>"><?= h($r['vendor_replacement_serial']) ?></a></dd></div><?php endif; ?>
  </dl>
  <?php if ($r['notes'] !== ''): ?><p class="notes"><?= nl2br(h($r['notes'])) ?></p><?php endif; ?>
</div>

<?php if ($open && can('tekniker')): ?>
<form class="card noprint" method="post" action="<?= h(url('retur_sak', ['id' => $id])) ?>">
  <h2>Neste steg</h2>
  <?= csrf_field() ?>
  <?php if ($errs): ?><div class="flash err"><?= implode('<br>', array_map('h', $errs)) ?></div><?php endif; ?>
  <div class="grid">
    <label>Dato <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
    <label>Tilstand <?= select('condition', RETURN_CONDITIONS, $f['condition']) ?></label>
    <label>Leverandør <input name="vendor" value="<?= h($f['vendor']) ?>" maxlength="100"></label>
    <label>RMA-nummer <input name="rma_number" value="<?= h($f['rma_number']) ?>" maxlength="100"></label>
    <label class="wide">Notat (legges til saken) <input name="notes" value="<?= h($f['notes']) ?>" maxlength="1000" placeholder="F.eks. «Testet, PoE-port 3 død» eller «Sendt med Bring, sporingsnr …»"></label>
  </div>
  <div class="form-actions">
<?php if ($r['stage'] === 'kontroll'): ?>
    <button class="primary" type="submit" name="action" value="ok">Kontrollert OK – til lager</button>
    <button type="submit" name="action" value="send">Send til leverandør (RMA)</button>
    <button type="submit" name="action" value="kasser" data-confirm="Kassere <?= h($r['serial']) ?>? Enheten settes som utrangert.">Kasser</button>
<?php else: ?>
    <button class="primary" type="submit" name="action" value="reparert">Mottatt reparert – til lager</button>
    <button type="submit" name="action" value="kreditert">Kreditert</button>
    <button type="submit" name="action" value="kasser" data-confirm="Kassere <?= h($r['serial']) ?>? Enheten settes som utrangert.">Kasser</button>
<?php endif; ?>
    <button type="submit" name="action" value="info">Bare lagre</button>
  </div>
</form>
<?php if ($r['stage'] === 'leverandor'): ?>
<form class="card noprint" method="post" action="<?= h(url('retur_sak', ['id' => $id])) ?>">
  <h2>Leverandøren sendte en ny enhet</h2>
  <p class="muted small">Den nye enheten registreres på lager og kobles til saken. <?= h($r['serial']) ?> settes som utrangert.</p>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="erstattet">
  <input type="hidden" name="condition" value="<?= h($f['condition']) ?>">
  <input type="hidden" name="rma_number" value="<?= h($f['rma_number']) ?>">
  <input type="hidden" name="vendor" value="<?= h($f['vendor']) ?>">
  <div class="grid">
    <label>Dato mottatt <input type="date" name="date" value="<?= h($f['date']) ?>" max="<?= h(today()) ?>" required></label>
    <label>Nytt serienummer <input name="new_serial" value="<?= h($f['new_serial']) ?>" maxlength="64" required class="mono"></label>
    <label>MAC <input name="new_mac" value="<?= h($f['new_mac']) ?>" maxlength="20" class="mono"></label>
    <label>Modell <?= select('new_model_id', model_options(), $f['new_model_id'], 'Samme som før') ?></label>
    <label>Garanti til <input type="date" name="new_warranty" value="<?= h($f['new_warranty']) ?>"></label>
    <label class="wide">Notat <input name="notes" maxlength="1000"></label>
  </div>
  <div class="form-actions"><button class="primary" type="submit">Registrer erstatning</button></div>
</form>
<?php endif; ?>
<?php endif; ?>

<div class="card">
  <h2>Historikk</h2>
  <ol class="timeline">
<?php foreach (array_reverse($hist) as $i => $p): ?>
    <li class="<?= $i === 0 && !$p['to_date'] ? 'now' : '' ?>">
      <div class="what"><?= status_tag($p['status']) ?></div>
      <div class="when"><?= h(fmt_date($p['from_date'])) ?><?= $p['user'] ? ' · ' . h($p['user']) : '' ?></div>
      <div class="muted"><?= h(preg_replace('/^Retur #\d+: /', '', $p['comment'])) ?></div>
    </li>
<?php endforeach; ?>
  </ol>
  <?php if ($log && can('admin')): ?>
  <details><summary>Revisjonslogg (<?= count($log) ?>)</summary>
    <table class="list admin"><tbody>
<?php foreach ($log as $a): ?>
      <tr><td class="nowrap"><?= h(fmt_dt($a['ts'])) ?></td><td><?= h($a['user_name']) ?></td><td><?= h($a['summary']) ?></td></tr>
<?php endforeach; ?>
    </tbody></table>
  </details>
  <?php endif; ?>
</div>
<?php page_foot();
