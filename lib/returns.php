<?php
// NaaS Utleie – returhåndtering og bytte
//
// En retursak åpnes hver gang en enhet tas ut av drift (fra kunde eller fra lager).
// Saken går gjennom:  kontroll → (leverandør/RMA) → lukket
// og enheten følger med:  kontroll → rma → lager/utrangert.
// Alle overganger går via device_place(), så plasseringshistorikken alltid er komplett.
declare(strict_types=1);

/** Merke i historikken for en retursak, f.eks. «Retur #12» / «Return #12». */
function return_tag(int $id): string { return t('Retur #%d', $id); }

function return_get(int $id): ?array {
    return q1('SELECT r.*, d.serial, d.mac, d.status AS device_status, m.name AS model, m.vendor AS model_vendor, t.name AS type,
            c.number AS cust_number, c.name AS customer, s.name AS site,
            nd.serial AS replaced_by_serial, vd.serial AS vendor_replacement_serial, u.name AS user
        FROM returns r JOIN devices d ON d.id = r.device_id JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
        LEFT JOIN customers c ON c.id = r.customer_id LEFT JOIN sites s ON s.id = r.site_id
        LEFT JOIN devices nd ON nd.id = r.replaced_by LEFT JOIN devices vd ON vd.id = r.vendor_replacement
        LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ?', [$id]);
}
function return_open_for_device(int $deviceId): ?array {
    $id = qv("SELECT id FROM returns WHERE device_id = ? AND stage != 'lukket'", [$deviceId]);
    return $id ? return_get((int)$id) : null;
}

/** Kjør $fn i en transaksjon (eller i en som allerede er åpen). Returnerer feilmelding eller null. */
function in_tx(callable $fn): ?string {
    $db = db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $e = $fn();
        if ($e) throw new RuntimeException($e);
        if ($own) $db->commit();
        return null;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        if ($e instanceof PDOException) throw $e;
        return $e->getMessage();
    }
}

/**
 * Åpne retursak og ta enheten ut av drift.
 * $to: kontroll (standard) | lager (OK, rett på lager – saken lukkes) | rma (rett til leverandør) | utrangert (kasseres – saken lukkes)
 * $f: reason, condition, notes, rma_number, vendor, replaced_by
 */
function return_open(int $deviceId, string $date, string $to, array $f): array {
    $id = null;
    $err = in_tx(function () use ($deviceId, $date, $to, $f, &$id) {
        $d = device_get($deviceId);
        if (!$d) return t('Fant ikke enheten.');
        if (!in_array($d['status'], ['utplassert', 'lager'], true)) return t('%1$s er allerede tatt ut av drift (%2$s).', $d['serial'], tv(DEVICE_STATUS, $d['status']));
        if (!isset(RETURN_REASONS[$f['reason'] ?? ''])) return t('Velg årsak.');
        if (!isset(RETURN_CONDITIONS[$f['condition'] ?? 'ukjent'])) return t('Ugyldig tilstand.');
        if (!in_array($to, ['kontroll', 'lager', 'rma', 'utrangert'], true)) return t('Velg hvor enheten skal.');
        if ($to === 'lager' && $d['status'] === 'lager') return t('%s er allerede på lager.', $d['serial']);
        $stage = ['kontroll' => 'kontroll', 'rma' => 'leverandor', 'lager' => 'lukket', 'utrangert' => 'lukket'][$to];
        $outcome = ['lager' => 'lager', 'utrangert' => 'kassert'][$to] ?? null;
        $u = current_user();
        exec_sql('INSERT INTO returns(device_id, customer_id, site_id, opened_date, reason, condition, stage, rma_number, vendor, sent_date, closed_date, outcome, replaced_by, notes, user_id)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $deviceId, $d['customer_id'] ?: null, $d['site_id'] ?: null, $date, $f['reason'], $f['condition'] ?? 'ukjent', $stage,
            trim($f['rma_number'] ?? ''), trim($f['vendor'] ?? ''), $to === 'rma' ? $date : null, $outcome ? $date : null, $outcome,
            $f['replaced_by'] ?? null, trim($f['notes'] ?? ''), $u['id'] ?? null,
        ]);
        $id = (int)db()->lastInsertId();
        $comment = return_tag($id) . ': ' . t(RETURN_REASONS[$f['reason']]) . (trim($f['notes'] ?? '') !== '' ? ' – ' . trim($f['notes']) : '');
        $e = device_place($deviceId, $to, null, $date, $comment);
        if ($e) return $d['serial'] . ': ' . $e;
        audit('opprett', 'retur', $id, 'Retur #' . $id . ' ' . $d['serial'] . ($d['customer'] ? ' fra ' . $d['cust_number'] . ' ' . $d['customer'] : ' fra lager')
            . ' → ' . DEVICE_STATUS[$to] . ' (' . RETURN_REASONS[$f['reason']] . ')');
        return null;
    });
    return [$id, $err];
}

