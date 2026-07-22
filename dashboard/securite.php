<?php
require_once __DIR__ . '/common.php';
require_role('admin');
$u = current_user();

$backupDir = __DIR__ . '/../sql/backups';

/** Sauvegarde pure-PHP de la base (structure + données) dans un fichier .sql. */
function exporter_base(string $dir): string
{
    @mkdir($dir, 0777, true);
    $file = 'backup_' . date('Ymd_His') . '.sql';
    $fp = fopen($dir . '/' . $file, 'w');
    fwrite($fp, "-- Sauvegarde SECURSUUF du " . date('d/m/Y H:i') . "\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    $pdo = db();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $create = $pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(PDO::FETCH_NUM);
        fwrite($fp, "DROP TABLE IF EXISTS `$t`;\n" . $create[1] . ";\n\n");
        $rows = $pdo->query('SELECT * FROM `' . $t . '`');
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
            fwrite($fp, "INSERT INTO `$t` VALUES (" . implode(',', $vals) . ");\n");
        }
        fwrite($fp, "\n");
    }
    fwrite($fp, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fp);
    return $file;
}

// -- Téléchargement d'une sauvegarde (admin uniquement) --
if (isset($_GET['download'])) {
    $f = basename($_GET['download']);
    $path = $backupDir . '/' . $f;
    if (preg_match('/^backup_[0-9_]+\.sql$/', $f) && is_file($path)) {
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $f . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
    flash('erreur', 'Sauvegarde introuvable.');
    redirect('/dashboard/securite.php');
}

/** Découpe un script SQL en instructions, en respectant les chaînes entre quotes. */
function decouper_sql(string $sql): array
{
    $out = []; $buf = ''; $inStr = false; $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        if ($inStr) {
            $buf .= $ch;
            if ($ch === '\\' && $i + 1 < $len) { $buf .= $sql[++$i]; continue; }
            if ($ch === "'") { $inStr = false; }
            continue;
        }
        if ($ch === "'") { $inStr = true; $buf .= $ch; continue; }
        if ($ch === ';') { $out[] = $buf; $buf = ''; continue; }
        $buf .= $ch;
    }
    if (trim($buf) !== '') { $out[] = $buf; }
    return $out;
}

