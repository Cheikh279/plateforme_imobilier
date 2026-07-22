<?php
require_once __DIR__ . '/includes/functions.php';
http_response_code(404);
$pageTitle = 'Page introuvable';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-xl px-4 py-24 text-center sm:px-6">
  <p class="text-7xl font-extrabold text-gradient">404</p>
  <h1 class="mt-4 text-2xl font-extrabold">Page introuvable</h1>
  <p class="mt-2 text-slate-500">La page que vous cherchez n'existe pas ou a été déplacée.</p>
  <div class="mt-6 flex justify-center gap-3">
    <a href="<?= url('/') ?>" class="flex items-center gap-2 rounded-xl bg-brand px-5 py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="home" class="h-5 w-5"></i>Accueil</a>
    <a href="<?= url('/annonces.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-5 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="search" class="h-5 w-5"></i>Voir les terrains</a>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
