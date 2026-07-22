<?php
/** Carte d'un site (lotissement). Attend $s (ligne sites + nb_total, nb_dispo, prix_min). */
$cover = $s['image'] ?: (BASE_URL . '/assets/img/illustration-fonciere.svg');
?>
<a href="<?= url('/site.php?id=' . (int)$s['id']) ?>"
   class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft transition hover:-translate-y-1 hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
  <div class="relative aspect-[16/9] overflow-hidden">
    <img src="<?= e($cover) ?>" alt="<?= e($s['nom']) ?>" loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
    <?php $estPlan = ($s['mode'] ?? 'parcelles') === 'plan'; ?>
    <div class="absolute left-3 top-3 flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white shadow"><i data-lucide="layout-grid" class="h-3.5 w-3.5"></i>Lotissement</div>
    <?php if ($estPlan): ?>
      <div class="absolute right-3 top-3 flex items-center gap-1 rounded-full bg-accent px-2.5 py-1 text-xs font-bold text-white shadow"><i data-lucide="map" class="h-3.5 w-3.5"></i>Plan interactif</div>
    <?php elseif ((int)($s['nb_dispo'] ?? 0) > 0): ?>
      <div class="absolute right-3 top-3 rounded-full bg-trust px-2.5 py-1 text-xs font-bold text-white shadow"><?= (int)$s['nb_dispo'] ?> parcelle(s) dispo</div>
    <?php else: ?>
      <div class="absolute right-3 top-3 rounded-full bg-slate-600 px-2.5 py-1 text-xs font-bold text-white shadow">Complet</div>
    <?php endif; ?>
  </div>
  <div class="flex flex-1 flex-col p-4">
    <h3 class="line-clamp-1 font-bold text-slate-900 dark:text-white"><?= e($s['nom']) ?></h3>
    <p class="mt-1 flex items-center gap-1 text-sm text-slate-500 dark:text-slate-400"><i data-lucide="map-pin" class="h-3.5 w-3.5"></i><?= e($s['commune'] . ', ' . $s['region']) ?></p>
    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
      <?php if ($estPlan): ?>
        <span class="flex items-center gap-1.5 text-slate-600 dark:text-slate-300"><i data-lucide="mouse-pointer-click" class="h-4 w-4 text-accent"></i>Choisir sur le plan</span>
      <?php else: ?>
        <span class="flex items-center gap-1.5 text-slate-600 dark:text-slate-300"><i data-lucide="layers" class="h-4 w-4 text-brand"></i><?= (int)($s['nb_total'] ?? 0) ?> parcelles</span>
        <?php if (!empty($s['prix_min'])): ?><span class="text-xs text-slate-400">dès <span class="font-bold text-brand"><?= format_prix($s['prix_min']) ?></span></span><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</a>
