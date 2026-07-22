<?php
require_once __DIR__ . '/common.php';
require_login();
$u = current_user();
require __DIR__ . '/' . $u['role'] . '.php';
