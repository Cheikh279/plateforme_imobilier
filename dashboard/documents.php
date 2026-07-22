<?php
/**
 * Documents suivis — pièces des dossiers de vérification confiés à l'utilisateur.
 * L'agent (ou le vendeur orienté) y consulte, télécharge et statue sur chaque document.
 * L'administrateur voit l'ensemble des dossiers.
 */
require_once __DIR__ . '/common.php';
require_role('agent', 'admin', 'vendeur');
$u   = current_user();
$uid = (int) $u['id'];
$isAdmin = has_role('admin');

// -- Action : statuer sur un document (valide / rejete / en_attente) --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $did = (int) ($_POST['document_id'] ?? 0);
    $st  = in_array($_POST['statut'] ?? '', ['en_attente', 'valide', 'rejete'], true) ? $_POST['statut'] : 'en_attente';
    // On ne peut statuer que sur un document d'un dossier que l'on suit (l'admin sur tous)
    $sql = 'SELECT d.id, d.nom_fichier, v.id vid, v.reference, v.user_id
            FROM documents d JOIN verifications v ON v.id = d.verification_id
            WHERE d.id = ?' . ($isAdmin ? '' : ' AND v.agent_id = ?');
    $chk = db()->prepare($sql);
    $chk->execute($isAdmin ? [$did] : [$did, $uid]);
    if ($doc = $chk->fetch()) {
        db()->prepare('UPDATE documents SET statut=? WHERE id=?')->execute([$st, $did]);
        $libelle = ['en_attente' => 'remis en attente', 'valide' => 'validé', 'rejete' => 'rejeté'][$st];
        if (!empty($doc['user_id'])) {
            notifier((int) $doc['user_id'], 'Document ' . $libelle,
                'La pièce « ' . $doc['nom_fichier'] . ' » de votre dossier ' . $doc['reference'] . ' a été ' . $libelle . '.',
                $st === 'rejete' ? 'alerte' : 'verification', '/suivi.php?ref=' . $doc['reference']);
        }
        audit('statut_document', $doc['reference'] . ' — ' . $doc['nom_fichier'] . ' : ' . $st);

        // Toutes les pieces sont-elles examinees ? Si oui, l'etape suivante est le rapport.
        $reste = db()->prepare("SELECT COUNT(*) FROM documents WHERE verification_id=? AND statut='en_attente'");
        $reste->execute([$doc['vid']]);
        if ((int) $reste->fetchColumn() === 0) {
            flash('succes', 'Document « ' . $doc['nom_fichier'] . ' » ' . $libelle
                . '. Toutes les pièces du dossier ' . $doc['reference'] . ' sont examinées : vous pouvez maintenant rédiger le rapport.');
        } else {
            flash('succes', 'Document « ' . $doc['nom_fichier'] . ' » ' . $libelle . '.');
        }
    } else {
        flash('erreur', "Ce document ne fait pas partie des dossiers que vous suivez.");
    }
    redirect('/dashboard/documents.php');
}

// -- Filtre par statut --
$filtre = in_array($_GET['statut'] ?? '', ['en_attente', 'valide', 'rejete'], true) ? $_GET['statut'] : '';

