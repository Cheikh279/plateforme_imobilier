<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Terrains à vendre';

// -- Filtres --
$q        = trim($_GET['q'] ?? '');
$region   = trim($_GET['region'] ?? '');
$statut   = trim($_GET['statut'] ?? '');
$prixMax  = (int) ($_GET['prix_max'] ?? 0);
$surfMin  = (int) ($_GET['surf_min'] ?? 0);
$verifie  = isset($_GET['verifie']);
$tri      = $_GET['tri'] ?? 'recent';

$where = ['t.valide = 1'];
$args  = [];
if ($q !== '')      { $where[] = '(t.titre LIKE ? OR t.region LIKE ? OR t.commune LIKE ? OR t.quartier LIKE ? OR t.departement LIKE ?)'; array_push($args, "%$q%","%$q%","%$q%","%$q%","%$q%"); }
if ($region !== '') { $where[] = 't.region = ?'; $args[] = $region; }
if ($statut !== '') { $where[] = 't.statut = ?'; $args[] = $statut; }
if ($prixMax > 0)   { $where[] = 't.prix <= ?'; $args[] = $prixMax; }
if ($surfMin > 0)   { $where[] = 't.superficie >= ?'; $args[] = $surfMin; }
if ($verifie)       { $where[] = 't.verifie = 1'; }

$order = match ($tri) {
    'prix_asc'  => 't.prix ASC',
    'prix_desc' => 't.prix DESC',
    'surface'   => 't.superficie DESC',
    default     => 't.cree_le DESC',
};

// -- Pagination --
$whereSql = implode(' AND ', $where);
$total = (int) (function() use ($whereSql, $args) { $c = db()->prepare("SELECT COUNT(*) FROM terrains t WHERE $whereSql"); $c->execute($args); return $c->fetchColumn(); })();
$perPage = 12;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$sql = "SELECT t.*, (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) AS photo
        FROM terrains t WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset";
$stmt = db()->prepare($sql);
$stmt->execute($args);
$terrains = $stmt->fetchAll();

$regionsList = db()->query("SELECT DISTINCT region FROM terrains WHERE valide=1 ORDER BY region")->fetchAll(PDO::FETCH_COLUMN);

require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <h1 class="text-3xl font-extrabold">Terrains à vendre</h1>
      <p class="mt-1 text-slate-500"><?= $total ?> terrain(s) trouvé(s)<?= $total>$perPage?' · page '.$page:'' ?></p>
    </div>
    <a href="<?= url('/carte.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="map" class="h-4 w-4"></i>Voir sur la carte</a>
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-[300px_1fr]">
    <!-- Filtres -->
    <aside class="h-fit rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900 lg:sticky lg:top-24">
      <form method="get" class="space-y-5">
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Recherche</label>
          <div class="flex items-center gap-2 rounded-xl border border-slate-300 px-3 dark:border-slate-700">
            <i data-lucide="search" class="h-4 w-4 text-slate-400"></i>
            <input name="q" value="<?= e($q) ?>" placeholder="Mot-clé, lieu..." class="w-full bg-transparent py-2.5 text-sm outline-none">
          </div>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Région</label>
          <select name="region" class="w-full rounded-xl border border-slate-300 bg-white py-2.5 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
            <option value="">Toutes les régions</option>
            <?php foreach ($regionsList as $r): ?><option value="<?= e($r) ?>" <?= $region===$r?'selected':'' ?>><?= e($r) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Statut</label>
          <select name="statut" class="w-full rounded-xl border border-slate-300 bg-white py-2.5 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous</option>
            <?php foreach (['disponible'=>'Disponible','reserve'=>'Réservé','en_verification'=>'En vérification','vendu'=>'Vendu'] as $k=>$v): ?>
              <option value="<?= $k ?>" <?= $statut===$k?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Prix maximum (FCFA)</label>
          <input type="number" name="prix_max" value="<?= $prixMax ?: '' ?>" placeholder="Ex : 50000000" class="w-full rounded-xl border border-slate-300 bg-white py-2.5 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Superficie min. (m²)</label>
          <input type="number" name="surf_min" value="<?= $surfMin ?: '' ?>" placeholder="Ex : 300" class="w-full rounded-xl border border-slate-300 bg-white py-2.5 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        </div>
        <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold">
          <input type="checkbox" name="verifie" value="1" <?= $verifie?'checked':'' ?> class="h-4 w-4 rounded accent-trust"> Terrains vérifiés uniquement
        </label>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Trier par</label>
          <select name="tri" class="w-full rounded-xl border border-slate-300 bg-white py-2.5 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
            <?php foreach (['recent'=>'Plus récent','prix_asc'=>'Prix croissant','prix_desc'=>'Prix décroissant','surface'=>'Grande surface'] as $k=>$v): ?>
              <option value="<?= $k ?>" <?= $tri===$k?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="flex gap-2">
          <button class="flex-1 rounded-xl bg-brand py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Filtrer</button>
          <a href="<?= url('/annonces.php') ?>" class="grid place-items-center rounded-xl border border-slate-300 px-3 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="Réinitialiser"><i data-lucide="rotate-ccw" class="h-4 w-4"></i></a>
        </div>
      </form>
    </aside>

    <!-- Resultats -->
    <div>
      <?php if (!$terrains): ?>
        <div class="grid place-items-center rounded-2xl border border-dashed border-slate-300 py-24 text-center dark:border-slate-700">
          <i data-lucide="search-x" class="h-12 w-12 text-slate-300"></i>
          <p class="mt-3 font-semibold">Aucun terrain ne correspond à vos critères</p>
          <a href="<?= url('/annonces.php') ?>" class="mt-3 text-sm font-semibold text-brand hover:underline">Réinitialiser les filtres</a>
        </div>
      <?php else: ?>
        <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
          <?php foreach ($terrains as $t): ?><?php require __DIR__ . '/includes/land_card.php'; ?><?php endforeach; ?>
        </div>
        <?= pagination($page, $total, $perPage, $_GET) ?>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
