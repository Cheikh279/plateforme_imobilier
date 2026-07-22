<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/lib/pdf.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$u  = current_user();
$stmt = db()->prepare('SELECT p.*, us.prenom, us.nom, us.email FROM paiements p LEFT JOIN utilisateurs us ON us.id=p.user_id WHERE p.id=?');
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) { http_response_code(404); exit('Paiement introuvable.'); }
if ($p['user_id'] != $u['id'] && $u['role'] !== 'admin') { http_response_code(403); exit('Acces refuse.'); }

$methodes = ['wave'=>'Wave','orange_money'=>'Orange Money','free_money'=>'Free Money','visa'=>'Visa','mastercard'=>'Mastercard'];

$pdf = new TerafiPDF();
$pdf->docTitle = 'Recu de paiement';
$pdf->SetTitle('Recu ' . $p['reference']);
$pdf->AliasNbPages();
$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 15);
$pdf->Cell(0, 8, pdf_txt('RECU DE PAIEMENT'), 0, 1, 'L');
$pdf->SetFont('Arial', '', 10);
$pdf->SetTextColor(100, 116, 139);
$pdf->Cell(0, 6, pdf_txt('Reference : ' . $p['reference'] . '   -   ' . date('d/m/Y a H:i', strtotime($p['cree_le']))), 0, 1, 'L');
$pdf->SetTextColor(30, 41, 59);

// Montant en avant
$pdf->Ln(2);
$pdf->SetFillColor(14, 122, 60);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 20);
$pdf->Cell(0, 16, pdf_txt(number_format((float)$p['montant'], 0, ',', ' ') . ' FCFA'), 0, 1, 'C', true);
$pdf->SetTextColor(30, 41, 59);
$pdf->Ln(2);

$pdf->section('Details de la transaction');
$pdf->ligne('Objet', $p['objet'] ?? '-');
$pdf->ligne('Montant', number_format((float)$p['montant'], 0, ',', ' ') . ' FCFA');
$pdf->ligne('Moyen de paiement', $methodes[$p['methode']] ?? $p['methode']);
$pdf->ligne('Statut', ucfirst($p['statut']));

$pdf->section('Payeur');
$pdf->ligne('Nom', trim(($p['prenom'] ?? '') . ' ' . ($p['nom'] ?? '')));
$pdf->ligne('Email', $p['email'] ?? '-');

$pdf->Ln(6);
$pdf->SetFont('Arial', 'I', 9);
$pdf->SetTextColor(148, 163, 184);
$pdf->MultiCell(0, 5, pdf_txt("Merci de votre confiance. Ce recu atteste du paiement effectue via la plateforme securisee SECURSUUF. Conservez-le comme preuve de transaction."), 0, 'L');

$pdf->Output('I', 'Recu_' . $p['reference'] . '.pdf');
