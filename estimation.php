<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Estimation IA';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $region = trim($_POST['region'] ?? '');
    $surf   = max(1, (int) ($_POST['superficie'] ?? 0));
    $doc    = $_POST['type_document'] ?? 'titre_foncier';

    // Prix moyen au m2 dans la region (sinon global)
    $st = db()->prepare("SELECT AVG(prix/superficie) FROM terrains WHERE region=? AND superficie>0");
    $st->execute([$region]);
    $pm2 = (float) $st->fetchColumn();
    if ($pm2 <= 0) $pm2 = (float) db()->query("SELECT AVG(prix/superficie) FROM terrains WHERE superficie>0")->fetchColumn();
    if ($pm2 <= 0) $pm2 = 50000;

    // Facteur selon le document (sécurité juridique)
    $facteur = ['titre_foncier'=>1.10,'bail'=>0.95,'deliberation'=>0.88,'plan_cadastral'=>0.92,'permis'=>0.9][$doc] ?? 1.0;

    $estim = $pm2 * $surf * $facteur;
    $result = [
        'pm2'   => round($pm2),
        'min'   => round($estim * 0.88),
        'best'  => round($estim),
        'max'   => round($estim * 1.12),
        'region'=> $region, 'surf' => $surf,
    ];
    // Comparables
    $cmp = db()->prepare("SELECT titre,prix,superficie,commune FROM terrains WHERE region=? AND valide=1 ORDER BY ABS(superficie-?) ASC LIMIT 3");
    $cmp->execute([$region, $surf]);
    $result['comparables'] = $cmp->fetchAll();
}
$regions = db()->query("SELECT DISTINCT region FROM terrains ORDER BY region")->fetchAll(PDO::FETCH_COLUMN);
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
  <div class="text-center">
    <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-gradient-to-br from-brand to-trust text-white"><i data-lucide="trending-up" class="h-7 w-7"></i></span>
    <h1 class="mt-4 text-3xl font-extrabold">Estimation IA d'un terrain</h1>
    <p class="mt-2 text-slate-500">Obtenez une fourchette de prix basée sur le quartier, la surface et les ventes voisines.</p>
  </div>

  <form method="post" class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900">
    <div class="grid gap-4 sm:grid-cols-3">
      <div><label class="mb-1.5 block text-sm font-semibold">Région</label>
        <select name="region" class="<?= $champ ?>"><?php foreach ($regions as $r): ?><option <?= ($result['region']??'')===$r?'selected':'' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Superficie (m²)</label>
        <input type="number" name="superficie" value="<?= (int)($result['surf'] ?? 300) ?>" required class="<?= $champ ?>"></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Document</label>
        <select name="type_document" class="<?= $champ ?>">
          <?php foreach (['titre_foncier'=>'Titre foncier','bail'=>'Bail','deliberation'=>'Délibération','plan_cadastral'=>'Plan cadastral','permis'=>'Permis'] as $k=>$v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <button class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-brand py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="sparkles" class="h-5 w-5"></i>Estimer le prix</button>
  </form>

  <?php if ($result): ?>
    <div class="mt-6 rounded-3xl border border-trust/30 bg-trust-50 p-6 text-center dark:bg-trust-600/10">
      <p class="text-sm font-semibold text-trust-700">Estimation pour <?= (int)$result['surf'] ?> m² en région de <?= e($result['region']) ?></p>
      <p class="mt-2 text-4xl font-extrabold text-trust-700"><?= format_prix($result['best']) ?></p>
      <p class="mt-1 text-sm text-slate-500">Fourchette : <?= format_prix($result['min']) ?> — <?= format_prix($result['max']) ?></p>
      <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-500 dark:bg-slate-900">
        <i data-lucide="ruler" class="h-4 w-4 text-brand"></i>Prix moyen estimé : <?= format_prix($result['pm2']) ?>/m²
      </div>
    </div>
    <?php if ($result['comparables']): ?>
    <div class="mt-6">
      <h3 class="font-bold">Terrains comparables</h3>
      <div class="mt-3 space-y-2">
        <?php foreach ($result['comparables'] as $c): ?>
          <div class="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
            <span><?= e($c['titre']) ?> <span class="text-slate-400">· <?= e($c['commune']) ?> · <?= format_superficie($c['superficie']) ?></span></span>
            <span class="font-semibold text-brand"><?= format_prix($c['prix']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <p class="mt-4 text-center text-xs text-slate-400">Estimation indicative générée par l'IA SECURSUUF. Ne constitue pas une évaluation officielle.</p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
