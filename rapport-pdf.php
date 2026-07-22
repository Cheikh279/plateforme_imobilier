<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/lib/pdf.php';

$ref = trim($_GET['ref'] ?? '');
$stmt = db()->prepare('SELECT * FROM verifications WHERE reference = ?');
$stmt->execute([$ref]);
$v = $stmt->fetch();
if (!$v) { http_response_code(404); exit('Dossier introuvable.'); }

// -- Confidentialite : le rapport contient des donnees personnelles.
// Si le dossier appartient a un compte, seul ce client, l'agent en charge,
// le notaire ou un administrateur peut le telecharger.
if (!empty($v['user_id'])) {
    $moi = current_user();
    $autorise = $moi && (
        (int) $moi['id'] === (int) $v['user_id']
        || (int) $moi['id'] === (int) $v['agent_id']
        || in_array($moi['role'], ['admin', 'notaire'], true)
    );
    if (!$autorise) {
        require_login();                       // renvoie vers la connexion si non connecte
        http_response_code(403);
        exit('Ce rapport est confidentiel : il est reserve au demandeur du dossier.');
    }
}

// Client (compte lie) pour personnaliser le document
$client = null;
if (!empty($v['user_id'])) {
    $c = db()->prepare('SELECT prenom, nom, email, telephone FROM utilisateurs WHERE id=?');
    $c->execute([$v['user_id']]);
    $client = $c->fetch();
}
// Identite du demandeur : on privilegie la fiche du compte, avec repli sur ce qui a ete saisi dans la demande
$nomClient = $client ? trim($client['prenom'] . ' ' . $client['nom']) : '';
if ($nomClient === '') { $nomClient = trim((string) $v['nom']) ?: 'Client'; }
$telClient  = ($client['telephone'] ?? '') ?: (string) $v['telephone'];
$mailClient = ($client['email'] ?? '')     ?: (string) $v['email'];

$agent = null;
if ($v['agent_id']) { $a = db()->prepare('SELECT prenom,nom,telephone FROM utilisateurs WHERE id=?'); $a->execute([$v['agent_id']]); $agent = $a->fetch(); }
$r = db()->prepare('SELECT * FROM rapports WHERE verification_id=? ORDER BY id DESC LIMIT 1'); $r->execute([$v['id']]); $rapport = $r->fetch();

// Pieces fournies par le client
$docs = db()->prepare('SELECT nom_fichier, type, statut FROM documents WHERE verification_id=? ORDER BY id');
$docs->execute([$v['id']]);
$docs = $docs->fetchAll();

$labels = [
    'en_cours'=>['EN COURS',[12,35,64]], 'conforme'=>['CONFORME',[14,122,60]],
    'complement'=>['COMPLÉMENT REQUIS',[245,158,11]], 'incoherence'=>['INCOHÉRENCES DÉTECTÉES',[249,115,22]],
    'litige'=>['RISQUE DE LITIGE',[239,68,68]],
];
[$rLabel, $rRgb] = $labels[$v['resultat']] ?? ['EN COURS',[100,116,139]];

$pdf = new TerafiPDF();
$pdf->docTitle = 'Rapport de vérification';
$pdf->SetTitle('Rapport ' . $ref . ' - ' . $nomClient, true);
$pdf->SetAuthor('SECURSUUF', true);
$pdf->AliasNbPages();
$pdf->AddPage();

// Reference + date
$pdf->SetFont('Arial', 'B', 15);
$pdf->Cell(0, 8, pdf_txt('DOSSIER ' . $v['reference']), 0, 1, 'L');
$pdf->SetFont('Arial', '', 10);
$pdf->SetTextColor(100, 116, 139);
$pdf->Cell(0, 6, pdf_txt('Émis le ' . date('d/m/Y', strtotime($v['cree_le'])) . '  ·  Statut : ' . verif_statut_label($v['statut']) . '  ·  Étape ' . verif_etape_num($v['statut']) . '/' . VERIF_NB_ETAPES), 0, 1, 'L');
$pdf->SetTextColor(30, 41, 59);

// Personnalisation : le rapport s'adresse nommement au client
$pdf->encadre(
    'RAPPORT ÉTABLI À L\'ATTENTION DE',
    $nomClient
    . ($telClient ? '   ·   Tél : ' . $telClient : '')
    . ($mailClient ? '   ·   ' . $mailClient : '') . "\n"
    . 'Objet : vérification du terrain situé à ' . ($v['localisation'] ?: 'localisation non précisée') . '.'
);

$pdf->resultatBadge($rLabel, $rRgb);

// ---------- Le terrain concerne ----------
$pdf->section('Le terrain concerné par la demande');
$pdf->ligneDouble('Localisation', (string) $v['localisation'],
                  'Coordonnées GPS', $v['latitude'] ? $v['latitude'] . ', ' . $v['longitude'] : '');
$pdf->ligneDouble('N° Titre foncier', (string) $v['num_titre_foncier'], 'N° Bail', (string) $v['num_bail']);
$pdf->ligneDouble('N° Lot', (string) $v['num_lot'], 'N° Parcelle', (string) $v['num_parcelle']);
if (!empty($v['commentaires'])) {
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(0, 5, pdf_txt('Description fournie par le demandeur'), 0, 1, 'L');
    $pdf->paragraphe($v['commentaires']);
}

// ---------- Pieces fournies ----------
if ($docs) {
    $pdf->section('Pièces fournies par le demandeur');
    $etat = ['valide' => 'Validée', 'rejete' => 'Rejetée', 'en_attente' => 'En cours d\'examen'];
    foreach ($docs as $i => $d) {
        $pdf->ligne(($i + 1) . '. ' . ($d['type'] ?: 'Document'), $d['nom_fichier'] . '  (' . ($etat[$d['statut'] ?? 'en_attente'] ?? 'En cours d\'examen') . ')');
    }
}

if ($agent) {
    $pdf->section('Agent de vérification');
    $pdf->ligneDouble('Agent en charge', $agent['prenom'] . ' ' . $agent['nom'], 'Contact', (string) $agent['telephone']);
}

if ($rapport) {
    $pdf->section('Rapport de mission terrain');
    $pdf->paragraphe($rapport['contenu'] ?? '');
    $pdf->ligneDouble('Limites vérifiées', $rapport['limites_ok'] ? 'OUI' : 'NON',
                      'Coordonnées GPS confirmées', $rapport['gps_confirme'] ? 'OUI' : 'NON');
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'I', 9);
    $pdf->Cell(0, 5, pdf_txt('Signé électroniquement par : ' . $rapport['signature']
        . ($rapport['signe_le'] ? '  ·  le ' . date('d/m/Y', strtotime($rapport['signe_le'])) : '')), 0, 1, 'R');
} else {
    $pdf->section('Rapport de mission');
    $pdf->paragraphe("La vérification est en cours (étape " . verif_etape_num($v['statut']) . "/" . VERIF_NB_ETAPES . "). Le rapport final sera disponible à l'issue de la mission terrain.");
}

$pdf->Ln(2);
$pdf->SetFont('Arial', '', 7.5);
$pdf->SetTextColor(148, 163, 184);
$pdf->MultiCell(0, 3.4, pdf_txt("Ce document a été établi pour " . $nomClient . " (dossier " . $v['reference'] . ") par la plateforme SECURSUUF à des fins d'information. Il atteste de l'état du dossier de vérification à la date d'émission et ne se substitue pas aux actes officiels des services compétents."), 0, 'L');

$pdf->Output('I', 'Rapport_' . $ref . '.pdf');
