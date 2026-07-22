<?php
/**
 * Fonctions utilitaires : securite, auth, formatage, helpers UI
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/* ------------------------------------------------------------------ */
/*  SECURITE                                                          */
/* ------------------------------------------------------------------ */

/** Echappement HTML */
function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** Jeton CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function verify_csrf(): bool
{
    return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']);
}

/** Journal d'audit */
function audit(string $action, string $details = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_log (user_id, action, details, ip) VALUES (?,?,?,?)'
        );
        $stmt->execute([
            current_user()['id'] ?? null,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (Throwable $e) { /* silencieux */ }
}

/* ------------------------------------------------------------------ */
/*  CHIFFREMENT AES-256 (donnees sensibles)                          */
/* ------------------------------------------------------------------ */

/** Chiffre une chaine en AES-256-CBC (retourne du base64 : iv|texte_chiffre). */
function chiffrer(string $plain): string
{
    $key = hash('sha256', APP_KEY, true);      // cle 32 octets
    $iv  = random_bytes(16);
    $ct  = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $ct);
}

/** Dechiffre une chaine produite par chiffrer(). */
function dechiffrer(string $enc): string
{
    $raw = base64_decode($enc, true);
    if ($raw === false || strlen($raw) < 17) return '';
    $key = hash('sha256', APP_KEY, true);
    $iv  = substr($raw, 0, 16);
    $ct  = substr($raw, 16);
    $pt  = openssl_decrypt($ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $pt === false ? '' : $pt;
}

/* ------------------------------------------------------------------ */
/*  PROTECTION ANTI FORCE-BRUTE (connexion)                          */
/* ------------------------------------------------------------------ */

const LOGIN_MAX_ESSAIS = 5;      // tentatives avant blocage
const LOGIN_BLOCAGE    = 300;    // duree de blocage en secondes (5 min)

/** Renvoie le nombre de secondes de blocage restantes (0 si non bloque). */
function login_bloque_restant(): int
{
    $f = $_SESSION['login_fails'] ?? null;
    if ($f && $f['count'] >= LOGIN_MAX_ESSAIS) {
        $reste = ($f['time'] + LOGIN_BLOCAGE) - time();
        if ($reste > 0) return $reste;
        unset($_SESSION['login_fails']);     // blocage expire
    }
    return 0;
}

function login_echec(): void
{
    $f = $_SESSION['login_fails'] ?? ['count' => 0, 'time' => time()];
    $f['count']++;
    $f['time'] = time();
    $_SESSION['login_fails'] = $f;
}

function login_reset(): void
{
    unset($_SESSION['login_fails']);
}

/* ------------------------------------------------------------------ */
/*  2FA : code a usage unique (OTP)                                   */
/* ------------------------------------------------------------------ */

/** Genere un code a 6 chiffres, le stocke (hache) en session, et le renvoie. */
function otp_generer(int $userId): string
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['otp'] = [
        'user'    => $userId,
        'hash'    => password_hash($code, PASSWORD_DEFAULT),
        'expire'  => time() + 300,     // valable 5 min
        'essais'  => 0,
    ];
    return $code;
}

/** Verifie un code OTP saisi. Renvoie l'id utilisateur si valide, sinon 0. */
function otp_verifier(string $code): int
{
    $o = $_SESSION['otp'] ?? null;
    if (!$o || time() > $o['expire'] || $o['essais'] >= 5) { unset($_SESSION['otp']); return 0; }
    $_SESSION['otp']['essais']++;
    if (password_verify($code, $o['hash'])) {
        $uid = (int) $o['user'];
        unset($_SESSION['otp']);
        return $uid;
    }
    return 0;
}

/* ------------------------------------------------------------------ */
/*  AUTHENTIFICATION                                                  */
/* ------------------------------------------------------------------ */

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cache = null;
    if ($cache !== null && $cache['id'] == $_SESSION['user_id']) {
        return $cache;
    }
    $stmt = db()->prepare('SELECT * FROM utilisateurs WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $cache = $stmt->fetch() ?: null;
    return $cache;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash('alerte', 'Veuillez vous connecter pour continuer.');
        redirect('/connexion.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!has_role(...$roles)) {
        http_response_code(403);
        die('<p style="font-family:sans-serif;text-align:center;margin-top:80px">Acces refuse.</p>');
    }
}

/* ------------------------------------------------------------------ */
/*  NAVIGATION / MESSAGES                                             */
/* ------------------------------------------------------------------ */

