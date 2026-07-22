<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Suivre un dossier';

$ref = trim($_GET['ref'] ?? '');
$v = null; $rapport = null; $agent = null; $paiement = null;
if ($ref !== '') {
    $stmt = db()->prepare('SELECT * FROM verifications WHERE reference = ?');
    $stmt->execute([$ref]);
    $v = $stmt->fetch();
    if ($v) {
        if ($v['agent_id']) { $a = db()->prepare('SELECT prenom,nom,telephone FROM utilisateurs WHERE id=?'); $a->execute([$v['agent_id']]); $agent = $a->fetch(); }
        $r = db()->prepare('SELECT * FROM rapports WHERE verification_id=? ORDER BY id DESC LIMIT 1'); $r->execute([$v['id']]); $rapport = $r->fetch();
        $docs = db()->prepare('SELECT * FROM documents WHERE verification_id=?'); $docs->execute([$v['id']]); $docs = $docs->fetchAll();
        $pq = db()->prepare('SELECT * FROM paiements WHERE verification_id=? ORDER BY id DESC LIMIT 1'); $pq->execute([$v['id']]); $paiement = $pq->fetch();
    }
}
$etapes = verif_etapes();
$etapeCourante = $v ? verif_etape_num($v['statut']) : 0;
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
  <h1 class="text-3xl font-extrabold">Suivi de vérification</h1>
  <p class="mt-2 text-slate-500">Saisissez votre numéro de dossier (ex : VER-<?= date('Y') ?>-000258).</p>

  <form method="get" class="mt-5 flex gap-2">
    <div class="flex flex-1 items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-900">
      <i data-lucide="search" class="h-5 w-5 text-slate-400"></i>
      <input name="ref" value="<?= e($ref) ?>" placeholder="VER-<?= date('Y') ?>-000000" class="w-full bg-transparent py-3 text-sm outline-none">
    </div>
    <button class="rounded-xl bg-brand px-6 font-semibold text-white hover:bg-brand-700">Rechercher</button>
  </form>

  <?php if ($ref !== '' && !$v): ?>
    <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-800">Aucun dossier trouvé pour ce numéro.</div>
  <?php endif; ?>

  <?php if ($v): [$rLabel,$rColor,$rDesc] = resultat_verif($v['resultat']); ?>

    <?php if ($paiement && $paiement['statut'] === 'en_attente' && $v['statut'] !== 'annule'): $estSolde = $v['statut'] === 'termine'; ?>
    <!-- Paiement requis : acompte (démarrage) ou solde (après finalisation) -->
    <div class="mt-8 rounded-3xl border-2 border-orange-300 bg-orange-50 p-6 shadow-card dark:border-orange-600/40 dark:bg-orange-600/10">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-start gap-3">
          <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-orange-500 text-white"><i data-lucide="smartphone" class="h-6 w-6"></i></span>
          <div>
            <p class="text-lg font-extrabold text-orange-700 dark:text-orange-400"><?= $estSolde ? 'Solde à régler (50%)' : 'Acompte à régler (50%)' ?></p>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
              <?php if ($estSolde): ?>
                Votre dossier est finalisé. Réglez le <b>solde de <?= format_prix($paiement['montant']) ?></b> via <b><?= $paiement['methode'] === 'wave' ? 'Wave' : 'Orange Money' ?></b> pour clôturer votre dossier.
              <?php else: ?>
                Réglez l'<b>acompte de <?= format_prix($paiement['montant']) ?></b> (50 %) via <b><?= $paiement['methode'] === 'wave' ? 'Wave' : 'Orange Money' ?></b>. Le traitement démarre <b>dès que l'administrateur aura confirmé la réception</b>. Le solde de <?= format_prix(VERIF_SOLDE) ?> sera à régler après la finalisation.
              <?php endif; ?>
            </p>
          </div>
        </div>
        <a href="<?= url('/verifier.php?paye='.urlencode($v['reference']).'&via='.($paiement['methode'] ?: 'wave')) ?>" class="flex items-center gap-2 rounded-xl bg-trust px-5 py-3 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="smartphone" class="h-5 w-5"></i><?= $estSolde ? 'Régler le solde' : 'Régler l\'acompte' ?></a>
      </div>
    </div>
    <?php elseif ($paiement && $paiement['statut'] === 'reussi'): ?>
    <p class="mt-8 flex items-center gap-2 rounded-2xl border border-trust/30 bg-trust-50 p-3 text-sm font-semibold text-trust-700 dark:border-trust-600/30 dark:bg-trust-600/10 dark:text-trust-400"><i data-lucide="badge-check" class="h-5 w-5"></i><?= $v['statut']==='termine' ? 'Dossier intégralement réglé.' : 'Acompte réglé — dossier en traitement.' ?></p>
    <?php endif; ?>

    <!-- Carte resultat -->
    <div class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <p class="text-sm text-slate-500">Dossier</p>
          <p class="text-2xl font-extrabold"><?= e($v['reference']) ?></p>
          <p class="mt-1 text-sm text-slate-500"><i data-lucide="map-pin" class="inline h-4 w-4"></i> <?= e($v['localisation'] ?: 'Localisation non précisée') ?></p>
          <a href="<?= url('/rapport-pdf.php?ref='.urlencode($v['reference'])) ?>" target="_blank" class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-brand hover:underline"><i data-lucide="file-down" class="h-4 w-4"></i>Télécharger le PDF du dossier</a>
        </div>
        <div class="rounded-2xl px-5 py-3 text-center ring-1
          <?= ['green'=>'bg-trust-50 ring-trust-200 text-trust-700','amber'=>'bg-amber-50 ring-amber-200 text-amber-700','orange'=>'bg-orange-50 ring-orange-200 text-orange-700','red'=>'bg-red-50 ring-red-200 text-red-700','blue'=>'bg-brand-50 ring-brand-200 text-brand-700'][$rColor] ?>">
          <p class="text-xs font-semibold uppercase tracking-wide">Résultat</p>
          <p class="mt-1 text-lg font-extrabold"><?= $rLabel ?></p>
        </div>
      </div>

    </div>

    <!-- Documents transmis -->
    <div class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h2 class="flex items-center gap-2 text-lg font-bold"><i data-lucide="paperclip" class="h-5 w-5 text-brand"></i>Documents transmis</h2>
      <div class="mt-3 space-y-2">
        <?php foreach (($docs ?? []) as $d): ?>
          <a href="<?= e($d['url']) ?>" <?= $d['url']!=='#'?'target="_blank"':'' ?> class="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-sm hover:border-brand dark:border-slate-800">
            <span class="flex items-center gap-2"><i data-lucide="file-text" class="h-5 w-5 text-red-500"></i><?= e($d['nom_fichier']) ?></span>
            <i data-lucide="download" class="h-4 w-4 text-slate-400"></i>
          </a>
        <?php endforeach; ?>
        <?php if (empty($docs)): ?><p class="text-sm text-slate-400">Aucun document n'a été joint à ce dossier.</p><?php endif; ?>
      </div>
    </div>

    <!-- Traqueur d'etapes -->
    <div class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h2 class="text-lg font-bold">Progression</h2>
      <div class="mt-5">
        <?php foreach ($etapes as $n => [$icon,$titre,$desc]):
          $done = $n < $etapeCourante; $current = $n == $etapeCourante; ?>
          <div class="step-item relative flex gap-4 pb-6 last:pb-0">
            <div class="step-line relative">
              <span class="grid h-12 w-12 place-items-center rounded-full <?= $done?'bg-trust text-white':($current?'bg-brand text-white ring-4 ring-brand/20':'bg-slate-200 text-slate-400 dark:bg-slate-800') ?>">
                <i data-lucide="<?= $done?'check':$icon ?>" class="h-5 w-5"></i>
              </span>
            </div>
            <div class="pt-1.5">
              <p class="font-bold <?= $current?'text-brand':'' ?>"><?= $titre ?> <?php if($current): ?><span class="ml-1 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand dark:bg-brand-600/15">En cours</span><?php endif; ?></p>
              <p class="text-sm text-slate-500"><?= $desc ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($agent): ?>
    <div class="mt-6 flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
      <span class="grid h-12 w-12 place-items-center rounded-full bg-gradient-to-br from-brand to-trust font-bold text-white"><?= strtoupper(substr($agent['prenom'],0,1)) ?></span>
      <div><p class="text-xs text-slate-500">Agent assigné</p><p class="font-bold"><?= e($agent['prenom'].' '.$agent['nom']) ?></p></div>
      <span class="ml-auto flex items-center gap-1 text-sm text-slate-500"><i data-lucide="phone" class="h-4 w-4"></i><?= e($agent['telephone']) ?></span>
    </div>
    <?php endif; ?>

    <?php if ($rapport): ?>
    <div class="mt-6 rounded-3xl border border-trust/30 bg-trust-50 p-6 dark:bg-trust-600/10">
      <div class="flex items-center gap-2 font-bold text-trust-700"><i data-lucide="file-check" class="h-5 w-5"></i>Rapport final</div>
      <p class="mt-3 text-sm text-slate-700 dark:text-slate-200"><?= nl2br(e($rapport['contenu'])) ?></p>
      <div class="mt-4 flex flex-wrap items-center gap-4 text-sm">
        <span class="flex items-center gap-1.5"><i data-lucide="<?= $rapport['limites_ok']?'check-circle':'x-circle' ?>" class="h-4 w-4 <?= $rapport['limites_ok']?'text-trust-600':'text-red-500' ?>"></i>Limites vérifiées</span>
        <span class="flex items-center gap-1.5"><i data-lucide="<?= $rapport['gps_confirme']?'check-circle':'x-circle' ?>" class="h-4 w-4 <?= $rapport['gps_confirme']?'text-trust-600':'text-red-500' ?>"></i>GPS confirmé</span>
        <span class="flex items-center gap-1.5"><i data-lucide="pen-tool" class="h-4 w-4 text-brand"></i>Signé : <?= e($rapport['signature']) ?></span>
      </div>
      <a href="<?= url('/rapport-pdf.php?ref='.urlencode($v['reference'])) ?>" target="_blank" class="mt-5 inline-flex items-center gap-2 rounded-xl bg-trust px-5 py-2.5 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="download" class="h-4 w-4"></i>Télécharger le rapport PDF</a>
    </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
