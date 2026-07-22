<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) redirect('/sites.php');

$sid = (int) ($_POST['site_id'] ?? 0);
$x   = (float) ($_POST['x'] ?? -1);
$y   = (float) ($_POST['y'] ?? -1);
$msg = trim($_POST['message'] ?? '');
$u   = current_user();

$site = db()->prepare("SELECT id, nom, vendeur_id FROM sites WHERE id=? AND mode='plan'");
$site->execute([$sid]); $site = $site->fetch();
if (!$site || $x < 0 || $x > 100 || $y < 0 || $y > 100) { flash('erreur','Position invalide.'); redirect('/sites.php'); }

db()->prepare('INSERT INTO plan_demandes (site_id,user_id,nom,telephone,x,y,message,statut) VALUES (?,?,?,?,?,?,?,?)')
   ->execute([$sid, (int)$u['id'], trim($u['prenom'].' '.$u['nom']), $u['telephone'] ?? '', $x, $y, $msg, 'demande']);

if ($site['vendeur_id']) {
    notifier((int)$site['vendeur_id'], 'Nouvelle demande de parcelle',
        trim($u['prenom'].' '.$u['nom']) . ' souhaite une parcelle sur « ' . $site['nom'] . ' » (position ' . round($x,1) . '% / ' . round($y,1) . '%).',
        'info', '/site.php?id=' . $sid);
}
notifier((int)$u['id'], 'Demande envoyée', 'Votre demande de parcelle sur « ' . $site['nom'] . ' » a été transmise au vendeur.', 'succes', '/site.php?id=' . $sid);
audit('demande_parcelle', 'site #' . $sid . ' @' . round($x,1) . '/' . round($y,1));
flash('succes', 'Votre demande a été envoyée au vendeur. Il vous répondra pour cette parcelle.');
redirect('/site.php?id=' . $sid);