function url(string $path = ''): string
{
    return BASE_URL . $path;
}

function redirect(string $path): never
{
    if (str_starts_with($path, 'http')) {
        $location = $path;
    } elseif (BASE_URL !== '' && str_starts_with($path, BASE_URL . '/')) {
        $location = $path;                 // chemin déjà préfixé (ex: valeur ?next=REQUEST_URI)
    } else {
        $location = BASE_URL . $path;
    }
    header('Location: ' . $location);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function old(string $key, ?string $default = ''): string
{
    return e($_SESSION['old'][$key] ?? $default);
}

function set_old(array $data): void
{
    unset($data['csrf'], $data['mot_de_passe']);
    $_SESSION['old'] = $data;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

/* ------------------------------------------------------------------ */
/*  FORMATAGE                                                         */
/* ------------------------------------------------------------------ */

function format_prix($montant): string
{
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

function format_superficie($m2): string
{
    $m2 = (int) $m2;
    if ($m2 >= 10000) {
        return number_format($m2 / 10000, 2, ',', ' ') . ' ha';
    }
    return number_format($m2, 0, ',', ' ') . ' m²';
}

function time_ago($datetime): string
{
    $ts = strtotime((string) $datetime);
    $diff = time() - $ts;
    if ($diff < 60)     return "a l'instant";
    if ($diff < 3600)   return 'il y a ' . floor($diff / 60) . ' min';
    if ($diff < 86400)  return 'il y a ' . floor($diff / 3600) . ' h';
    if ($diff < 604800) return 'il y a ' . floor($diff / 86400) . ' j';
    return date('d/m/Y', $ts);
}

/* ------------------------------------------------------------------ */
/*  LIBELLES & BADGES                                                 */
/* ------------------------------------------------------------------ */

function role_label(string $role): string
{
    return [
        'acheteur' => 'Acheteur',
        'vendeur'  => 'Vendeur',
        'agent'    => 'Agent de verification',
        'notaire'  => 'Notaire',
        'admin'    => 'Administrateur',
    ][$role] ?? $role;
}

/** Badge de statut d'un terrain */
function statut_badge(string $statut): string
{
    $map = [
        'disponible'      => ['Disponible', 'bg-green-100 text-green-700 ring-green-600/20'],
        'reserve'         => ['Réservé', 'bg-amber-100 text-amber-700 ring-amber-600/20'],
        'en_verification' => ['En vérification', 'bg-blue-100 text-blue-700 ring-blue-600/20'],
        'vendu'           => ['Vendu', 'bg-gray-200 text-gray-600 ring-gray-500/20'],
    ];
    [$label, $cls] = $map[$statut] ?? [$statut, 'bg-gray-100 text-gray-600 ring-gray-500/20'];
    return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ' . $cls . '">' . $label . '</span>';
}

/** Resultat d'une verification : couleur feu tricolore */
function resultat_verif(string $resultat): array
{
    return [
        'en_cours'    => ['🔵 En cours', 'blue',  'Analyse en cours'],
        'conforme'    => ['🟢 Conforme', 'green', 'Aucune anomalie detectee'],
        'complement'  => ['🟡 Complément requis', 'amber', 'Informations complementaires necessaires'],
        'incoherence' => ['🟠 Incohérences', 'orange', 'Incoherences detectees dans le dossier'],
        'litige'      => ['🔴 Risque de litige', 'red', 'Risque de litige - prudence recommandee'],
    ][$resultat] ?? ['Inconnu', 'gray', ''];
}

/**
 * Cache fichier tres simple (montee en charge).
 * Evite de rejouer des COUNT(*) / GROUP BY couteux a chaque visite.
 * $ttl en secondes ; $calcul est execute uniquement si le cache est absent ou perime.
 */
function cache_get(string $cle, int $ttl, callable $calcul)
{
    $dir  = __DIR__ . '/../cache';
    $file = $dir . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $cle) . '.json';
    if (is_file($file) && (time() - filemtime($file)) < $ttl) {
        $data = json_decode((string) file_get_contents($file), true);
        if ($data !== null) { return $data; }
    }
    $valeur = $calcul();
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    @file_put_contents($file, json_encode($valeur, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $valeur;
}

/** Vide le cache applicatif (a appeler apres une modification massive). */
function cache_vider(): void
{
    foreach (glob(__DIR__ . '/../cache/*.json') ?: [] as $f) { @unlink($f); }
}

function verif_statut_label(string $s): string
{
    return [
        'nouveau'       => 'Dossier créé',
        'analyse'       => 'Analyse documentaire',
        'assigne'       => 'Agent assigné & mission terrain',
        'mission'       => 'Mission terrain en cours',
        'administratif' => 'Vérification administrative',
        'termine'       => 'Rapport final',
        'annule'        => 'Dossier annulé',
    ][$s] ?? $s;
}

/** Nombre total d'étapes du parcours de vérification. */
const VERIF_NB_ETAPES = 5;

/**
 * Les 5 étapes de la vérification. L'ancienne étape « Mission terrain » a été
 * fusionnée avec « Agent assigné » (l'agent attribué se rend sur place).
 */
function verif_etapes(): array
{
    return [
        1 => ['file-plus',   'Dossier créé',                     'Un numéro unique a été généré.'],
        2 => ['cpu',         'Analyse documentaire',             'Détection des incohérences, doublons et qualité.'],
        3 => ['user-check',  'Agent assigné & mission terrain',  'Un agent attribué se rend sur place : photos, limites, GPS.'],
        4 => ['landmark',    'Vérification administrative',      'Contrôle auprès des services compétents.'],
        5 => ['file-check',  'Rapport final',                    'Résultat et document PDF téléchargeable.'],
    ];
}

/** Numéro d'étape courant (1..5) déduit du statut ; 0 si annulé ou absent. */
function verif_etape_num(?string $statut): int
{
    if ($statut === null || $statut === '') { return 0; }
    return [
        'nouveau' => 1, 'analyse' => 2, 'assigne' => 3, 'mission' => 3,
        'administratif' => 4, 'termine' => 5, 'annule' => 0,
    ][$statut] ?? 1;
}

/* ------------------------------------------------------------------ */
/*  NOTIFICATIONS                                                     */
/* ------------------------------------------------------------------ */

function notifier(int $userId, string $titre, string $message, string $type = 'info', ?string $lien = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO notifications (user_id, titre, message, type, lien) VALUES (?,?,?,?,?)'
    );
    $stmt->execute([$userId, $titre, $message, $type, $lien]);
}

function notifications_non_lues(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND lu = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/* ------------------------------------------------------------------ */
/*  PAGINATION (montee en charge)                                     */
/* ------------------------------------------------------------------ */

/** Rend la pagination (prev / pages / next) en conservant les filtres GET. */
function pagination(int $page, int $total, int $perPage, array $params = []): string
{
    $pages = (int) max(1, ceil($total / max(1, $perPage)));
    if ($pages <= 1) return '';
    unset($params['page']);
    $qs = http_build_query($params);
    $href = fn($p) => e('?' . ($qs ? $qs . '&' : '') . 'page=' . $p);

    $lien  = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-300 px-3 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800';
    $actif = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-brand px-3 text-sm font-semibold text-white';
    $mute  = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm text-slate-300 dark:border-slate-800';

    $out = '<nav class="mt-8 flex flex-wrap items-center justify-center gap-2">';
    $out .= $page > 1 ? '<a href="'.$href($page-1).'" class="'.$lien.'">‹ Préc.</a>' : '<span class="'.$mute.'">‹ Préc.</span>';
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    if ($start > 1) { $out .= '<a href="'.$href(1).'" class="'.$lien.'">1</a>'; if ($start > 2) $out .= '<span class="px-1 text-slate-400">…</span>'; }
    for ($i = $start; $i <= $end; $i++) $out .= $i === $page ? '<span class="'.$actif.'">'.$i.'</span>' : '<a href="'.$href($i).'" class="'.$lien.'">'.$i.'</a>';
    if ($end < $pages) { if ($end < $pages - 1) $out .= '<span class="px-1 text-slate-400">…</span>'; $out .= '<a href="'.$href($pages).'" class="'.$lien.'">'.$pages.'</a>'; }
    $out .= $page < $pages ? '<a href="'.$href($page+1).'" class="'.$lien.'">Suiv. ›</a>' : '<span class="'.$mute.'">Suiv. ›</span>';
    return $out . '</nav>';
}

/* ------------------------------------------------------------------ */
/*  REFERENCES UNIQUES                                                */
/* ------------------------------------------------------------------ */

function generer_reference(string $prefixe): string
{
    return $prefixe . '-' . date('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
}

/** Image de secours si aucune photo */
function image_terrain(?string $url): string
{
    return $url ?: (BASE_URL . '/assets/img/illustration-fonciere.svg');
}

/**
 * Avatar d'un utilisateur : sa photo si elle existe, sinon l'initiale sur dégradé.
 * $size / $round / $txt = classes Tailwind (taille, arrondi, taille du texte).
 */
function avatar_html(array $u, string $size = 'h-11 w-11', string $round = 'rounded-full', string $txt = 'text-lg'): string
{
    if (!empty($u['avatar'])) {
        return '<img src="' . e($u['avatar']) . '" alt="' . e(trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? ''))) . '" class="' . $size . ' ' . $round . ' object-cover">';
    }
    $ini = strtoupper(mb_substr((string) ($u['prenom'] ?? ($u['nom'] ?? '?')), 0, 1));
    return '<span class="' . $size . ' ' . $round . ' ' . $txt . ' grid place-items-center bg-gradient-to-br from-brand to-trust font-bold text-white">' . e($ini) . '</span>';
}

/* ------------------------------------------------------------------ */
/*  SECURITE DES FICHIERS TELEVERSES                                  */
/* ------------------------------------------------------------------ */

/**
 * Vérifie qu'un fichier uploadé est autorisé (extension + taille).
 * @param array $extensions liste blanche d'extensions (minuscules, sans point)
 * @param int   $maxMo      taille max en Mo
 */
function upload_valide(string $nomFichier, int $tailleOctets, array $extensions, int $maxMo): bool
{
    $ext = strtolower(pathinfo($nomFichier, PATHINFO_EXTENSION));
    if (!in_array($ext, $extensions, true)) return false;
    if ($tailleOctets <= 0 || $tailleOctets > $maxMo * 1024 * 1024) return false;
    // Refuse les doubles extensions dangereuses (ex: photo.php.jpg)
    if (preg_match('/\.(php|phtml|phar|cgi|pl|py|sh|exe|html?)\./i', $nomFichier)) return false;
    return true;
}

/** Nom de fichier sûr (pas de chemin, caractères filtrés). */
function nom_fichier_sur(string $nom): string
{
    return preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($nom));
}

/**
 * Interprète une saisie de numéros de parcelles : listes "1,2,5", plages "1-20",
 * ou combinaison "1-5,10,A3". Renvoie un tableau de numéros (chaînes).
 */
function parse_numeros_parcelles(string $s): array
{
    $out = [];
    foreach (preg_split('/[,;\s]+/', trim($s)) as $part) {
        if ($part === '') continue;
        if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $m)) {
            $a = (int) $m[1]; $b = (int) $m[2];
            if ($b >= $a && ($b - $a) < 1000) for ($i = $a; $i <= $b; $i++) $out[] = (string) $i;
        } else {
            $out[] = mb_substr($part, 0, 30);
        }
    }
    return array_slice($out, 0, 1000);
}

