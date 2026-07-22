<?php
require_once __DIR__ . '/common.php';
require_role('acheteur');
$u = current_user();
$uid = (int) $u['id'];

$favoris = db()->prepare("SELECT t.*, (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) photo
    FROM favoris f JOIN terrains t ON t.id=f.terrain_id WHERE f.user_id=? ORDER BY f.cree_le DESC");
$favoris->execute([$uid]); $favoris = $favoris->fetchAll();

// Demandes de verification + rapport transmis par l'agent (une seule requete)
$verifs = db()->prepare("SELECT v.*, r.id rapport_id, r.resultat r_resultat, r.signature r_signature,
                                r.signe_le r_signe_le, r.envoye_le r_envoye_le,
                                p.statut pay_statut, p.montant pay_montant, p.methode pay_methode
                         FROM verifications v
                         LEFT JOIN rapports r ON r.id = (
                             SELECT id FROM rapports WHERE verification_id = v.id ORDER BY id DESC LIMIT 1)
                         LEFT JOIN paiements p ON p.id = (
                             SELECT id FROM paiements WHERE verification_id = v.id ORDER BY id DESC LIMIT 1)
                         WHERE v.user_id=? ORDER BY v.cree_le DESC");
$verifs->execute([$uid]); $verifs = $verifs->fetchAll();
$achats = db()->prepare("SELECT v.*, t.titre, t.reference tref FROM ventes v JOIN terrains t ON t.id=v.terrain_id WHERE v.acheteur_id=? ORDER BY v.cree_le DESC"); $achats->execute([$uid]); $achats = $achats->fetchAll();
$paiements = db()->prepare("SELECT * FROM paiements WHERE user_id=? ORDER BY cree_le DESC"); $paiements->execute([$uid]); $paiements = $paiements->fetchAll();
$visites = db()->prepare("SELECT vi.*, t.titre, t.id tid FROM visites vi JOIN terrains t ON t.id=vi.terrain_id WHERE vi.user_id=? ORDER BY vi.cree_le DESC"); $visites->execute([$uid]); $visites = $visites->fetchAll();

dash_start($u, 'accueil');
?>
<h1 class="text-2xl font-extrabold">Bonjour <?= e($u['prenom']) ?> 👋</h1>
<p class="text-slate-500">Voici l'état de vos terrains, achats et vérifications.</p>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('heart', count($favoris), 'Favoris', 'brand', '#favorisSection');
  stat_card('shopping-bag', count($achats), 'Achats', 'trust', '#achatsSection');
  stat_card('shield-check', count($verifs), 'Vérifications', 'brand', url('/dashboard/verifications.php'));
  stat_card('credit-card', count($paiements), 'Paiements', 'trust', '#achatsSection');
  ?>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-[1fr_320px]">
  <div class="space-y-6">
    <!-- Verifications -->
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-bold">Mes demandes de vérification</h3>
      <span class="flex items-center gap-3">
        <a href="<?= url('/dashboard/verifications.php') ?>" class="text-sm font-semibold text-brand hover:underline">Tout voir →</a>
        <a href="<?= url('/verifier.php') ?>" class="text-sm font-semibold text-trust hover:underline">+ Nouvelle vérification</a>
      </span></div>
      <div class="mt-4 space-y-2">
        <?php foreach ($verifs as $v): [$lbl,$col] = resultat_verif($v['resultat']); $etNum = verif_etape_num($v['statut']); $pct = (int) round($etNum/VERIF_NB_ETAPES*100); ?>
          <?php
            $rapportPret = !empty($v['rapport_id']) && !empty($v['r_envoye_le']);
            $aPayer = ($v['pay_statut'] ?? '') === 'en_attente' && $v['statut'] !== 'annule';
          ?>
          <div class="rounded-xl border p-3 <?= $aPayer ? 'border-orange-300 bg-orange-50/50 dark:border-orange-600/40 dark:bg-orange-600/10' : ($rapportPret ? 'border-trust/50 bg-trust-50/50 dark:border-trust-600/40 dark:bg-trust-600/10' : 'border-slate-200 dark:border-slate-800') ?>">
            <a href="<?= url('/suivi.php?ref='.$v['reference']) ?>" class="block hover:opacity-80">
              <div class="flex items-center justify-between">
                <div><p class="font-semibold"><?= e($v['reference']) ?></p><p class="text-xs text-slate-500"><?= e($v['localisation'] ?: '—') ?></p></div>
                <span class="text-sm font-bold <?= $aPayer ? 'text-orange-600' : '' ?>"><?= $aPayer ? 'À payer' : $lbl ?></span>
              </div>
              <?php if (!$aPayer): ?>
              <div class="mt-2 flex items-center gap-2">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-gradient-to-r from-brand to-trust" style="width: <?= $pct ?>%"></div></div>
                <span class="text-xs font-semibold text-slate-500">étape <?= $etNum ?>/<?= VERIF_NB_ETAPES ?></span>
              </div>
              <?php endif; ?>
            </a>
            <?php if ($aPayer): $estSolde = $v['statut'] === 'termine'; ?>
              <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-orange-200 pt-3 dark:border-orange-600/30">
                <p class="flex items-center gap-1.5 text-xs font-semibold text-orange-700 dark:text-orange-400"><i data-lucide="smartphone" class="h-4 w-4"></i><?= $estSolde ? 'Solde (50%) à régler' : 'Acompte (50%) pour démarrer' ?></p>
                <a href="<?= url('/verifier.php?paye='.urlencode($v['reference']).'&via='.($v['pay_methode'] ?: 'wave')) ?>" class="flex items-center gap-1.5 rounded-lg bg-trust px-3 py-1.5 text-xs font-semibold text-white hover:bg-trust-700"><i data-lucide="smartphone" class="h-4 w-4"></i>Régler <?= format_prix($v['pay_montant']) ?></a>
              </div>
            <?php elseif ($rapportPret): ?>
              <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-trust/30 pt-3">
                <p class="flex items-center gap-1.5 text-xs font-semibold text-trust-700 dark:text-trust-400">
                  <i data-lucide="badge-check" class="h-4 w-4"></i>
                  Rapport transmis le <?= date('d/m/Y', strtotime($v['r_envoye_le'])) ?>
                </p>
                <a href="<?= url('/rapport-pdf.php?ref='.urlencode($v['reference'])) ?>" target="_blank"
                   class="flex items-center gap-2 rounded-lg bg-trust px-3 py-2 text-xs font-semibold text-white hover:bg-trust-700">
                  <i data-lucide="download" class="h-4 w-4"></i>Télécharger le rapport
                </a>
              </div>
            <?php elseif (!empty($v['rapport_id'])): ?>
              <p class="mt-3 flex items-center gap-1.5 border-t border-slate-200 pt-3 text-xs text-slate-400 dark:border-slate-800">
                <i data-lucide="clock" class="h-4 w-4"></i>Rapport rédigé, en attente de transmission par l'agent.
              </p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if(!$verifs): ?><p class="text-sm text-slate-400">Aucune demande. <a href="<?= url('/verifier.php') ?>" class="text-brand">Faire vérifier un terrain →</a></p><?php endif; ?>
      </div>
    </div>

    <!-- Favoris -->
    <div id="favorisSection" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="font-bold">Mes favoris</h3>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <?php foreach (array_slice($favoris,0,4) as $t): require __DIR__ . '/../includes/land_card.php'; endforeach; ?>
        <?php if(!$favoris): ?><p class="text-sm text-slate-400">Aucun favori pour le moment.</p><?php endif; ?>
      </div>
    </div>

    <!-- Achats & paiements -->
    <div id="achatsSection" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="font-bold">Mes achats & paiements</h3>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="text-left text-slate-400"><tr><th class="py-2">Objet</th><th>Montant</th><th>Méthode</th><th>Statut</th><th>Reçu</th></tr></thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($paiements as $p): ?>
              <?php
                $pst = ['reussi'=>['Réussi','bg-trust-50 text-trust-700'],'en_attente'=>['En attente','bg-amber-50 text-amber-700'],'echoue'=>['Échoué','bg-red-50 text-red-600'],'rembourse'=>['Remboursé','bg-slate-100 text-slate-600']][$p['statut']] ?? ['—','bg-slate-100 text-slate-600'];
              ?>
              <tr><td class="py-2.5 pr-2"><?= e($p['objet']) ?></td><td class="font-semibold"><?= format_prix($p['montant']) ?></td>
              <td><?= strtoupper(str_replace('_',' ',$p['methode'])) ?></td>
              <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold <?= $pst[1] ?>"><?= $pst[0] ?></span></td>
              <td><?php if($p['statut']==='reussi'): ?><a href="<?= url('/recu-pdf.php?id='.$p['id']) ?>" target="_blank" class="inline-flex items-center gap-1 text-brand hover:underline"><i data-lucide="download" class="h-4 w-4"></i>PDF</a><?php else: ?><span class="text-slate-300">—</span><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if(!$paiements): ?><tr><td colspan="5" class="py-4 text-slate-400">Aucun paiement.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="space-y-6">
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="flex items-center gap-2 font-bold"><i data-lucide="calendar-check" class="h-5 w-5 text-brand"></i>Mes visites</h3>
      <div class="mt-3 space-y-2">
        <?php foreach ($visites as $vi): ?>
          <a href="<?= url('/annonce.php?id='.$vi['tid']) ?>" class="block rounded-xl bg-slate-50 p-3 hover:bg-slate-100 dark:bg-slate-950 dark:hover:bg-slate-800">
            <div class="flex items-center justify-between"><p class="text-sm font-semibold"><?= e($vi['titre']) ?></p>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $vi['statut']==='confirmee'?'bg-trust-50 text-trust-700':($vi['statut']==='annulee'?'bg-red-50 text-red-600':'bg-amber-50 text-amber-700') ?>"><?= ucfirst($vi['statut']) ?></span></div>
            <?php if ($vi['date_souhaitee']): ?><p class="text-xs text-slate-500"><?= date('d/m/Y', strtotime($vi['date_souhaitee'])) ?></p><?php endif; ?>
          </a>
        <?php endforeach; ?>
        <?php if(!$visites): ?><p class="text-sm text-slate-400">Aucune visite demandée.</p><?php endif; ?>
      </div>
    </div>
    <?php dash_notifications($uid); ?>
  </div>
</div>
<?php dash_end(); ?>
