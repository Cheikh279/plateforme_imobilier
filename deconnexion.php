<?php
require_once __DIR__ . '/includes/functions.php';
audit('deconnexion');
$_SESSION = [];
session_destroy();
session_start();
flash('info', 'Vous êtes déconnecté.');
redirect('/');
