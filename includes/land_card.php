<?php
/**
 * Carte d'un terrain (annonce). Attend une variable $t (ligne terrains + colonne photo).
 */
$photo = image_terrain($t['photo'] ?? null);
$fav   = !empty($t['is_fav']);
?>
<a href="<?= url('/annonce.php?id=' . (int)$t['id']) ?>"
   class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft transition hover:-translate-y-1 hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
  <div class="relative aspect-[4/3] overflow-hidden">
    <img src="<?= e($photo) ?>" alt="<?= e($t['titre']) ?>" loading="lazy"
         class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
    <div class="absolute left-3 top-3 flex gap-2"><?= statut_badge($t['statut']) ?></div>
    <?php if (!empty($t['verifie'])): ?>
      <div class="absolute right-3 top-3 flex items-center gap-1 rounded-full bg-trust px-2.5 py-1 text-xs font-bold text-white shadow-lg">
        <i data-lucide="badge-check" class="h-3.5 w-3.5"></i>Vérifié
      </div>
    <?php endif; ?>
    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/60 to-transparent p-3">
      <p class="text-lg font-extrabold text-white"><?= format_prix($t['prix']) ?></p>
    </div>
  </div>
  <div class="flex flex-1 flex-col p-4">
    <h3 class="line-clamp-1 font-bold text-slate-900 dark:text-white"><?= e($t['titre']) ?></h3>
    <p class="mt-1 flex items-center gap-1 text-sm text-slate-500 dark:text-slate-400">
      <i data-lucide="map-pin" class="h-3.5 w-3.5"></i><?= e($t['commune'] . ', ' . $t['region']) ?>
    </p>
    <div class="mt-3 flex items-center gap-4 border-t border-slate-100 pt-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">
      <span class="flex items-center gap-1.5"><i data-lucide="ruler" class="h-4 w-4 text-brand"></i><?= format_superficie($t['superficie']) ?></span>
      <span class="flex items-center gap-1.5"><i data-lucide="file-text" class="h-4 w-4 text-brand"></i><?= ucfirst(str_replace('_',' ',$t['type_document'])) ?></span>
    </div>
  </div>
</a>