/**
 * Neste steg i en åpen sak.
 * $action: info (bare oppdater RMA-nr/leverandør/tilstand/notat) | ok (kontrollert OK → lager) | send (til leverandør) | kasser | reparert (tilbake fra leverandør → lager)
 *          | erstattet (leverandør sendte ny enhet; $f['new_serial'], $f['new_mac'] registreres på lager, gammel utrangeres)
 *          | kreditert (leverandør krediterte; gammel utrangeres)
 */
function return_step(int $id, string $action, string $date, array $f = []): ?string {
    return in_tx(function () use ($id, $action, $date, $f) {
        $r = return_get($id);
        if (!$r) return t('Fant ikke retursaken.');
        if ($r['stage'] === 'lukket') return t('Saken er allerede lukket.');
        if (!valid_date($date)) return t('Ugyldig dato.');
        $allowed = ['kontroll' => ['info', 'ok', 'send', 'kasser'], 'leverandor' => ['info', 'reparert', 'erstattet', 'kreditert', 'kasser']][$r['stage']];
        if (!in_array($action, $allowed, true)) return t('Handlingen passer ikke for saken nå.');
        $note = trim($f['notes'] ?? '');
        $tag = return_tag($id);
        $set = []; $args = []; $place = null; $summary = '';

        if (isset($f['condition']) && isset(RETURN_CONDITIONS[$f['condition']])) { $set[] = 'condition = ?'; $args[] = $f['condition']; }
        switch ($action) {
            case 'info':
                $set[] = 'rma_number = ?, vendor = ?';
                array_push($args, trim($f['rma_number'] ?? $r['rma_number']), trim($f['vendor'] ?? $r['vendor']));
                $summary = 'oppdatert';
                break;
            case 'ok':
                $place = ['lager', $tag . ': ' . t('kontrollert OK')];
                $set[] = "stage = 'lukket', outcome = 'lager', closed_date = ?"; $args[] = $date;
                $summary = 'kontrollert OK, tilbake på lager';
                break;
            case 'send':
                $set[] = "stage = 'leverandor', sent_date = ?, rma_number = ?, vendor = ?";
                array_push($args, $date, trim($f['rma_number'] ?? ''), trim($f['vendor'] ?? ''));
                $place = ['rma', $tag . ': ' . t('sendt til leverandør') . (trim($f['rma_number'] ?? '') !== '' ? ', RMA ' . trim($f['rma_number']) : '')];
                $summary = 'sendt til leverandør';
                break;
            case 'kasser':
                $place = ['utrangert', $tag . ': ' . t('kassert')];
                $set[] = "stage = 'lukket', outcome = 'kassert', closed_date = ?"; $args[] = $date;
                $summary = 'kassert';
                break;
            case 'reparert':
                $place = ['lager', $tag . ': ' . t('reparert av leverandør')];
                $set[] = "stage = 'lukket', outcome = 'reparert', closed_date = ?"; $args[] = $date;
                $summary = 'reparert, tilbake på lager';
                break;
            case 'kreditert':
                $place = ['utrangert', $tag . ': ' . t('kreditert av leverandør')];
                $set[] = "stage = 'lukket', outcome = 'kreditert', closed_date = ?"; $args[] = $date;
                $summary = 'kreditert av leverandør';
                break;
            case 'erstattet':
                $d = q1('SELECT model_id FROM devices WHERE id = ?', [$r['device_id']]);
                [$mid, $e] = model_resolve($f['new_model'] ?? '', $f['new_model_type'] ?? '', $f['new_model_vendor'] ?? '');
                if ($e) return $e;
                $row = ['model_id' => $mid ?: $d['model_id'], 'serial' => strtoupper(trim($f['new_serial'] ?? '')), 'mac' => $f['new_mac'] ?? '',
                    'asset_tag' => '', 'purchased_on' => '', 'warranty_until' => trim($f['new_warranty'] ?? ''), 'notes' => t('Erstatning fra leverandør for %1$s (%2$s)', $r['serial'], $tag)];
                [$newId, $e] = device_create($row, $date);
                if ($e) return $e;
                $place = ['utrangert', $tag . ': ' . t('erstattet av leverandør med %s', $row['serial'])];
                $set[] = "stage = 'lukket', outcome = 'erstattet', closed_date = ?, vendor_replacement = ?"; array_push($args, $date, $newId);
                $summary = 'erstattet av leverandør med ' . $row['serial'] . ' (lagt på lager)';
                break;
        }
        if ($note !== '') { $set[] = "notes = trim(notes || char(10) || ?)"; $args[] = fmt_date($date) . ': ' . $note; }
        $args[] = $id;
        exec_sql('UPDATE returns SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        if ($place) {
            $e = device_place((int)$r['device_id'], $place[0], null, $date, $place[1] . ($note !== '' ? ' – ' . $note : ''));
            if ($e) return $e;
        }
        audit('endre', 'retur', $id, $tag . ' ' . $r['serial'] . ': ' . $summary);
        return null;
    });
}