// -- Compteurs (sur l'ensemble des dossiers suivis, pas seulement la page) --
$whereBase = $isAdmin ? '1=1' : 'v.agent_id = ' . $uid;
$agg = db()->query("SELECT COUNT(*) total,
        SUM(d.statut='en_attente') attente, SUM(d.statut='valide') valides, SUM(d.statut='rejete') rejetes,
        COUNT(DISTINCT v.id) dossiers
    FROM documents d JOIN verifications v ON v.id = d.verification_id
    WHERE $whereBase")->fetch();

// -- Documents groupés par dossier (paginés sur les dossiers) --
$perPage = 10;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;
$filtreSql = $filtre ? " AND d.statut = " . db()->quote($filtre) : '';

$totalDossiers = (int) db()->query("SELECT COUNT(DISTINCT v.id)
    FROM documents d JOIN verifications v ON v.id = d.verification_id
    WHERE $whereBase $filtreSql")->fetchColumn();

$dossiers = db()->query("SELECT DISTINCT v.id, v.reference, v.statut, v.etape, v.localisation, v.cree_le,
        us.prenom c_prenom, us.nom c_nom, us.telephone c_tel
    FROM documents d
    JOIN verifications v ON v.id = d.verification_id
    LEFT JOIN utilisateurs us ON us.id = v.user_id
    WHERE $whereBase $filtreSql
    ORDER BY FIELD(v.statut,'assigne','mission','administratif','nouveau','analyse','termine','annule'), v.cree_le DESC
    LIMIT $perPage OFFSET $offset")->fetchAll();

// Documents de ces dossiers : une seule requête (pas de N+1)
$docsParDossier = [];
if ($dossiers) {
    $in = implode(',', array_map('intval', array_column($dossiers, 'id')));
    // Alias « d » indispensable : $filtreSql référence d.statut
    foreach (db()->query("SELECT d.* FROM documents d WHERE d.verification_id IN ($in) $filtreSql ORDER BY d.id") as $d) {
        $docsParDossier[(int) $d['verification_id']][] = $d;
    }
    // Etat REEL des pieces (hors filtre) : sert a savoir si l'examen est termine
    foreach (db()->query("SELECT verification_id, COUNT(*) total,
                SUM(statut='en_attente') attente, SUM(statut='valide') valides, SUM(statut='rejete') rejetes
            FROM documents WHERE verification_id IN ($in) GROUP BY verification_id") as $e) {
        $etatDocs[(int) $e['verification_id']] = $e;
    }
}
$etatDocs = $etatDocs ?? [];

// Existe-t-il deja un rapport pour ces dossiers ?
$rapportFait = [];
if ($dossiers) {
    foreach (db()->query("SELECT verification_id, envoye_le FROM rapports WHERE verification_id IN ($in) ORDER BY id") as $r) {
        $rapportFait[(int) $r['verification_id']] = $r['envoye_le'];   // null = pas encore transmis
    }
}

$badges = [
    'en_attente' => ['À examiner', 'bg-amber-100 text-amber-700 dark:bg-amber-600/20 dark:text-amber-400', 'clock'],
    'valide'     => ['Validé',     'bg-trust-50 text-trust-700 dark:bg-trust-600/20 dark:text-trust-400', 'check-circle'],
    'rejete'     => ['Rejeté',     'bg-red-100 text-red-700 dark:bg-red-600/20 dark:text-red-400', 'x-circle'],
];

dash_start($u, 'documents');
?>
<h1 class="text-2xl font-extrabold">Documents suivis</h1>
<p class="text-slate-500"><?= $isAdmin
    ? 'Toutes les pièces déposées par les clients, tous dossiers confondus.'
    : 'Les pièces des dossiers de vérification qui vous ont été confiés.' ?></p>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('folder', (int)$agg['dossiers'], 'Dossiers suivis', 'brand', url('/dashboard/agent.php'));
  stat_card('clock', (int)$agg['attente'], 'À examiner', 'amber', url('/dashboard/documents.php?statut=en_attente'));
  stat_card('check-circle', (int)$agg['valides'], 'Validés', 'trust', url('/dashboard/documents.php?statut=valide'));
  stat_card('x-circle', (int)$agg['rejetes'], 'Rejetés', 'red', url('/dashboard/documents.php?statut=rejete'));
  ?>
</div>

<?php if ($filtre): ?>
  <p class="mt-4 flex items-center gap-2 text-sm">
    <span class="rounded-full bg-brand px-3 py-1 font-semibold text-white">Filtre : <?= e($badges[$filtre][0]) ?></span>
    <a href="<?= url('/dashboard/documents.php') ?>" class="font-semibold text-brand hover:underline">Voir tout</a>
  </p>
<?php endif; ?>

<div class="mt-6 space-y-4">
  <?php foreach ($dossiers as $d): $docs = $docsParDossier[(int)$d['id']] ?? []; ?>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="font-bold"><?= e($d['reference']) ?> · <span class="font-normal text-slate-500"><?= verif_statut_label($d['statut']) ?></span></p>
          <p class="mt-1 text-sm text-slate-500">
            <i data-lucide="user" class="inline h-4 w-4"></i>
            <?= e(trim(($d['c_prenom'] ?? '') . ' ' . ($d['c_nom'] ?? ''))) ?: 'Client' ?>
            <?php if ($d['c_tel']): ?>
              · <a href="tel:<?= e(tel_appel($d['c_tel'])) ?>" class="font-semibold text-brand hover:underline"><?= e($d['c_tel']) ?></a>
              · <a href="<?= e(lien_whatsapp($d['c_tel'], 'Bonjour, au sujet de votre dossier de vérification ' . $d['reference'] . ' sur SECURSUUF.')) ?>" target="_blank" rel="noopener" class="font-semibold text-trust hover:underline">WhatsApp</a>
            <?php endif; ?>
            <?php if ($d['localisation']): ?> · <i data-lucide="map-pin" class="inline h-4 w-4"></i> <?= e($d['localisation']) ?><?php endif; ?>
          </p>
        </div>
        <div class="flex items-center gap-2">
          <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-bold text-brand dark:bg-brand-600/15"><?= count($docs) ?> pièce(s)</span>
          <a href="<?= url('/dashboard/agent.php') ?>" class="flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="clipboard-list" class="h-4 w-4"></i>Le dossier</a>
        </div>
      </div>

      <div class="mt-4 space-y-2">
        <?php foreach ($docs as $doc): [$lbl,$cls,$ic] = $badges[$doc['statut'] ?? 'en_attente'] ?? $badges['en_attente']; $ouvrable = $doc['url'] && $doc['url'] !== '#'; ?>
          <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950">
            <div class="flex min-w-0 items-center gap-3">
              <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white text-red-500 shadow-soft dark:bg-slate-900"><i data-lucide="file-text" class="h-5 w-5"></i></span>
              <div class="min-w-0">
                <p class="truncate text-sm font-bold"><?= e($doc['nom_fichier']) ?></p>
                <p class="text-xs text-slate-500">
                  <?= e($doc['type'] ?: 'Document') ?>
                  <span class="ml-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $cls ?>"><i data-lucide="<?= $ic ?>" class="h-3 w-3"></i><?= $lbl ?></span>
                </p>
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <?php if ($ouvrable): ?>
                <a href="<?= e($doc['url']) ?>" target="_blank" class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-2 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="eye" class="h-4 w-4"></i>Ouvrir</a>
                <a href="<?= e($doc['url']) ?>" download class="flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="download" class="h-4 w-4"></i>Télécharger</a>
              <?php else: ?>
                <span class="rounded-lg bg-slate-200 px-3 py-2 text-xs font-semibold text-slate-500 dark:bg-slate-800">Fichier non disponible</span>
              <?php endif; ?>
              <?php if ($doc['statut'] !== 'valide'): ?>
                <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $doc['id'] ?>"><input type="hidden" name="statut" value="valide">
                  <button class="flex items-center gap-1.5 rounded-lg bg-trust px-3 py-2 text-xs font-semibold text-white hover:bg-trust-700"><i data-lucide="check" class="h-4 w-4"></i>Valider</button></form>
              <?php endif; ?>
              <?php if ($doc['statut'] !== 'rejete'): ?>
                <form method="post" class="inline" onsubmit="return confirm('Rejeter cette pièce ? Le client sera notifié.')"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $doc['id'] ?>"><input type="hidden" name="statut" value="rejete">
                  <button class="flex items-center gap-1.5 rounded-lg border border-red-300 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 dark:border-red-600/40"><i data-lucide="x" class="h-4 w-4"></i>Rejeter</button></form>
              <?php endif; ?>
              <?php if ($doc['statut'] !== 'en_attente'): ?>
                <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $doc['id'] ?>"><input type="hidden" name="statut" value="en_attente">
                  <button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Annuler</button></form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$docs): ?><p class="text-sm text-slate-400">Aucune pièce pour ce dossier.</p><?php endif; ?>
      </div>

      <?php
        // ---- Etape suivante : la redaction du rapport ----
        $et       = $etatDocs[(int) $d['id']] ?? null;
        $restant  = $et ? (int) $et['attente'] : 0;
        $examine  = $et && $restant === 0 && (int) $et['total'] > 0;
        $aRapport = array_key_exists((int) $d['id'], $rapportFait);
        $envoyeLe = $rapportFait[(int) $d['id']] ?? null;
        $enMission = in_array($d['statut'], ['mission', 'administratif'], true);
      ?>
      <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
        <?php if ($d['statut'] === 'termine' || $aRapport): ?>
          <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-trust-700 dark:text-trust-400">
            <i data-lucide="check-circle" class="h-4 w-4"></i>
            <?php if ($envoyeLe): ?>
              Rapport déjà envoyé au client le <?= date('d/m/Y', strtotime($envoyeLe)) ?>.
            <?php else: ?>
              Rapport rédigé, pas encore transmis au client.
            <?php endif; ?>
            <a href="<?= url('/dashboard/agent.php?rapport='.(int)$d['id']) ?>" class="text-brand hover:underline">Détail du rapport</a>
            <a href="<?= url('/rapport-pdf.php?ref='.urlencode($d['reference'])) ?>" target="_blank" class="text-brand hover:underline">Voir le PDF</a>
          </p>
        <?php elseif (!$examine): ?>
          <p class="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-400">
            <i data-lucide="clock" class="h-4 w-4"></i>
            <?= $restant ?> pièce(s) restent à examiner avant de pouvoir rédiger le rapport.
          </p>
        <?php elseif ($enMission): ?>
          <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-trust-50 p-3 dark:bg-trust-600/10">
            <p class="flex items-center gap-2 text-sm font-semibold text-trust-700 dark:text-trust-400">
              <i data-lucide="check-check" class="h-4 w-4"></i>
              Toutes les pièces sont examinées (<?= (int)$et['valides'] ?> validée(s), <?= (int)$et['rejetes'] ?> rejetée(s)).
            </p>
            <a href="<?= url('/dashboard/agent.php?rapport='.(int)$d['id']) ?>" class="flex items-center gap-2 rounded-xl bg-trust px-4 py-2.5 text-sm font-semibold text-white hover:bg-trust-700">
              <i data-lucide="file-pen" class="h-4 w-4"></i>Étape suivante : rédiger le rapport
            </a>
          </div>
        <?php else: ?>
          <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-brand-50 p-3 dark:bg-brand-600/10">
            <p class="flex items-center gap-2 text-sm font-semibold text-brand">
              <i data-lucide="check-check" class="h-4 w-4"></i>
              Pièces examinées. Prenez la mission en charge pour rédiger le rapport.
            </p>
            <a href="<?= url('/dashboard/agent.php?rapport='.(int)$d['id']) ?>" class="flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">
              <i data-lucide="arrow-right" class="h-4 w-4"></i>Ouvrir le dossier
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$dossiers): ?>
    <div class="grid place-items-center rounded-2xl border border-dashed border-slate-300 py-20 text-center dark:border-slate-700">
      <i data-lucide="folder-open" class="h-12 w-12 text-slate-300"></i>
      <p class="mt-3 font-semibold">Aucun document à examiner</p>
      <p class="text-sm text-slate-400"><?= $filtre ? 'Aucune pièce avec ce statut.' : 'Les documents apparaîtront ici dès qu\'un dossier vous sera confié.' ?></p>
    </div>
  <?php endif; ?>
</div>
<?= pagination($page, $totalDossiers, $perPage, $_GET) ?>
<?php dash_end(); ?>
