<?php
// Utlogging (kun POST, så en lenke ikke kan logge noen ut). Språket beholdes på innloggingssiden.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $l = lang();
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['lang'] = $l;
}
redirect(url('login'));