/**
 * Bytt en utplassert enhet med en annen. Ny enhet settes inn på samme site, gammel får retursak (koblet til ny).
 * $newId: enhet fra lager. $to: hvor gammel enhet går (kontroll | rma | utrangert | lager).
 */
function device_swap(int $oldId, int $newId, string $date, string $to, array $f): ?string {
    return in_tx(function () use ($oldId, $newId, $date, $to, $f) {
        $old = device_get($oldId); $new = device_get($newId);
        if (!$old || !$new) return t('Fant ikke enheten.');
        if ($old['status'] !== 'utplassert') return t('%s er ikke utplassert.', $old['serial']);
        if ($new['status'] !== 'lager') return t('%1$s er ikke på lager (%2$s).', $new['serial'], tv(DEVICE_STATUS, $new['status']));
        if ($oldId === $newId) return t('Velg en annen enhet.');
        if (!valid_date($date)) return t('Ugyldig dato.');
        $site = (int)$old['site_id'];
        [$rid, $e] = return_open($oldId, $date, $to, $f + ['replaced_by' => $newId]);
        if ($e) return $e;
        $e = device_place($newId, 'utplassert', $site, $date, t('Erstatter %1$s (%2$s)', $old['serial'], return_tag((int)$rid)));
        if ($e) return $new['serial'] . ': ' . $e;
        audit('bytte', 'enhet', $oldId, 'Byttet ' . $old['serial'] . ' med ' . $new['serial'] . ' på ' . $old['cust_number'] . ' ' . $old['customer'] . ' / ' . $old['site']);
        return null;
    });
}

/** Bytter der enheten er involvert: [byttet ut av, erstattet] */
function device_swaps(int $id): array {
    return [
        'erstattet_av' => q1('SELECT r.id AS return_id, r.opened_date, d.id, d.serial FROM returns r JOIN devices d ON d.id = r.replaced_by WHERE r.device_id = ? ORDER BY r.id DESC LIMIT 1', [$id]),
        'erstatter'    => q1('SELECT r.id AS return_id, r.opened_date, d.id, d.serial FROM returns r JOIN devices d ON d.id = r.device_id WHERE r.replaced_by = ? ORDER BY r.id DESC LIMIT 1', [$id]),
        'fra_leverandor_for' => q1('SELECT r.id AS return_id, d.id, d.serial FROM returns r JOIN devices d ON d.id = r.device_id WHERE r.vendor_replacement = ? LIMIT 1', [$id]),
    ];
}

