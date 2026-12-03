<?php
// NaaS Utleie – utstyr: plassering, flytting og historikk
declare(strict_types=1);

/** Enhet med modell, type, site og kunde. */
function device_get(int $id): ?array {
    return q1('SELECT d.*, m.name AS model, m.vendor, m.sku, m.monthly_price, t.name AS type, t.id AS type_id,
            s.name AS site, s.customer_id, c.number AS cust_number, c.name AS customer
        FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
        LEFT JOIN sites s ON s.id = d.site_id LEFT JOIN customers c ON c.id = s.customer_id
        WHERE d.id = ?', [$id]);
}

/** Felles SELECT for lister over enheter. */
const DEVICE_LIST_SQL = 'SELECT d.id, d.serial, d.mac, d.asset_tag, d.status, d.since, d.site_id,
        m.name AS model, m.vendor, m.sku, m.monthly_price, t.name AS type,
        s.name AS site, c.id AS customer_id, c.number AS cust_number, c.name AS customer
    FROM devices d JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
    LEFT JOIN sites s ON s.id = d.site_id LEFT JOIN customers c ON c.id = s.customer_id';

/**
 * Sett ny plassering/status for en enhet. Lukker åpen historikkrad og åpner en ny – i én transaksjon.
 * $status: lager|utplassert|rma|utrangert. $siteId kreves for utplassert, ellers null.
 * Returnerer feilmelding eller null.
 */
function device_place(int $deviceId, string $status, ?int $siteId, string $date, string $comment = ''): ?string {
    if (!isset(DEVICE_STATUS[$status])) return t('Ugyldig status.');
    if (!valid_date($date)) return t('Ugyldig dato.');
    if ($status === 'utplassert' && !$siteId) return t('Velg site.');
    if ($status !== 'utplassert') $siteId = null;

    $db = db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $d = device_get($deviceId);
        if (!$d) throw new RuntimeException(t('Fant ikke enheten.'));
        if ($siteId) {
            $s = q1('SELECT s.id, s.active, c.status FROM sites s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?', [$siteId]);
            if (!$s) throw new RuntimeException(t('Fant ikke siten.'));
            if (!$s['active'] || $s['status'] !== 'aktiv') throw new RuntimeException(t('Siten eller kunden er avsluttet.'));
        }
        if ($d['status'] === $status && (int)$d['site_id'] === (int)$siteId) throw new RuntimeException(t('Enheten står allerede der.'));
        $open = q1('SELECT id, from_date FROM placements WHERE device_id = ? AND to_date IS NULL', [$deviceId]);
        if ($open && $date < $open['from_date']) {
            throw new RuntimeException(t('Datoen kan ikke være før forrige plassering startet (%s).', fmt_date($open['from_date'])));
        }
        if ($open) exec_sql('UPDATE placements SET to_date = ? WHERE id = ?', [$date, $open['id']]);
        $u = current_user();
        exec_sql('INSERT INTO placements(device_id, status, site_id, from_date, user_id, comment) VALUES(?,?,?,?,?,?)',
            [$deviceId, $status, $siteId, $date, $u['id'] ?? null, $comment]);
        exec_sql('UPDATE devices SET status = ?, site_id = ?, since = ? WHERE id = ?', [$status, $siteId, $date, $deviceId]);
        $after = device_get($deviceId);
        $from = $d['status'] === 'utplassert' ? $d['cust_number'] . ' ' . $d['customer'] . ' / ' . $d['site'] : DEVICE_STATUS[$d['status']];
        $to = $status === 'utplassert' ? $after['cust_number'] . ' ' . $after['customer'] . ' / ' . $after['site'] : DEVICE_STATUS[$status];
        $action = $d['status'] === 'utplassert' && $status === 'utplassert' ? 'flytt' : ($status === 'utplassert' ? 'utplasser' : 'hent_inn');
        audit($action, 'enhet', $deviceId, $d['serial'] . ': ' . $from . ' → ' . $to . ($comment !== '' ? ' (' . $comment . ')' : ''),
            ['status' => $d['status'], 'site_id' => $d['site_id']], ['status' => $status, 'site_id' => $siteId]);
        if ($own) $db->commit();
        return null;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        if ($e instanceof PDOException) throw $e;
        return $e->getMessage();
    }
}

