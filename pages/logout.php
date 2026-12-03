<?php
// Utlogging (kun POST, så en lenke ikke kan logge noen ut)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect(url('login'));