/* ------------------------------------------------------------------ */
/*  CONTACT DIRECT (appel / SMS / WhatsApp)                           */
/* ------------------------------------------------------------------ */

/** Numero international pour WhatsApp (chiffres uniquement, indicatif inclus). */
function tel_whatsapp(?string $tel): string
{
    $d = preg_replace('/\D+/', '', (string) $tel);   // garde les chiffres
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    if (strlen($d) === 9)          $d = '221' . $d;   // numero local senegalais
    return $d;
}

/** Numero pour les liens tel: / sms: (garde le + international). */
function tel_appel(?string $tel): string
{
    $d = preg_replace('/[^\d+]/', '', (string) $tel);
    if ($d !== '' && $d[0] !== '+') {
        if (strlen(preg_replace('/\D/', '', $d)) === 9) $d = '+221' . $d;
        else $d = '+' . ltrim($d, '0');
    }
    return $d;
}

/** Lien WhatsApp pret a l'emploi (avec message pre-rempli). */
function lien_whatsapp(?string $tel, string $message = ''): string
{
    $num = tel_whatsapp($tel);
    return 'https://wa.me/' . $num . ($message !== '' ? '?text=' . rawurlencode($message) : '');
}

/** Extrait l'ID d'une URL YouTube (ou null si ce n'est pas du YouTube). */
function youtube_id(string $url): ?string
{
    if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})~', $url, $m)) {
        return $m[1];
    }
    return null;
}
