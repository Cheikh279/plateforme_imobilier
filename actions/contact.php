<?php
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) redirect('/annonces.php');

$tid = (int) ($_POST['terrain_id'] ?? 0);
$msg = trim($_POST['message'] ?? '');
if ($msg === '') { flash('erreur','Message vide.'); redirect('/annonce.php?id='.$tid); }

$t = db()->prepare('SELECT vendeur_id, titre FROM terrains WHERE id=?'); $t->execute([$tid]); $t = $t->fetch();
$u = current_user();
$nom   = $u ? trim($u['prenom'].' '.$u['nom']) : 'Visiteur';
$email = $u['email'] ?? '';

db()->prepare('INSERT INTO messages (terrain_id,expediteur_id,destinataire_id,nom,email,contenu) VALUES (?,?,?,?,?,?)')
   ->execute([$tid, $u['id'] ?? null, $t['vendeur_id'] ?? null, $nom, $email, $msg]);

if (!empty($t['vendeur_id'])) {
    notifier((int)$t['vendeur_id'], 'Nouveau message', 'Un acheteur vous a contacté au sujet de « '.$t['titre'].' ».', 'info');
}
flash('succes', 'Votre message a été envoyé au vendeur.');
redirect('/annonce.php?id=' . $tid);