/** Registrer ny enhet (status lager). Returnerer [id, null] eller [null, feil]. */
function device_create(array $f, string $date): array {
    $err = device_validate($f);
    if ($err) return [null, $err];
    if (!valid_date($date)) return [null, t('Ugyldig dato.')];
    $db = db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        exec_sql('INSERT INTO devices(model_id, serial, mac, asset_tag, status, since, purchased_on, warranty_until, notes) VALUES(?,?,?,?,?,?,?,?,?)',
            [$f['model_id'], $f['serial'], $f['mac'], $f['asset_tag'], 'lager', $date, $f['purchased_on'] ?: null, $f['warranty_until'] ?: null, $f['notes']]);
        $id = (int)$db->lastInsertId();
        $u = current_user();
        exec_sql('INSERT INTO placements(device_id, status, site_id, from_date, user_id, comment) VALUES(?,?,?,?,?,?)',
            [$id, 'lager', null, $date, $u['id'] ?? null, 'Registrert']);
        audit('opprett', 'enhet', $id, 'Registrert ' . $f['serial'], null, $f);
        if ($own) $db->commit();
        return [$id, null];
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        if ($e instanceof PDOException && str_contains($e->getMessage(), 'UNIQUE')) return [null, t('Serienummeret %s finnes allerede.', $f['serial'])];
        throw $e;
    }
}

/** Valider og normaliser felter for en enhet. Endrer $f. */
function device_validate(array &$f): ?string {
    $f['serial'] = strtoupper(trim($f['serial'] ?? ''));
    if ($f['serial'] === '') return t('Serienummer mangler.');
    if (!preg_match('/^[A-Z0-9._\/-]{3,64}$/', $f['serial'])) return t('Serienummeret kan bare ha bokstaver, tall og . _ / -');
    $mac = norm_mac($f['mac'] ?? '');
    if ($mac === null) return t('MAC-adressen må ha 12 heksadesimale tegn.');
    $f['mac'] = $mac;
    if (!q1('SELECT id FROM models WHERE id = ?', [(int)($f['model_id'] ?? 0)])) return t('Velg modell.');
    $f['model_id'] = (int)$f['model_id'];
    foreach (['purchased_on', 'warranty_until'] as $k) {
        $f[$k] = trim($f[$k] ?? '');
        if ($f[$k] !== '' && !valid_date($f[$k])) return t('Ugyldig dato.');
    }
    $f['asset_tag'] = trim($f['asset_tag'] ?? '');
    $f['notes'] = trim($f['notes'] ?? '');
    return null;
}