/** Restaure la base en exécutant chaque instruction d'un dump sur la même connexion. */
function importer_sql(string $path): int
{
    $pdo = db(); $n = 0;
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach (decouper_sql(file_get_contents($path)) as $stmt) {
            // Retire les lignes de commentaire -- sans sacrifier l'instruction qui suit
            $stmt = trim(preg_replace('/^\s*--.*$/m', '', $stmt));
            if ($stmt === '') { continue; }
            $pdo->exec($stmt);
            $n++;
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    return $n;
}

/** Vide une liste de tables (FK désactivées le temps de l'opération). */
function vider_tables(array $tables): void
{
    $pdo = db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $t) { $pdo->exec('DELETE FROM `' . $t . '`'); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

// Périmètres de réinitialisation ciblée
$resetScopes = [
    'annonces' => ['Annonces, sites & ventes', ['paiements','ventes','visites','favoris','plan_demandes','medias','historique','terrains','sites']],
    'verifs'   => ['Dossiers de vérification', ['rapports','documents','verifications']],
    'messages' => ['Messagerie & notifications', ['messages','notifications']],
    'logs'     => ['Journal d\'audit', ['audit_log']],
];
// Toutes les tables de données (jamais utilisateurs, jamais audit_log ici)
$toutesDonnees = ['paiements','ventes','visites','favoris','plan_demandes','medias','historique','terrains','sites','rapports','documents','verifications','messages','notifications'];

// -- Actions --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['do'] ?? '';
    if ($act === 'sauvegarde') {
        try {
            $f = exporter_base($backupDir);
            audit('sauvegarde_base', $f);
            flash('succes', 'Sauvegarde créée : ' . $f);
        } catch (Throwable $e) {
            flash('erreur', 'Échec de la sauvegarde : ' . $e->getMessage());
        }
    } elseif (in_array($act, ['reset', 'reset_donnees', 'reset_usine'], true)) {
        // Garde-fou : il faut saisir exactement REINITIALISER
        if (trim($_POST['confirm_text'] ?? '') !== 'REINITIALISER') {
            flash('erreur', 'Réinitialisation annulée : vous devez saisir REINITIALISER pour confirmer.');
            redirect('/dashboard/securite.php');
        }
        // Sauvegarde automatique AVANT toute suppression
        try { $bf = exporter_base($backupDir); }
        catch (Throwable $e) { $bf = '(échec sauvegarde : ' . $e->getMessage() . ')'; }

        if ($act === 'reset') {
            $scope = $_POST['scope'] ?? '';
            if (isset($resetScopes[$scope])) {
                [$label, $tables] = $resetScopes[$scope];
                vider_tables($tables);
                cache_vider();
                audit('reinitialisation', $label . ' — sauvegarde ' . $bf);
                flash('succes', $label . ' : données réinitialisées. Sauvegarde préalable : ' . $bf);
            }
        } elseif ($act === 'reset_donnees') {
            vider_tables($toutesDonnees);
            cache_vider();
            audit('reinitialisation_totale', 'Toutes les données (comptes conservés) — sauvegarde ' . $bf);
            flash('succes', 'Toutes les données ont été réinitialisées. Les comptes utilisateurs sont conservés. Sauvegarde préalable : ' . $bf);
        } elseif ($act === 'reset_usine') {
            vider_tables($toutesDonnees);
            db()->prepare('DELETE FROM utilisateurs WHERE id <> ?')->execute([(int) $u['id']]);
            cache_vider();
            audit('reinitialisation_usine', 'Réinitialisation d\'usine — seul l\'admin courant conservé — sauvegarde ' . $bf);
            flash('succes', 'Réinitialisation d\'usine terminée. Seul votre compte administrateur subsiste. Sauvegarde préalable : ' . $bf);
        }
    } elseif ($act === 'restaurer') {
        // Restaurer la base depuis une sauvegarde choisie
        $f = basename($_POST['fichier'] ?? '');
        $path = $backupDir . '/' . $f;
        if (!preg_match('/^backup_[0-9_]+\.sql$/', $f) || !is_file($path)) {
            flash('erreur', 'Sauvegarde introuvable.');
            redirect('/dashboard/securite.php');
        }
        if (trim($_POST['confirm_text'] ?? '') !== 'RESTAURER') {
            flash('erreur', 'Restauration annulée : vous devez saisir RESTAURER pour confirmer.');
            redirect('/dashboard/securite.php');
        }
        // Filet de sécurité : sauvegarde de l'état actuel AVANT d'écraser (restauration réversible)
        try { $safety = exporter_base($backupDir); }
        catch (Throwable $e) { $safety = '(échec sauvegarde : ' . $e->getMessage() . ')'; }
        try {
            importer_sql($path);
            cache_vider();
            audit('restauration_base', $f . ' — état précédent sauvé dans ' . $safety);
            flash('succes', 'Base restaurée depuis ' . $f . '. Un point de retour de l\'état précédent a été créé : ' . $safety);
        } catch (Throwable $e) {
            flash('erreur', 'Échec de la restauration : ' . $e->getMessage());
        }
    }
    redirect('/dashboard/securite.php');
}

$logs = db()->query("SELECT a.*, u.prenom, u.nom FROM audit_log a LEFT JOIN utilisateurs u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 60")->fetchAll();
$backups = is_dir($backupDir) ? array_reverse(array_values(array_filter(scandir($backupDir), fn($f) => str_starts_with($f, 'backup_')))) : [];

$protections = [
    ['lock','Mots de passe hachés','bcrypt (password_hash) — jamais stockés en clair'],
    ['shield','Protection CSRF','Jeton unique vérifié sur chaque formulaire'],
    ['database','Anti-injection SQL','Requêtes préparées PDO partout'],
    ['code','Anti-XSS','Échappement HTML systématique (htmlspecialchars)'],
    ['file-lock','En-têtes de sécurité','CSP, X-Frame-Options, X-Content-Type-Options, HSTS'],
    ['timer','Sessions durcies','httponly, samesite, cookie secure (HTTPS), expiration 2h, régénération'],
    ['ban','Anti force-brute','Blocage 5 min après 5 tentatives échouées'],
    ['smartphone','Double authentification (2FA)','Code à usage unique à la connexion (activable par profil)'],
    ['key-round','Chiffrement AES-256','openssl (aes-256-cbc) pour les données sensibles'],
    ['upload','Uploads sécurisés','Types et tailles restreints, exécution de scripts bloquée'],
    ['scroll-text','Journal d\'audit','Traçabilité des actions sensibles (voir ci-dessous)'],
    ['users','Rôles & permissions','Contrôle d\'accès par rôle sur chaque page'],
];

$iconType = ['connexion'=>'log-in','connexion_2fa'=>'shield-check','connexion_backoffice'=>'log-in','connexion_echec'=>'x-circle','deconnexion'=>'log-out','2fa_demande'=>'smartphone','publier_terrain'=>'plus-circle','supprimer_terrain'=>'trash-2','modifier_terrain'=>'edit','demande_verification'=>'shield-check','rapport_verification'=>'file-check','paiement'=>'credit-card','paiement_carte'=>'credit-card','reservation_mobile'=>'hand-coins','creer_user'=>'user-plus','modifier_user'=>'user-cog','supprimer_user'=>'user-x','sauvegarde_base'=>'database','restauration_base'=>'history','changement_mdp'=>'key-round','reinitialisation'=>'rotate-ccw','reinitialisation_totale'=>'rotate-ccw','reinitialisation_usine'=>'alert-octagon','reassignation_verification'=>'user-cog','annulation_verification'=>'ban','suppression_verification'=>'trash-2'];

dash_start($u, 'securite');
?>
<h1 class="text-2xl font-extrabold">Sécurité & audit</h1>
<p class="text-slate-500">Protections actives, journal des actions et sauvegardes.</p>

<!-- Checklist des protections -->
<div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
  <?php foreach ($protections as [$ic,$titre,$desc]): ?>
    <div class="flex gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-trust-50 text-trust-600 dark:bg-trust-600/15"><i data-lucide="<?= $ic ?>" class="h-5 w-5"></i></span>
      <div><p class="flex items-center gap-1.5 text-sm font-bold"><?= e($titre) ?> <i data-lucide="check" class="h-4 w-4 text-trust-600"></i></p>
      <p class="text-xs text-slate-500"><?= e($desc) ?></p></div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Sauvegarde -->
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h3 class="flex items-center gap-2 font-bold"><i data-lucide="database" class="h-5 w-5 text-brand"></i>Sauvegarde de la base</h3>
    <p class="text-xs text-slate-500">Générez une copie complète (structure + données) téléchargeable.</p></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="sauvegarde">
      <button class="flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="download" class="h-4 w-4"></i>Sauvegarder maintenant</button></form>
  </div>
  <?php if ($backups): ?>
  <p class="mt-4 flex items-center gap-1.5 text-xs font-semibold text-slate-500"><i data-lucide="history" class="h-4 w-4 text-brand"></i>Points de restauration (<?= count($backups) ?>) — restaurez la base à n'importe quel instant sauvegardé</p>
  <div class="mt-2 max-h-72 space-y-1.5 overflow-y-auto pr-1">
    <?php foreach ($backups as $b):
      // Date lisible depuis le nom backup_YYYYMMDD_HHMMSS.sql
      $lbl = preg_match('/backup_(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})/', $b, $mm) ? "$mm[3]/$mm[2]/$mm[1] à $mm[4]:$mm[5]" : $b;
    ?>
      <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
        <span class="flex items-center gap-2"><i data-lucide="file-text" class="h-4 w-4 text-slate-400"></i><span class="font-semibold"><?= e($lbl) ?></span><span class="text-xs text-slate-400"><?= e($b) ?></span></span>
        <span class="flex items-center gap-3">
          <a href="<?= url('/dashboard/securite.php?download='.urlencode($b)) ?>" class="flex items-center gap-1 text-xs font-semibold text-brand hover:underline"><i data-lucide="download" class="h-3.5 w-3.5"></i>Télécharger</a>
          <form method="post" onsubmit="var w=prompt('Restaurer la base depuis la sauvegarde du <?= e($lbl) ?> ?\n\nTapez RESTAURER pour confirmer (l\'état actuel sera d\'abord sauvegardé).');if(w===null)return false;this.confirm_text.value=w;return w==='RESTAURER';">
            <?= csrf_field() ?><input type="hidden" name="do" value="restaurer"><input type="hidden" name="fichier" value="<?= e($b) ?>"><input type="hidden" name="confirm_text" value="">
            <button class="flex items-center gap-1 rounded-lg border border-trust-300 px-2.5 py-1 text-xs font-semibold text-trust-700 hover:bg-trust-50 dark:border-trust-600/40 dark:text-trust-400 dark:hover:bg-trust-600/10"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Restaurer</button>
          </form>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="mt-3 text-sm text-slate-400">Aucune sauvegarde pour l'instant.</p><?php endif; ?>
  <p class="mt-3 text-xs text-slate-400"><i data-lucide="info" class="inline h-3.5 w-3.5"></i> Pour une sauvegarde <b>automatique</b> quotidienne, planifiez ce script via le Planificateur de tâches (Windows) ou un cron (hébergeur).</p>
</div>

<!-- Journal d'audit -->
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 class="flex items-center gap-2 font-bold"><i data-lucide="scroll-text" class="h-5 w-5 text-brand"></i>Journal d'audit <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-500 dark:bg-slate-800"><?= count($logs) ?> dernières</span></h3>
  <div class="mt-3 overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="text-left text-slate-400"><tr><th class="py-2">Action</th><th>Utilisateur</th><th>Détails</th><th>IP</th><th>Date</th></tr></thead>
      <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
        <?php foreach ($logs as $l): ?>
          <tr>
            <td class="py-2 pr-2"><span class="inline-flex items-center gap-1.5 font-semibold"><i data-lucide="<?= $iconType[$l['action']] ?? 'activity' ?>" class="h-4 w-4 text-brand"></i><?= e($l['action']) ?></span></td>
            <td class="text-slate-500"><?= e(trim(($l['prenom']??'').' '.($l['nom']??''))) ?: '—' ?></td>
            <td class="max-w-[240px] truncate text-slate-500" title="<?= e($l['details']) ?>"><?= e($l['details']) ?></td>
            <td class="text-slate-400"><?= e($l['ip']) ?></td>
            <td class="whitespace-nowrap text-slate-400"><?= date('d/m/Y H:i', strtotime($l['cree_le'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if(!$logs): ?><tr><td colspan="5" class="py-4 text-slate-400">Aucune entrée.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<!-- Zone de réinitialisation (danger) -->
<div class="mt-6 rounded-2xl border-2 border-red-200 bg-red-50/40 p-5 dark:border-red-600/40 dark:bg-red-600/5">
  <h3 class="flex items-center gap-2 font-bold text-red-700 dark:text-red-400"><i data-lucide="alert-triangle" class="h-5 w-5"></i>Zone de réinitialisation</h3>
  <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Efface définitivement des données. Une <b>sauvegarde complète est créée automatiquement</b> juste avant chaque réinitialisation (téléchargeable ci-dessus). Votre compte administrateur n'est jamais supprimé.</p>

  <details class="group mt-4">
    <summary class="flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold shadow-soft dark:bg-slate-900"><i data-lucide="chevron-right" class="h-4 w-4 transition group-open:rotate-90"></i>Afficher les options de réinitialisation</summary>

    <div class="mt-4 space-y-4">
      <!-- Réinitialisations ciblées -->
      <div class="grid gap-3 sm:grid-cols-2">
        <?php foreach ($resetScopes as $key => [$label, $tables]): ?>
          <form method="post" onsubmit="return confirm('Réinitialiser : <?= e($label) ?> ?\nUne sauvegarde sera créée avant. Cette action est irréversible.');" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="scope" value="<?= $key ?>">
            <p class="flex items-center gap-2 text-sm font-bold"><i data-lucide="rotate-ccw" class="h-4 w-4 text-red-500"></i><?= e($label) ?></p>
            <p class="mt-1 text-xs text-slate-400"><?= count($tables) ?> table(s) vidée(s)</p>
            <input name="confirm_text" placeholder="Tapez REINITIALISER" autocomplete="off" class="mt-3 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-red-400 dark:border-slate-700 dark:bg-slate-950">
            <button class="mt-2 w-full rounded-lg border border-red-300 px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-600/40 dark:hover:bg-red-600/10">Réinitialiser cette section</button>
          </form>
        <?php endforeach; ?>
      </div>

      <!-- Réinitialisation totale (garde les comptes) -->
      <form method="post" onsubmit="return confirm('RÉINITIALISER TOUTES LES DONNÉES ?\nAnnonces, ventes, vérifications, messages… seront effacés. Les comptes sont conservés.\nUne sauvegarde sera créée avant.');" class="rounded-xl border border-red-300 bg-white p-4 dark:border-red-600/40 dark:bg-slate-900">
        <?= csrf_field() ?><input type="hidden" name="do" value="reset_donnees">
        <p class="flex items-center gap-2 text-sm font-bold text-red-700 dark:text-red-400"><i data-lucide="database-zap" class="h-4 w-4"></i>Réinitialiser toutes les données</p>
        <p class="mt-1 text-xs text-slate-500">Efface annonces, sites, ventes, vérifications, messages et notifications. <b>Conserve tous les comptes utilisateurs</b> et le journal d'audit.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
          <input name="confirm_text" placeholder="Tapez REINITIALISER" autocomplete="off" class="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-red-400 dark:border-slate-700 dark:bg-slate-950">
          <button class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Tout réinitialiser</button>
        </div>
      </form>

      <!-- Réinitialisation d'usine (supprime aussi les autres comptes) -->
      <form method="post" onsubmit="return confirm('RÉINITIALISATION D\'USINE ?\nToutes les données ET tous les comptes seront supprimés, SAUF votre compte administrateur.\nUne sauvegarde sera créée avant. Action irréversible.');" class="rounded-xl border-2 border-red-400 bg-red-50 p-4 dark:border-red-600/60 dark:bg-red-600/10">
        <?= csrf_field() ?><input type="hidden" name="do" value="reset_usine">
        <p class="flex items-center gap-2 text-sm font-bold text-red-700 dark:text-red-400"><i data-lucide="alert-octagon" class="h-4 w-4"></i>Réinitialisation d'usine</p>
        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">Remet la plateforme à neuf : efface <b>toutes les données</b> et <b>tous les comptes sauf le vôtre</b> (<?= e($u['email']) ?>). À réserver au grand nettoyage avant mise en production.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
          <input name="confirm_text" placeholder="Tapez REINITIALISER" autocomplete="off" class="flex-1 rounded-lg border border-red-300 bg-white px-3 py-2 text-sm outline-none focus:border-red-500 dark:border-red-600/40 dark:bg-slate-950">
          <button class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Réinitialisation d'usine</button>
        </div>
      </form>

      <p class="text-xs text-slate-400"><i data-lucide="info" class="inline h-3.5 w-3.5"></i> Les fichiers déjà téléversés (photos, documents) restent sur le disque ; seules les données en base sont réinitialisées.</p>
    </div>
  </details>
</div>

<?php dash_end(); ?>
