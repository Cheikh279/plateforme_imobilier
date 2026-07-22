<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'À propos';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-4xl px-4 py-14 sm:px-6">
  <span class="inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-sm font-semibold text-brand-700 dark:bg-brand-600/15"><i data-lucide="info" class="h-4 w-4"></i>Notre mission</span>
  <h1 class="mt-4 text-4xl font-extrabold">Sécuriser le foncier, restaurer la confiance</h1>
  <p class="mt-4 text-lg text-slate-600 dark:text-slate-300">SECURSUUF est née d'un constat : trop de familles perdent leurs économies à cause de la fraude foncière, des ventes multiples et des faux documents. Notre plateforme met la technologie — intelligence artificielle et vérification terrain — au service de la transparence.</p>

  <div class="mt-10 grid gap-4 sm:grid-cols-3">
    <?php foreach ([
      ['shield-check','Vérification','Chaque terrain peut être vérifié par nos agents assermentés.'],
      ['cpu','Intelligence artificielle','Détection des faux documents, doublons et estimation des prix.'],
      ['landmark','Accompagnement','Du dossier à la mutation, nous suivons chaque étape administrative.'],
    ] as [$ic,$t,$d]): ?>
      <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <span class="grid h-12 w-12 place-items-center rounded-xl bg-trust-50 text-trust-600 dark:bg-trust-600/15"><i data-lucide="<?= $ic ?>" class="h-6 w-6"></i></span>
        <h3 class="mt-4 font-bold"><?= $t ?></h3><p class="mt-1 text-sm text-slate-500"><?= $d ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="mt-10 grid gap-4 rounded-3xl bg-gradient-to-br from-brand to-brand-700 p-8 text-white sm:grid-cols-4">
    <?php foreach ([['home','Terrains sécurisés'],['users','Utilisateurs'],['shield-check','Vérifications'],['map-pin','Régions couvertes']] as $i=>[$ic,$lb]): ?>
      <div class="text-center"><i data-lucide="<?= $ic ?>" class="mx-auto h-7 w-7"></i>
        <p class="mt-2 text-3xl font-extrabold"><?= [db()->query("SELECT COUNT(*) FROM terrains")->fetchColumn(), db()->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn(), db()->query("SELECT COUNT(*) FROM verifications")->fetchColumn(), db()->query("SELECT COUNT(DISTINCT region) FROM terrains")->fetchColumn()][$i] ?></p>
        <p class="text-sm text-white/80"><?= $lb ?></p></div>
    <?php endforeach; ?>
  </div>

  <div class="mt-10 flex flex-wrap gap-3">
    <a href="<?= url('/verifier.php') ?>" class="flex items-center gap-2 rounded-xl bg-trust px-6 py-3 font-semibold text-white hover:bg-trust-700"><i data-lucide="shield-check" class="h-5 w-5"></i>Faire vérifier un terrain</a>
    <a href="<?= url('/contact.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="mail" class="h-5 w-5"></i>Nous contacter</a>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
