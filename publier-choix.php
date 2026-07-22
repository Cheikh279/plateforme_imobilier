<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pageTitle = 'Publier';

if (!has_role('vendeur', 'admin')) {
    require __DIR__ . '/includes/header.php';
    echo '<section class="mx-auto max-w-xl px-4 py-20 text-center"><span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-brand-50 text-brand dark:bg-brand-600/15"><i data-lucide="store" class="h-8 w-8"></i></span><h1 class="mt-5 text-2xl font-extrabold">Réservé aux vendeurs</h1><p class="mt-3 text-slate-500">La publication est réservée aux comptes vendeurs (créés par l\'administrateur).</p><a href="'.url('/contact.php').'" class="mt-6 inline-block rounded-xl bg-brand px-5 py-3 font-semibold text-white">Demander un compte vendeur</a></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-4xl px-4 py-14 sm:px-6">
  <div class="text-center">
    <h1 class="text-3xl font-extrabold sm:text-4xl">Que souhaitez-vous publier ?</h1>
    <p class="mt-3 text-slate-500">Choisissez le type de publication.</p>
  </div>

  <div class="mt-10 grid gap-6 sm:grid-cols-2">
    <!-- SITE -->
    <a href="<?= url('/publier-site.php') ?>" class="group flex flex-col rounded-3xl border-2 border-slate-200 bg-white p-8 text-center transition hover:-translate-y-1 hover:border-brand hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
      <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-brand text-white"><i data-lucide="layout-grid" class="h-8 w-8"></i></span>
      <h2 class="mt-5 text-xl font-extrabold">Un site (lotissement)</h2>
      <p class="mt-2 text-sm text-slate-500">Un ensemble qui <b>contient plusieurs parcelles</b>. Vous ajoutez le plan global, une vidéo, puis les parcelles une à une.</p>
      <ul class="mt-4 space-y-1.5 text-left text-sm text-slate-600 dark:text-slate-300">
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Image du plan global</li>
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Vidéo de présentation</li>
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Plusieurs parcelles géolocalisées</li>
      </ul>
      <span class="mt-6 inline-flex items-center justify-center gap-1 rounded-xl bg-brand px-5 py-3 font-semibold text-white group-hover:bg-brand-700">Créer un site<i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></span>
    </a>

    <!-- TERRAIN -->
    <a href="<?= url('/publier.php') ?>" class="group flex flex-col rounded-3xl border-2 border-slate-200 bg-white p-8 text-center transition hover:-translate-y-1 hover:border-trust hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
      <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-trust text-white"><i data-lucide="map-pin" class="h-8 w-8"></i></span>
      <h2 class="mt-5 text-xl font-extrabold">Un terrain (parcelle isolée)</h2>
      <p class="mt-2 text-sm text-slate-500">Une <b>annonce unique</b> pour un terrain qui n'appartient pas à un lotissement.</p>
      <ul class="mt-4 space-y-1.5 text-left text-sm text-slate-600 dark:text-slate-300">
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Photos et vidéos</li>
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Prix, superficie, documents</li>
        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-trust-600"></i>Position GPS</li>
      </ul>
      <span class="mt-6 inline-flex items-center justify-center gap-1 rounded-xl bg-trust px-5 py-3 font-semibold text-white group-hover:bg-trust-700">Publier un terrain<i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></span>
    </a>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
