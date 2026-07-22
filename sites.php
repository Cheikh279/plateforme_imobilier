<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Nos sites';

$q      = trim($_GET['q'] ?? '');
$region = trim($_GET['region'] ?? '');

$where = ['1=1']; $args = [];
if ($q !== '')      { $where[] = '(s.nom LIKE ? OR s.commune LIKE ? OR s.region LIKE ? OR s.quartier LIKE ?)'; array_push($args, "%$q%","%$q%","%$q%","%$q%"); }
if ($region !== '') { $where[] = 's.region = ?'; $args[] = $region; }

$sql = "SELECT s.*,
    (SELECT COUNT(*) FROM terrains t WHERE t.site_id=s.id) AS nb_total,
    (SELECT COUNT(*) FROM terrains t WHERE t.site_id=s.id AND t.statut='disponible') AS nb_dispo,
    (SELECT MIN(prix) FROM terrains t WHERE t.site_id=s.id AND t.statut='disponible') AS prix_min
    FROM sites s WHERE " . implode(' AND ', $where) . " ORDER BY s.cree_le DESC";
$whereSql = implode(' AND ', $where);
$total = (int) (function() use ($whereSql, $args) { $c = db()->prepare("SELECT COUNT(*) FROM sites s WHERE $whereSql"); $c->execute($args); return $c->fetchColumn(); })();
$perPage = 12; $page = max(1, (int)($_GET['page'] ?? 1)); $offset = ($page-1)*$perPage;
$stmt = db()->prepare($sql . " LIMIT $perPage OFFSET $offset"); $stmt->execute($args); $sites = $stmt->fetchAll();

$regions = db()->query("SELECT DISTINCT region FROM sites ORDER BY region")->fetchAll(PDO::FETCH_COLUMN);
require __DIR__ . '/includes/header.php';
?>
<section class="border-b border-slate-200 bg-gradient-to-br from-brand-50 to-white dark:border-slate-800 dark:from-brand-600/10 dark:to-slate-950">
  <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
    <span class="inline-flex items-center gap-2 rounded-full bg-brand px-3 py-1 text-sm font-semibold text-white"><i data-lucide="layout-grid" class="h-4 w-4"></i>Sites & lotissements</span>
    <h1 class="mt-4 text-4xl font-extrabold">Nos sites au Sénégal</h1>
    <p class="mt-2 max-w-2xl text-slate-600 dark:text-slate-300">Chaque site regroupe plusieurs parcelles vérifiées. Choisissez un site, puis réservez la parcelle qui vous convient.</p>

    <form method="get" class="mt-6 flex flex-col gap-2 sm:flex-row">
      <div class="flex flex-1 items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-900">
        <i data-lucide="search" class="h-5 w-5 text-slate-400"></i>
        <input name="q" value="<?= e($q) ?>" placeholder="Nom du site, commune, région..." class="w-full bg-transparent py-3 text-sm outline-none">
      </div>
      <select name="region" class="rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        <option value="">Toutes les régions</option>
        <?php foreach ($regions as $r): ?><option value="<?= e($r) ?>" <?= $region===$r?'selected':'' ?>><?= e($r) ?></option><?php endforeach; ?>
      </select>
      <button class="rounded-xl bg-brand px-6 py-3 text-sm font-semibold text-white hover:bg-brand-700">Rechercher</button>
    </form>
  </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
  <p class="mb-6 text-sm text-slate-500"><?= $total ?> site(s) trouvé(s)<?= $total>$perPage?' · page '.$page:'' ?></p>
  <?php if (!$sites): ?>
    <div class="grid place-items-center rounded-2xl border border-dashed border-slate-300 py-24 text-center dark:border-slate-700">
      <i data-lucide="search-x" class="h-12 w-12 text-slate-300"></i>
      <p class="mt-3 font-semibold">Aucun site ne correspond</p>
      <a href="<?= url('/sites.php') ?>" class="mt-3 text-sm font-semibold text-brand hover:underline">Réinitialiser</a>
    </div>
  <?php else: ?>
    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
      <?php foreach ($sites as $s): require __DIR__ . '/includes/site_card.php'; endforeach; ?>
    </div>
    <?= pagination($page, $total, $perPage, $_GET) ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
