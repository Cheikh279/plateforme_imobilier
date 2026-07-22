<?php
/**
 * Mes vérifications — espace client.
 * Tous les dossiers du client, classés : en cours / terminés / annulés.
 * Dès que l'agent a transmis le rapport final, le dossier est clos et téléchargeable.
 */
require_once __DIR__ . '/common.php';
require_login();
$u   = current_user();
$uid = (int) $u['id'];

// Filtre : tous | encours | termine | annule
$f = in_array($_GET['f'] ?? '', ['encours', 'termine', 'annule'], true) ? $_GET['f'] : '';

$where = 'v.user_id = ?';
if ($f === 'encours')      { $where .= " AND v.statut NOT IN ('termine','annule')"; }
elseif ($f === 'termine')  { $where .= " AND v.statut = 'termine'"; }
elseif ($f === 'annule')   { $where .= " AND v.statut = 'annule'"; }

// Compteurs (sur l'ensemble des dossiers, pas seulement la page)
$c = db()->prepare("SELECT COUNT(*) total,
        SUM(statut NOT IN ('termine','annule')) encours,
        SUM(statut='termine') termine,
        SUM(statut='annule') annule
    FROM verifications WHERE user_id=?");
$c->execute([$uid]);
$stats = $c->fetch();

// Dossiers + agent + dernier rapport (une seule requête)
$perPage = 10;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$cnt = db()->prepare("SELECT COUNT(*) FROM verifications v WHERE $where");
$cnt->execute([$uid]);
$total = (int) $cnt->fetchColumn();

$q = db()->prepare("SELECT v.*,
        ag.prenom a_prenom, ag.nom a_nom, ag.telephone a_tel, ag.role a_role,
        r.id rapport_id, r.contenu r_contenu, r.signature r_signature,
        r.signe_le r_signe_le, r.envoye_le r_envoye_le,
        p.statut pay_statut, p.montant pay_montant, p.methode pay_methode
    FROM verifications v
    LEFT JOIN utilisateurs ag ON ag.id = v.agent_id
    LEFT JOIN rapports r ON r.id = (SELECT id FROM rapports WHERE verification_id = v.id ORDER BY id DESC LIMIT 1)
    LEFT JOIN paiements p ON p.id = (SELECT id FROM paiements WHERE verification_id = v.id ORDER BY id DESC LIMIT 1)
    WHERE $where
    ORDER BY FIELD(v.statut,'mission','administratif','assigne','analyse','nouveau','termine','annule'), v.cree_le DESC
    LIMIT $perPage OFFSET $offset");
$q->execute([$uid]);
$dossiers = $q->fetchAll();

// Nombre de pièces par dossier (requête groupée, pas de N+1)
$nbDocs = [];
if ($dossiers) {
    $in = implode(',', array_map('intval', array_column($dossiers, 'id')));
    foreach (db()->query("SELECT verification_id, COUNT(*) n FROM documents WHERE verification_id IN ($in) GROUP BY verification_id") as $d) {
        $nbDocs[(int) $d['verification_id']] = (int) $d['n'];
    }
}

$libEtapes = array_map(fn($e) => $e[1], verif_etapes());   // [1=>'Dossier créé', ...]

dash_start($u, 'mesverifs');
?>
<h1 class="text-2xl font-extrabold">Mes vérifications</h1>
<p class="text-slate-500">Suivez vos dossiers en cours et retrouvez les rapports de vos terrains vérifiés.</p>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('folder', (int)$stats['total'], 'Dossiers au total', 'brand', url('/dashboard/verifications.php'));
  stat_card('loader', (int)$stats['encours'], 'En cours', 'amber', url('/dashboard/verifications.php?f=encours'));
  stat_card('badge-check', (int)$stats['termine'], 'Terminés', 'trust', url('/dashboard/verifications.php?f=termine'));
  stat_card('ban', (int)$stats['annule'], 'Annulés', 'red', url('/dashboard/verifications.php?f=annule'));
  ?>
</div>

<div class="mt-6 flex flex-wrap items-center gap-2">
  <?php foreach (['' => 'Tous', 'encours' => 'En cours', 'termine' => 'Terminés', 'annule' => 'Annulés'] as $k => $lib): ?>
    <a href="<?= url('/dashboard/verifications.php' . ($k ? '?f=' . $k : '')) ?>"
       class="rounded-full px-4 py-1.5 text-sm font-semibold <?= $f === $k ? 'bg-brand text-white' : 'border border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800' ?>"><?= $lib ?></a>
  <?php endforeach; ?>
  <a href="<?= url('/verifier.php') ?>" class="ml-auto flex items-center gap-1.5 rounded-xl bg-trust px-4 py-2 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="plus" class="h-4 w-4"></i>Nouvelle demande</a>
</div>

<div class="mt-6 space-y-4">
  <?php foreach ($dossiers as $v):
      [$rLbl] = resultat_verif($v['resultat']);
      $clos    = $v['statut'] === 'termine';
      $annule  = $v['statut'] === 'annule';
      $pret    = $clos && !empty($v['rapport_id']) && !empty($v['r_envoye_le']);
      $aPayer  = ($v['pay_statut'] ?? '') === 'en_attente' && !$annule;
      $etNum   = verif_etape_num($v['statut']);
      $pct     = (int) round($etNum / VERIF_NB_ETAPES * 100);
      $bord    = $pret ? 'border-trust/50 bg-trust-50/40 dark:border-trust-600/40 dark:bg-trust-600/10'
               : ($annule ? 'border-red-200 bg-red-50/40 dark:border-red-600/30 dark:bg-red-600/5'
               : 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900');
  ?>
    <div class="rounded-2xl border p-5 shadow-soft <?= $bord ?>">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <p class="font-bold"><?= e($v['reference']) ?>
            <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold <?= $pret ? 'bg-trust text-white' : ($annule ? 'bg-red-100 text-red-700 dark:bg-red-600/20 dark:text-red-400' : ($aPayer ? 'bg-orange-100 text-orange-700 dark:bg-orange-600/20 dark:text-orange-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-600/20 dark:text-amber-400')) ?>">
              <?= $pret ? 'Terminé' : ($annule ? 'Annulé' : ($aPayer ? 'À payer' : 'En cours')) ?>
            </span>
          </p>
          <p class="mt-1 text-sm text-slate-500"><i data-lucide="map-pin" class="inline h-4 w-4"></i> <?= e($v['localisation'] ?: 'Localisation non précisée') ?></p>
          <div class="mt-2 flex flex-wrap gap-2 text-xs">
            <?php foreach (['TF'=>$v['num_titre_foncier'],'Bail'=>$v['num_bail'],'Lot'=>$v['num_lot'],'Parcelle'=>$v['num_parcelle']] as $k=>$val): if($val): ?>
              <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold dark:bg-slate-800"><?= $k ?> : <?= e($val) ?></span>
            <?php endif; endforeach; ?>
            <?php if (!empty($nbDocs[(int)$v['id']])): ?>
              <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold dark:bg-slate-800"><i data-lucide="paperclip" class="inline h-3 w-3"></i> <?= $nbDocs[(int)$v['id']] ?> pièce(s)</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="text-right">
          <p class="text-sm font-bold"><?= $rLbl ?></p>
          <p class="text-xs text-slate-400">Déposé le <?= date('d/m/Y', strtotime($v['cree_le'])) ?></p>
        </div>
      </div>

      <?php if (!$annule): ?>
        <div class="mt-4">
          <div class="flex items-center gap-2">
            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
              <div class="h-full rounded-full <?= $pret ? 'bg-trust' : 'bg-gradient-to-r from-brand to-trust' ?>" style="width: <?= $pct ?>%"></div>
            </div>
            <span class="whitespace-nowrap text-xs font-semibold text-slate-500">étape <?= $etNum ?>/<?= VERIF_NB_ETAPES ?></span>
          </div>
          <p class="mt-1 text-xs text-slate-500"><?= e($libEtapes[$etNum] ?? '') ?></p>
        </div>
      <?php endif; ?>

      <?php if ($v['agent_id'] && !$annule): ?>
        <p class="mt-3 text-xs text-slate-500"><i data-lucide="user-check" class="inline h-3.5 w-3.5 text-brand"></i>
          Suivi par <span class="font-semibold"><?= e(trim($v['a_prenom'] . ' ' . $v['a_nom'])) ?></span></p>
      <?php endif; ?>

      <!-- Zone d'action : le rapport final clôt le processus -->
      <div class="mt-4 border-t border-slate-200/70 pt-4 dark:border-slate-700/50">
        <?php if (($v['pay_statut'] ?? '') === 'en_attente' && !$annule): $estSolde = $v['statut'] === 'termine'; ?>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="flex items-center gap-2 text-sm font-semibold text-orange-700 dark:text-orange-400"><i data-lucide="smartphone" class="h-4 w-4"></i>
              <?= $estSolde
                ? 'Solde (50%) à régler — ' . format_prix($v['pay_montant']) . ' après finalisation.'
                : 'Acompte (50%) à régler — ' . format_prix($v['pay_montant']) . ' pour lancer le traitement.' ?></p>
            <a href="<?= url('/verifier.php?paye='.urlencode($v['reference']).'&via='.($v['pay_methode'] ?: 'wave')) ?>" class="flex items-center gap-2 rounded-xl bg-trust px-5 py-2.5 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="smartphone" class="h-4 w-4"></i><?= $estSolde ? 'Régler le solde' : 'Régler l\'acompte' ?></a>
          </div>
        <?php elseif ($pret): ?>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="flex items-center gap-2 text-sm font-semibold text-trust-700 dark:text-trust-400">
              <i data-lucide="badge-check" class="h-5 w-5"></i>
              Vérification terminée — rapport final transmis le <?= date('d/m/Y', strtotime($v['r_envoye_le'])) ?>
            </p>
            <div class="flex gap-2">
              <a href="<?= url('/suivi.php?ref='.urlencode($v['reference'])) ?>" class="flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="eye" class="h-4 w-4"></i>Consulter</a>
              <a href="<?= url('/rapport-pdf.php?ref='.urlencode($v['reference'])) ?>" target="_blank" class="flex items-center gap-2 rounded-xl bg-trust px-5 py-2.5 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="download" class="h-4 w-4"></i>Télécharger le rapport</a>
            </div>
          </div>
        <?php elseif ($clos): ?>
          <p class="flex items-center gap-2 text-sm text-slate-500"><i data-lucide="clock" class="h-4 w-4"></i>
            Vérification achevée. Le rapport final vous sera transmis par l'agent très prochainement.</p>
        <?php elseif ($annule): ?>
          <p class="flex items-center gap-2 text-sm font-semibold text-red-600"><i data-lucide="ban" class="h-4 w-4"></i>
            Dossier annulé. Contactez-nous pour toute précision.</p>
        <?php else: ?>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="flex items-center gap-2 text-sm text-slate-500"><i data-lucide="loader" class="h-4 w-4 text-amber-500"></i>
              Vérification en cours — le rapport sera disponible ici une fois la mission terminée.</p>
            <a href="<?= url('/suivi.php?ref='.urlencode($v['reference'])) ?>" class="flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="route" class="h-4 w-4"></i>Suivre le dossier</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$dossiers): ?>
    <div class="grid place-items-center rounded-2xl border border-dashed border-slate-300 py-20 text-center dark:border-slate-700">
      <i data-lucide="shield-check" class="h-12 w-12 text-slate-300"></i>
      <p class="mt-3 font-semibold"><?= $f ? 'Aucun dossier dans cette catégorie' : 'Aucune demande de vérification' ?></p>
      <a href="<?= url('/verifier.php') ?>" class="mt-3 rounded-xl bg-trust px-5 py-2.5 text-sm font-semibold text-white hover:bg-trust-700">Faire vérifier mon terrain</a>
    </div>
  <?php endif; ?>
</div>
<?= pagination($page, $total, $perPage, $_GET) ?>
<?php dash_end(); ?>
