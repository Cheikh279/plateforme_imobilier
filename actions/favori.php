<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) redirect('/annonces.php');

$uid = (int) current_user()['id'];
$tid = (int) ($_POST['terrain_id'] ?? 0);

$chk = db()->prepare('SELECT id FROM favoris WHERE user_id=? AND terrain_id=?');
$chk->execute([$uid, $tid]);
if ($row = $chk->fetch()) {
    db()->prepare('DELETE FROM favoris WHERE id=?')->execute([$row['id']]);
    flash('info', 'Retiré de vos favoris.');
} else {
    db()->prepare('INSERT INTO favoris (user_id,terrain_id) VALUES (?,?)')->execute([$uid, $tid]);
    flash('succes', 'Ajouté à vos favoris.');
}
redirect('/annonce.php?id=' . $tid);