/** Historikk for en enhet, nyeste først. */
function device_history(int $id): array {
    return q('SELECT p.*, s.name AS site, c.id AS customer_id, c.number AS cust_number, c.name AS customer, u.name AS user
        FROM placements p LEFT JOIN sites s ON s.id = p.site_id LEFT JOIN customers c ON c.id = s.customer_id
        LEFT JOIN users u ON u.id = p.user_id WHERE p.device_id = ? ORDER BY p.from_date DESC, p.id DESC', [$id]);
}

/** Modeller gruppert for <select>: id => "Type – Produsent Modell" */
function model_options(bool $activeOnly = true): array {
    $o = [];
    foreach (q('SELECT m.id, m.vendor, m.name, t.name AS type FROM models m JOIN device_types t ON t.id = m.type_id'
        . ($activeOnly ? ' WHERE m.active = 1' : '') . ' ORDER BY t.sort, t.name, m.vendor, m.name') as $m) {
        $o[$m['id']] = t($m['type']) . ' – ' . trim($m['vendor'] . ' ' . $m['name']);
    }
    return $o;
}

/** Aktive siter for <select>: id => "123456 Kunde / Site" */
function site_options(): array {
    $o = [];
    foreach (q("SELECT s.id, s.name, c.number, c.name AS customer FROM sites s JOIN customers c ON c.id = s.customer_id
        WHERE s.active = 1 AND c.status = 'aktiv' ORDER BY c.number, s.name") as $s) {
        $o[$s['id']] = $s['number'] . ' ' . $s['customer'] . ' / ' . $s['name'];
    }
    return $o;
}

/** Antall utplasserte enheter per type for en kunde eller site. */
function count_by_type(string $where, array $args): array {
    return q("SELECT t.name AS type, COUNT(*) AS n FROM devices d JOIN models m ON m.id = d.model_id
        JOIN device_types t ON t.id = m.type_id JOIN sites s ON s.id = d.site_id
        WHERE d.status = 'utplassert' AND $where GROUP BY t.id ORDER BY t.sort, t.name", $args);
}

/** Tabell over enheter. $cols: hvilke ekstra kolonner (kunde, site, status, pris, velg). */
function device_table(array $rows, array $cols = ['kunde', 'status'], string $empty = ''): void {
    if ($empty === '') $empty = t('Ingen enheter.');
    if (!$rows) { echo '<p class="empty">' . h($empty) . '</p>'; return; }
    $sel = in_array('velg', $cols, true); ?>
<div class="scroll"><table class="list">
<thead><tr>
<?php if ($sel): ?><th class="chk"><input type="checkbox" data-checkall aria-label="<?= h(t('Velg alle')) ?>"></th><?php endif; ?>
<th><?= t('Type') ?></th><th><?= t('Modell') ?></th><th><?= t('Serienummer') ?></th><th>MAC</th>
<?php if (in_array('kunde', $cols, true)): ?><th><?= t('Kunde / site') ?></th><?php endif; ?>
<?php if (in_array('site', $cols, true)): ?><th><?= t('Site') ?></th><?php endif; ?>
<?php if (in_array('status', $cols, true)): ?><th><?= t('Status') ?></th><?php endif; ?>
<th><?= t('Siden') ?></th>
<?php if (in_array('pris', $cols, true)): ?><th class="r"><?= t('Pris/mnd') ?></th><?php endif; ?>
</tr></thead><tbody>
<?php foreach ($rows as $d): ?>
<tr>
<?php if ($sel): ?><td class="chk"><input type="checkbox" name="devices[]" value="<?= (int)$d['id'] ?>" aria-label="<?= h(t('Velg %s', $d['serial'])) ?>"></td><?php endif; ?>
<td><?= h(t($d['type'])) ?></td>
<td><?= h(trim($d['vendor'] . ' ' . $d['model'])) ?></td>
<td class="mono"><a href="<?= h(url('enhet', ['id' => $d['id']])) ?>"><?= h($d['serial']) ?></a></td>
<td class="mono muted"><?= h($d['mac']) ?></td>
<?php if (in_array('kunde', $cols, true)): ?><td><?php if ($d['site_id']): ?><a href="<?= h(url('kunde', ['id' => $d['customer_id']])) ?>"><?= h($d['cust_number'] . ' ' . $d['customer']) ?></a> <span class="muted">/</span> <a href="<?= h(url('site', ['id' => $d['site_id']])) ?>"><?= h($d['site']) ?></a><?php else: ?><span class="muted">–</span><?php endif; ?></td><?php endif; ?>
<?php if (in_array('site', $cols, true)): ?><td><a href="<?= h(url('site', ['id' => $d['site_id']])) ?>"><?= h($d['site']) ?></a></td><?php endif; ?>
<?php if (in_array('status', $cols, true)): ?><td><?= status_tag($d['status']) ?></td><?php endif; ?>
<td class="nowrap"><?= h(fmt_date($d['since'])) ?></td>
<?php if (in_array('pris', $cols, true)): ?><td class="r"><?= h(fmt_price($d['monthly_price'] !== null ? (float)$d['monthly_price'] : null)) ?></td><?php endif; ?>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php }

const AGE_BASIS = [
    'kunde'    => 'Tid hos kunden',
    'site'     => 'Tid på siten',
    'innkjopt' => 'Alder fra innkjøp',
];

/**
 * Utplasserte enheter med hvor lenge de har stått ute.
 * basis: kunde (sammenhengende hos samme kunde, også om den er flyttet mellom kundens siter) | site | innkjopt.
 * Returnerer rader med 'start' (dato) og 'years' (desimal), eldst først.
 */
function device_ages(string $basis, int $typeId = 0, int $custId = 0): array {
    $where = ["d.status = 'utplassert'"]; $args = [];
    if ($typeId) { $where[] = 't.id = ?'; $args[] = $typeId; }
    if ($custId) { $where[] = 'c.id = ?'; $args[] = $custId; }
    $rows = q(str_replace('SELECT d.id,', 'SELECT d.purchased_on, d.warranty_until, d.id,', DEVICE_LIST_SQL) . ' WHERE ' . implode(' AND ', $where), $args);
    if (!$rows) return [];

    $starts = [];
    if ($basis === 'kunde' || $basis === 'innkjopt') {
        // Gå bakover i historikken så lenge enheten sto hos samme kunde
        $hist = [];
        foreach (q("SELECT p.device_id, p.status, p.from_date, s.customer_id FROM placements p LEFT JOIN sites s ON s.id = p.site_id
                WHERE p.device_id IN (SELECT id FROM devices WHERE status = 'utplassert') ORDER BY p.device_id, p.from_date DESC, p.id DESC") as $p) {
            $hist[$p['device_id']][] = $p;
        }
        foreach ($rows as $d) {
            $start = $d['since'];
            if ($basis === 'innkjopt') {
                $first = end($hist[$d['id']]);
                $start = $d['purchased_on'] ?: ($first['from_date'] ?? $d['since']);
            } else {
                foreach ($hist[$d['id']] ?? [] as $p) {
                    if ($p['status'] !== 'utplassert' || (int)$p['customer_id'] !== (int)$d['customer_id']) break;
                    $start = $p['from_date'];
                }
            }
            $starts[$d['id']] = $start;
        }
    }
    $now = new DateTimeImmutable(today());
    foreach ($rows as &$d) {
        $d['start'] = $starts[$d['id']] ?? $d['since'];
        $s = new DateTimeImmutable($d['start']);
        $d['years'] = $s < $now ? $s->diff($now)->days / 365.25 : 0.0;
    }
    unset($d);
    usort($rows, fn($a, $b) => [$a['start'], $a['serial']] <=> [$b['start'], $b['serial']]);
    return $rows;
}

function fmt_years(float $y): string { return t('%s år', fmt_num($y, 1)); }
