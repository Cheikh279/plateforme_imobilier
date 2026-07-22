<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) redirect('/dashboard/');
$u = current_user();
$id = (int) ($_POST['id'] ?? 0);

$t = db()->prepare('SELECT vendeur_id, reference FROM terrains WHERE id=?'); $t->execute([$id]); $t = $t->fetch();
if ($t && ($t['vendeur_id'] == $u['id'] || $u['role'] === 'admin')) {
    db()->prepare('DELETE FROM terrains WHERE id=?')->execute([$id]);   // cascade medias/docs/historique
    audit('supprimer_terrain', $t['reference']);
    flash('succes', 'Annonce supprimée.');
} else {
    flash('erreur', 'Action non autorisée.');
}
redirect('/dashboard/');
