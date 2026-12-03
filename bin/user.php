<?php
// Oppretter en bruker eller setter nytt passord fra kommandolinjen.
// Kjør som samme bruker som PHP-FPM-poolen, slik at databasen får riktig eier:
//   sudo -u naasutleie php /var/www/naasutleie/bin/user.php --email ola@firma.no --name "Ola Nordmann" [--role admin]
// Passordet leses fra terminalen (eller to linjer på stdin).
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/core.php';

$o = getopt('', ['email:', 'name:', 'role:', 'has-admin']);
if (isset($o['has-admin'])) { echo (int)qv("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"), "\n"; exit(0); }
$email = strtolower(trim((string)($o['email'] ?? '')));
$role = (string)($o['role'] ?? 'admin');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Bruk: --email ADRESSE [--name NAVN] [--role admin|tekniker|les]\n"); exit(1); }
if (!isset(ROLES[$role])) { fwrite(STDERR, "Ugyldig rolle: $role\n"); exit(1); }

function ask(string $prompt): string {
    fwrite(STDOUT, $prompt);
    $tty = stream_isatty(STDIN);
    if ($tty) shell_exec('stty -echo');
    $v = rtrim((string)fgets(STDIN), "\r\n");
    if ($tty) { shell_exec('stty echo'); fwrite(STDOUT, "\n"); }
    return $v;
}

$pw = ask('Passord (minst 12 tegn): ');
if (strlen($pw) < 12) { fwrite(STDERR, "For kort passord.\n"); exit(1); }
if (ask('Gjenta passord: ') !== $pw) { fwrite(STDERR, "Passordene er ikke like.\n"); exit(1); }

$u = q1('SELECT * FROM users WHERE email = ?', [$email]);
if ($u) {
    exec_sql('UPDATE users SET pw_hash = ?, active = 1, role = ?' . (isset($o['name']) ? ', name = ?' : '') . ' WHERE id = ?',
        array_merge([password_hash($pw, PASSWORD_DEFAULT), $role], isset($o['name']) ? [$o['name']] : [], [$u['id']]));
    audit('endre', 'bruker', (int)$u['id'], 'Passord satt fra kommandolinjen for ' . $email);
    fwrite(STDOUT, "Oppdatert: $email (" . ROLES[$role] . ")\n");
} else {
    $name = trim((string)($o['name'] ?? '')) ?: $email;
    exec_sql('INSERT INTO users(name, email, role, pw_hash) VALUES(?,?,?,?)', [$name, $email, $role, password_hash($pw, PASSWORD_DEFAULT)]);
    audit('opprett', 'bruker', (int)db()->lastInsertId(), 'Opprettet fra kommandolinjen: ' . $email);
    fwrite(STDOUT, "Opprettet: $email (" . ROLES[$role] . ")\n");
}
exec_sql('DELETE FROM login_attempts');
