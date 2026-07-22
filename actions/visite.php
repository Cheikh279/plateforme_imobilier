<?php
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) redirect('/annonces.php');

$tid   = (int) ($_POST['terrain_id'] ?? 0);
$date  = $_POST['date_souhaitee'] ?? null;
$msg   = trim($_POST['message'] ?? '');
$u     = current_user();

$t = db()->prepare('SELECT vendeur_id, titre FROM terrains WHERE id=?'); $t->execute([$tid]); $t = $t->fetch();
if (!$t) { flash('erreur','Terrain introuvable.'); redirect('/annonces.php'); }

$nom = $u ? trim($u['prenom'].' '.$u['nom']) : trim($_POST['nom'] ?? 'Visiteur');
$tel = $u['telephone'] ?? trim($_POST['telephone'] ?? '');

db()->prepare('INSERT INTO visites (terrain_id,user_id,nom,telephone,date_souhaitee,message) VALUES (?,?,?,?,?,?)')
   ->execute([$tid, $u['id'] ?? null, $nom, $tel, $date ?: null, $msg]);

if (!empty($t['vendeur_id'])) {
    notifier((int)$t['vendeur_id'], 'Demande de visite', "$nom souhaite visiter « {$t['titre']} ».", 'info', '/dashboard/');
}
if ($u) notifier((int)$u['id'], 'Visite demandée', "Votre demande de visite pour « {$t['titre']} » a été transmise.", 'succes');
audit('demande_visite', 'terrain #'.$tid);
flash('succes', 'Votre demande de visite a été envoyée au vendeur.');
redirect('/annonce.php?id=' . $tid);
