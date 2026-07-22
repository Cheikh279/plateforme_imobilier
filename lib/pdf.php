<?php
/**
 * Classe PDF SECURSUUF (base FPDF) : en-tete/pied de page a la charte.
 */
require_once __DIR__ . '/fpdf.php';

/** Convertit l'UTF-8 (base de donnees) vers l'encodage FPDF (Windows-1252). */
function pdf_txt(?string $s): string
{
    return (string) iconv('UTF-8', 'windows-1252//TRANSLIT', (string) $s);
}

class TerafiPDF extends FPDF
{
    public string $docTitle = 'Document';

    function Header(): void
    {
        // Bandeau marine (charte SECURSUUF)
        $this->SetFillColor(12, 35, 64);
        $this->Rect(0, 0, 210, 30, 'F');
        // Filet rouge en bas du bandeau
        $this->SetFillColor(225, 29, 42);
        $this->Rect(0, 30, 210, 1.6, 'F');

        // Logotype : SECUR (blanc) + SUUF (rouge)
        $this->SetXY(12, 8);
        $this->SetFont('Arial', 'B', 20);
        $this->SetTextColor(255, 255, 255);
        $this->Cell($this->GetStringWidth('SECUR'), 8, 'SECUR', 0, 0, 'L');
        $this->SetTextColor(225, 29, 42);
        $this->Cell(30, 8, 'SUUF', 0, 0, 'L');

        // Slogan
        $this->SetFont('Arial', '', 9);
        $this->SetTextColor(200, 210, 225);
        $this->SetXY(12, 17);
        $this->Cell(90, 5, pdf_txt(defined('APP_SLOGAN') ? APP_SLOGAN : 'Le terrain de confiance'), 0, 0, 'L');

        // Titre du document a droite
        $this->SetFont('Arial', 'B', 12);
        $this->SetTextColor(255, 255, 255);
        $this->SetXY(-90, 11);
        $this->Cell(78, 8, pdf_txt($this->docTitle), 0, 0, 'R');

        $this->Ln(28);
        $this->SetTextColor(30, 41, 59);
    }

    function Footer(): void
    {
        $this->SetY(-16);
        $this->SetDrawColor(226, 232, 240);
        $this->Line(12, $this->GetY(), 198, $this->GetY());
        $this->SetY(-13);
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(148, 163, 184);
        $this->Cell(0, 5, pdf_txt('Document généré par SECURSUUF le ' . date('d/m/Y à H:i') . '  ·  www.secursuuf.sn'), 0, 0, 'L');
        $this->Cell(0, 5, 'Page ' . $this->PageNo(), 0, 0, 'R');
    }

    /** Titre de section avec liseré (compact : le rapport doit tenir sur une page). */
    function section(string $titre): void
    {
        $this->Ln(1.5);
        $this->SetFont('Arial', 'B', 10);
        $this->SetTextColor(12, 35, 64);
        $this->Cell(0, 5.5, pdf_txt($titre), 0, 1, 'L');
        $this->SetDrawColor(12, 35, 64);
        $this->SetLineWidth(0.4);
        $this->Line(12, $this->GetY(), 198, $this->GetY());
        $this->Ln(1.5);
        $this->SetTextColor(30, 41, 59);
    }

    /** Ligne label : valeur. */
    function ligne(string $label, string $valeur): void
    {
        $this->SetFont('Arial', 'B', 9);
        $this->Cell(48, 5, pdf_txt($label), 0, 0, 'L');
        $this->SetFont('Arial', '', 9);
        $this->MultiCell(0, 5, pdf_txt($valeur !== '' ? $valeur : '-'), 0, 'L');
    }

    /** Deux couples label : valeur sur une meme ligne (gain de place). */
    function ligneDouble(string $l1, string $v1, string $l2, string $v2): void
    {
        $this->SetFont('Arial', 'B', 9);
        $this->Cell(48, 5, pdf_txt($l1), 0, 0, 'L');
        $this->SetFont('Arial', '', 9);
        $this->Cell(45, 5, pdf_txt($v1 !== '' ? $v1 : '-'), 0, 0, 'L');
        $this->SetFont('Arial', 'B', 9);
        $this->Cell(45, 5, pdf_txt($l2), 0, 0, 'L');
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 5, pdf_txt($v2 !== '' ? $v2 : '-'), 0, 1, 'L');
    }

    /** Bloc de texte. */
    function paragraphe(string $texte): void
    {
        $this->SetFont('Arial', '', 9);
        $this->MultiCell(0, 4.6, pdf_txt($texte), 0, 'L');
        $this->Ln(0.5);
    }

    /** Encadre clair (ex : rapport etabli a l'attention de ...). */
    function encadre(string $titre, string $texte): void
    {
        $this->Ln(1);
        $y0 = $this->GetY();
        $this->SetDrawColor(12, 35, 64);
        $this->SetLineWidth(0.2);
        // Cadre dessine apres mesure du texte
        $this->SetXY(15, $y0 + 2);
        $this->SetFont('Arial', 'B', 8);
        $this->SetTextColor(12, 35, 64);
        $this->Cell(0, 4, pdf_txt($titre), 0, 1, 'L');
        $this->SetX(15);
        $this->SetFont('Arial', '', 9.5);
        $this->SetTextColor(30, 41, 59);
        $this->MultiCell(180, 4.6, pdf_txt($texte), 0, 'L');
        $y1 = $this->GetY();
        $this->Rect(12, $y0, 186, ($y1 - $y0) + 2);
        $this->SetY($y1 + 3.5);
    }

    /** Bandeau de resultat colore. */
    function resultatBadge(string $label, array $rgb): void
    {
        $this->Ln(1);
        $this->SetFillColor($rgb[0], $rgb[1], $rgb[2]);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 9, pdf_txt('RÉSULTAT : ' . $label), 0, 1, 'C', true);
        $this->SetTextColor(30, 41, 59);
        $this->Ln(1);
    }
}
