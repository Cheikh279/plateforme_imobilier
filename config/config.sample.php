<?php
/**
 * Configuration globale de la plateforme — MODÈLE PUBLIC.
 *
 * ▶ Copiez ce fichier en « config/config.php » puis renseignez vos valeurs.
 *    (config.php n'est PAS versionné : il contient vos secrets.)
 *
 *    cp config/config.sample.php config/config.php
 */
declare(strict_types=1);

// -- Base de donnees (XAMPP par defaut : root sans mot de passe) --
const DB_HOST = '127.0.0.1';
const DB_NAME = 'plateforme_immobilier';
const DB_USER = 'root';
const DB_PASS = '';                                   // ⚠️ mettez un mot de passe en production
const DB_CHARSET = 'utf8mb4';

// -- Application --
const APP_NAME     = 'SECURSUUF';
const APP_SLOGAN   = 'Le terrain de confiance';
const APP_BASELINE = 'Achetez votre terrain au Sénégal en toute confiance';
const BASE_URL     = '/plateforme_imobilier';         // chemin sous htdocs
const UPLOAD_DIR   = __DIR__ . '/../assets/uploads';
const UPLOAD_URL   = BASE_URL . '/assets/uploads';

// -- Couleurs de la charte SECURSUUF --
const COLOR_NAVY  = '#0C2340';   // bleu marine
const COLOR_RED   = '#E11D2A';   // rouge
const COLOR_GREEN = '#0E7A3C';   // vert
const COLOR_GOLD  = '#C1913A';   // or

// -- Vérification foncière : service payant en 2 fois (Mobile Money vers la plateforme) --
const VERIF_FRAIS     = 30000;                 // frais TOTAL de vérification en FCFA
const VERIF_ACOMPTE   = 15000;                 // 50 % à régler pour lancer le dossier
const VERIF_SOLDE     = 15000;                 // 50 % à régler après la finalisation
const VERIF_WAVE_NUM  = '+221 77 000 00 00';   // ▶ votre numéro Wave
const VERIF_OM_NUM    = '+221 78 000 00 00';   // ▶ votre numéro Orange Money

date_default_timezone_set('Africa/Dakar');

// ▶ Clé de chiffrement AES-256 : REMPLACEZ par 32+ caractères aléatoires (unique et secret).
const APP_KEY = 'CHANGEZ-MOI-par-une-cle-aleatoire-de-32-caracteres-minimum';

/* ------------------------------------------------------------------ */
/*  EN-TETES DE SECURITE HTTP                                         */
/* ------------------------------------------------------------------ */
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');                 // anti MIME-sniffing
    header('X-Frame-Options: SAMEORIGIN');                     // anti clickjacking
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
    if (!empty($_SERVER['HTTPS'])) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains'); // force HTTPS
    }
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://unpkg.com https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; "
        . "font-src 'self' data: https://fonts.gstatic.com; "
        . "img-src 'self' data: https:; "
        . "frame-src https://www.youtube-nocookie.com https://www.youtube.com; "
        . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");
}

/* ------------------------------------------------------------------ */
/*  SESSION SECURISEE ET DURCIE                                       */
/* ------------------------------------------------------------------ */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,                       // inaccessible au JavaScript (anti-XSS)
        'samesite' => 'Lax',                      // anti-CSRF de base
        'secure'   => !empty($_SERVER['HTTPS']),  // cookie uniquement en HTTPS
    ]);
    session_start();

    // Expiration apres 2h d'inactivite
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > 7200) {
        $_SESSION = [];
        session_destroy();
        session_start();
    }
    $_SESSION['last_activity'] = time();

    // Regeneration periodique de l'ID de session (anti fixation)
    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
    } elseif (time() - $_SESSION['created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['created'] = time();
    }
}