/** Felles skjemafelter for årsak/tilstand/notat. */
function return_fields(array $f, bool $withTarget = true, string $defaultTarget = 'kontroll'): void { ?>
    <label><?= t('Årsak') ?> <?= select('reason', tl(RETURN_REASONS), $f['reason'] ?? '', t('Velg årsak'), 'required') ?></label>
    <label><?= t('Tilstand') ?> <?= select('condition', tl(RETURN_CONDITIONS), $f['condition'] ?? 'ukjent') ?></label>
<?php if ($withTarget): ?>
    <label><?= t('Hvor går enheten?') ?> <?= select('to', tl(['kontroll' => 'Til kontroll (standard)', 'lager' => 'Rett på lager (OK)', 'rma' => 'Rett til leverandør (RMA)', 'utrangert' => 'Kasseres']), $f['to'] ?? $defaultTarget, '', 'id="retto"') ?></label>
    <label class="rmafield"><?= t('RMA-nummer') ?> <input name="rma_number" value="<?= h($f['rma_number'] ?? '') ?>" maxlength="100"></label>
    <label class="rmafield"><?= t('Leverandør') ?> <input name="vendor" value="<?= h($f['vendor'] ?? '') ?>" maxlength="100" placeholder="<?= h(t('Ubiquiti, Fortinet, distributør …')) ?>"></label>
<?php endif; ?>
    <label class="wide"><?= t('Beskrivelse (feil, hva kunden meldte, mangler …)') ?> <input name="notes" value="<?= h($f['notes'] ?? '') ?>" maxlength="1000"></label>
<?php }

/** Retursaker med filtre: stage (apne|kontroll|leverandor|lukket|alle), kunde, reason, outcome, q (serienr/RMA/kunde). */
function return_list(array $f, int $limit = 1000): array {
    $where = []; $args = [];
    $st = $f['stage'] ?? 'apne';
    if ($st === 'apne') $where[] = "r.stage != 'lukket'";
    elseif (isset(RETURN_STAGES[$st])) { $where[] = 'r.stage = ?'; $args[] = $st; }
    if (!empty($f['kunde'])) { $where[] = 'r.customer_id = ?'; $args[] = (int)$f['kunde']; }
    if (isset(RETURN_REASONS[$f['reason'] ?? ''])) { $where[] = 'r.reason = ?'; $args[] = $f['reason']; }
    if (isset(RETURN_OUTCOMES[$f['outcome'] ?? ''])) { $where[] = 'r.outcome = ?'; $args[] = $f['outcome']; }
    if (($v = trim($f['q'] ?? '')) !== '') {
        $where[] = '(d.serial LIKE ? OR r.rma_number LIKE ? OR r.vendor LIKE ? OR c.name LIKE ? OR c.number = ?)';
        array_push($args, "%$v%", "%$v%", "%$v%", "%$v%", $v);
    }
    return q('SELECT r.*, d.serial, d.mac, m.vendor AS model_vendor, m.name AS model, t.name AS type, c.number AS cust_number, c.name AS customer, s.name AS site,
            nd.serial AS replaced_by_serial, vd.serial AS vendor_replacement_serial,
            CAST(julianday(COALESCE(r.closed_date, date(\'now\', \'localtime\'))) - julianday(r.opened_date) AS INTEGER) AS days
        FROM returns r JOIN devices d ON d.id = r.device_id JOIN models m ON m.id = d.model_id JOIN device_types t ON t.id = m.type_id
        LEFT JOIN customers c ON c.id = r.customer_id LEFT JOIN sites s ON s.id = r.site_id
        LEFT JOIN devices nd ON nd.id = r.replaced_by LEFT JOIN devices vd ON vd.id = r.vendor_replacement'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.opened_date DESC, r.id DESC LIMIT ' . $limit, $args);
}

function return_stage_tag(array $r): string {
    if ($r['stage'] === 'kontroll') return '<span class="tag chg">' . h(t('Til kontroll')) . '</span>';
    if ($r['stage'] === 'leverandor') return '<span class="tag warn">' . h(t('Hos leverandør')) . '</span>';
    $cls = ['lager' => 'new', 'reparert' => 'new', 'erstattet' => '', 'kreditert' => '', 'kassert' => 'gone'][$r['outcome']] ?? '';
    return '<span class="tag ' . $cls . '">' . h(isset(RETURN_OUTCOMES[$r['outcome']]) ? t(RETURN_OUTCOMES[$r['outcome']]) : t('Lukket')) . '</span>';
}

/** Les skjemafelter for retur fra POST. */
function return_post(): array {
    return ['reason' => post('reason'), 'condition' => post('condition', 'ukjent'), 'to' => post('to', 'kontroll'),
        'rma_number' => post('rma_number'), 'vendor' => post('vendor'), 'notes' => post('notes')];
}
