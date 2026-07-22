<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Accueil';

// Statistiques reelles — mises en cache 5 min (COUNT(*) complets, inutiles a rejouer a chaque visite)
$stats = cache_get('accueil_stats', 300, fn() => [
    'terrains'     => (int) db()->query("SELECT COUNT(*) FROM terrains WHERE valide=1")->fetchColumn(),
    'verifies'     => (int) db()->query("SELECT COUNT(*) FROM terrains WHERE verifie=1")->fetchColumn(),
    'verifications'=> (int) db()->query("SELECT COUNT(*) FROM verifications")->fetchColumn(),
    'vendus'       => (int) db()->query("SELECT COUNT(*) FROM terrains WHERE statut='vendu'")->fetchColumn(),
]);

// Terrains vedettes (avec photo principale)
$featured = cache_get('accueil_featured', 300, fn() => db()->query("
    SELECT t.*, (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) AS photo
    FROM terrains t WHERE t.valide=1 AND t.statut != 'vendu'
    ORDER BY t.verifie DESC, t.cree_le DESC LIMIT 6
")->fetchAll());

$regions = cache_get('accueil_regions', 300, fn() => db()->query(
    "SELECT region, COUNT(*) n FROM terrains WHERE valide=1 GROUP BY region ORDER BY n DESC")->fetchAll());

// Sites en vedette : compteurs agreges en UNE passe (au lieu de 3 sous-requetes correlees par site)
$sitesVedettes = cache_get('accueil_sites', 300, fn() => db()->query("
    SELECT s.*, COALESCE(a.nb_total,0) nb_total, COALESCE(a.nb_dispo,0) nb_dispo, a.prix_min
    FROM sites s
    LEFT JOIN (
        SELECT site_id, COUNT(*) nb_total,
               SUM(statut='disponible') nb_dispo,
               MIN(CASE WHEN statut='disponible' THEN prix END) prix_min
        FROM terrains WHERE site_id IS NOT NULL GROUP BY site_id
    ) a ON a.site_id = s.id
    ORDER BY s.cree_le DESC LIMIT 3")->fetchAll());

require __DIR__ . '/includes/header.php';
?>

<!-- ===================== HERO ===================== -->
<section class="relative overflow-hidden hero-grid">
  <div class="absolute -left-24 top-10 h-72 w-72 rounded-full bg-brand/20 blur-3xl"></div>
  <div class="absolute -right-24 bottom-0 h-72 w-72 rounded-full bg-trust/20 blur-3xl"></div>
  <div class="relative mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-24">
    <div class="grid items-center gap-12 lg:grid-cols-2">
      <div class="animate-fadeup">
        <span class="inline-flex items-center gap-2 rounded-full border border-brand/20 bg-brand-50 px-3 py-1 text-sm font-semibold text-brand-700 dark:bg-brand-600/15 dark:text-brand-200">
          <i data-lucide="shield-check" class="h-4 w-4"></i>Luttons contre la fraude foncière
        </span>
        <h1 class="mt-5 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl lg:text-6xl">
          Achetez, vendez et <span class="text-gradient">vérifiez</span> un terrain en toute confiance
        </h1>
        <p class="mt-5 max-w-xl text-lg text-slate-600 dark:text-slate-300">
          Offrir aux Sénégalais de la diaspora un accès à des terrains rigoureusement vérifiés, avec un accompagnement transparent, afin de réduire les risques de fraude et de faciliter l'investissement au Sénégal.
        </p>

        <!-- Recherche -->
        <form action="<?= url('/annonces.php') ?>" method="get" class="mt-8 rounded-2xl border border-slate-200 bg-white p-2 shadow-card dark:border-slate-800 dark:bg-slate-900 sm:flex sm:items-center sm:gap-2">
          <div class="flex flex-1 items-center gap-2 px-3">
            <i data-lucide="search" class="h-5 w-5 text-slate-400"></i>
            <input name="q" placeholder="Region, commune, quartier..." class="w-full bg-transparent py-3 text-sm outline-none placeholder:text-slate-400">
          </div>
          <button class="mt-2 w-full rounded-xl bg-brand px-6 py-3 text-sm font-semibold text-white hover:bg-brand-700 sm:mt-0 sm:w-auto">Rechercher</button>
        </form>

        <!-- GROS BOUTON VERIFICATION -->
        <a href="<?= url('/verifier.php') ?>" class="group mt-4 flex items-center justify-between gap-4 rounded-2xl bg-gradient-to-r from-trust to-trust-700 p-5 text-white shadow-card transition hover:scale-[1.01]">
          <span class="flex items-center gap-4">
            <span class="grid h-12 w-12 place-items-center rounded-xl bg-white/20"><i data-lucide="shield-check" class="h-7 w-7"></i></span>
            <span>
              <span class="block text-lg font-extrabold">Faire vérifier mon terrain</span>
              <span class="block text-sm text-white/80">Même s'il n'a pas été acheté sur la plateforme</span>
            </span>
          </span>
          <i data-lucide="arrow-right" class="h-6 w-6 transition group-hover:translate-x-1"></i>
        </a>
      </div>

      <!-- Visuel -->
      <div class="relative hidden lg:block">
        <div class="animate-floaty overflow-hidden rounded-3xl border border-white/40 shadow-card">
          <img src="<?= url('/assets/img/illustration-fonciere.svg') ?>" alt="Terrains vérifiés au Sénégal" class="h-[420px] w-full object-cover">
        </div>
        <div class="absolute -bottom-6 -left-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900">
          <div class="flex items-center gap-3">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-trust-50 text-trust-600 dark:bg-trust-600/15"><i data-lucide="badge-check" class="h-6 w-6"></i></span>
            <div><p class="text-sm font-bold">Terrain vérifié</p><p class="text-xs text-slate-500">Titre foncier authentifié</p></div>
          </div>
        </div>
        <div class="absolute -right-4 top-8 rounded-2xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900">
          <div class="flex items-center gap-3">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-600/15"><i data-lucide="cpu" class="h-6 w-6"></i></span>
            <div><p class="text-sm font-bold">Analyse IA</p><p class="text-xs text-slate-500">Détection des faux documents</p></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Statistiques -->
    <div class="mt-16 grid grid-cols-2 gap-4 sm:grid-cols-4">
      <?php
      $cards = [
        ['home', $stats['terrains'], 'Terrains disponibles', 'brand'],
        ['badge-check', $stats['verifies'], 'Terrains vérifiés', 'trust'],
        ['shield-check', $stats['verifications'], 'Vérifications traitées', 'brand'],
        ['handshake', $stats['vendus'], 'Ventes finalisées', 'trust'],
      ];
      foreach ($cards as [$icon,$val,$label,$c]): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 text-center shadow-soft dark:border-slate-800 dark:bg-slate-900">
          <span class="mx-auto grid h-11 w-11 place-items-center rounded-xl bg-<?= $c ?>-50 text-<?= $c ?>-600 dark:bg-<?= $c ?>-600/15"><i data-lucide="<?= $icon ?>" class="h-6 w-6"></i></span>
          <p class="mt-3 text-3xl font-extrabold" data-count="<?= $val ?>">0</p>
          <p class="text-sm text-slate-500"><?= $label ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== SITES VEDETTES ===================== -->
<section class="mx-auto max-w-7xl px-4 pt-16 sm:px-6">
  <div class="flex items-end justify-between">
    <div>
      <span class="inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-sm font-semibold text-brand-700 dark:bg-brand-600/15 dark:text-brand-200"><i data-lucide="layout-grid" class="h-4 w-4"></i>Sites & lotissements</span>
      <h2 class="mt-3 text-3xl font-extrabold">Nos sites au Sénégal</h2>
      <p class="mt-2 text-slate-500">Chaque site regroupe plusieurs parcelles vérifiées. Choisissez, puis réservez la vôtre.</p>
    </div>
    <a href="<?= url('/sites.php') ?>" class="hidden items-center gap-1 text-sm font-semibold text-brand hover:underline sm:flex">Tous les sites<i data-lucide="arrow-right" class="h-4 w-4"></i></a>
  </div>
  <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($sitesVedettes as $s): ?><div class="reveal"><?php require __DIR__ . '/includes/site_card.php'; ?></div><?php endforeach; ?>
  </div>
</section>

<!-- ===================== TERRAINS VEDETTES ===================== -->
<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6">
  <div class="flex items-end justify-between">
    <div>
      <h2 class="text-3xl font-extrabold">Terrains à la une</h2>
      <p class="mt-2 text-slate-500">Une sélection de terrains, dont plusieurs déjà vérifiés par nos agents.</p>
    </div>
    <a href="<?= url('/annonces.php') ?>" class="hidden items-center gap-1 text-sm font-semibold text-brand hover:underline sm:flex">Tout voir<i data-lucide="arrow-right" class="h-4 w-4"></i></a>
  </div>
  <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($featured as $t): ?>
      <div class="reveal"><?php require __DIR__ . '/includes/land_card.php'; ?></div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ===================== MODULE VERIFICATION ===================== -->
<section class="border-y border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
  <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6">
    <div class="text-center">
      <span class="inline-flex items-center gap-2 rounded-full bg-trust-50 px-3 py-1 text-sm font-semibold text-trust-700 dark:bg-trust-600/15"><i data-lucide="shield-check" class="h-4 w-4"></i>Module de vérification foncière</span>
      <h2 class="mt-4 text-3xl font-extrabold sm:text-4xl">Un terrain déjà acheté ? Faites-le vérifier.</h2>
      <p class="mx-auto mt-3 max-w-2xl text-slate-500">Que le terrain ait été acheté chez nous ou ailleurs, notre processus en 5 étapes combine intelligence artificielle et agents de terrain pour établir sa conformité.</p>
    </div>

    <div class="mt-12 grid gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5">
      <?php foreach (verif_etapes() as $n => [$icon,$titre,$desc]): ?>
        <div class="reveal rounded-2xl border border-slate-200 bg-slate-50 p-5 text-center dark:border-slate-800 dark:bg-slate-950">
          <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-gradient-to-br from-brand to-trust text-white font-bold"><?= $n ?></span>
          <i data-lucide="<?= $icon ?>" class="mx-auto mt-3 h-6 w-6 text-brand"></i>
          <p class="mt-2 text-sm font-bold"><?= $titre ?></p>
          <p class="text-xs text-slate-500"><?= $desc ?></p>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="mt-10 flex flex-col items-center gap-4 sm:flex-row sm:justify-center">
      <a href="<?= url('/verifier.php') ?>" class="flex items-center gap-2 rounded-xl bg-trust px-6 py-3.5 font-semibold text-white shadow-card hover:bg-trust-700"><i data-lucide="shield-check" class="h-5 w-5"></i>Demander une vérification</a>
      <a href="<?= url('/suivi.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-6 py-3.5 font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"><i data-lucide="search" class="h-5 w-5"></i>Suivre mon dossier</a>
    </div>

    <!-- Feu tricolore des resultats -->
    <div class="mt-12 grid gap-3 sm:grid-cols-4">
      <?php foreach ([['🟢','Conforme','Aucune anomalie','trust'],['🟡','Complément','Infos à fournir','amber'],['🟠','Incohérences','À examiner','orange'],['🔴','Risque de litige','Prudence','red']] as [$emo,$t2,$d2,$c2]): ?>
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-950">
          <p class="text-2xl"><?= $emo ?></p>
          <p class="mt-1 font-bold"><?= $t2 ?></p>
          <p class="text-xs text-slate-500"><?= $d2 ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== IA ===================== -->
<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6">
  <div class="grid gap-8 lg:grid-cols-3">
    <?php
    $ia = [
      ['scan-line','Détection documentaire','OCR, détection de faux documents, analyse des signatures et détection automatique des doublons.'],
      ['trending-up','Estimation intelligente','Estimation du prix selon le quartier, la surface, l\'historique et les ventes voisines.'],
      ['message-circle','Assistant IA','Un chat pour vous guider : quels documents, comment acheter, comment faire une mutation ?'],
    ];
    foreach ($ia as [$icon,$titre,$desc]): ?>
      <div class="reveal rounded-2xl border border-slate-200 bg-white p-7 shadow-soft dark:border-slate-800 dark:bg-slate-900">
        <span class="grid h-12 w-12 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-600/15"><i data-lucide="<?= $icon ?>" class="h-6 w-6"></i></span>
        <h3 class="mt-4 text-lg font-bold"><?= $titre ?></h3>
        <p class="mt-2 text-sm text-slate-500"><?= $desc ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ===================== VIDEO ===================== -->
<section class="mx-auto max-w-7xl px-4 pb-4 sm:px-6">
  <a href="<?= url('/guide.php') ?>" class="group grid items-center gap-6 overflow-hidden rounded-3xl border border-slate-200 bg-white p-6 shadow-soft dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-2 sm:p-8">
    <div class="relative aspect-video overflow-hidden rounded-2xl bg-gradient-to-br from-brand to-trust">
      <span class="absolute inset-0 grid place-items-center">
        <span class="grid h-16 w-16 place-items-center rounded-full bg-white/90 text-brand shadow-lg transition group-hover:scale-110"><i data-lucide="play" class="h-7 w-7"></i></span>
      </span>
    </div>
    <div>
      <span class="inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-sm font-semibold text-brand-700 dark:bg-brand-600/15"><i data-lucide="clapperboard" class="h-4 w-4"></i>Tutoriels vidéo</span>
      <h2 class="mt-3 text-3xl font-extrabold">Découvrez SECURSUUF en vidéo</h2>
      <p class="mt-2 text-slate-500">Des tutoriels courts pour acheter, vendre et faire vérifier un terrain en toute confiance.</p>
      <span class="mt-4 inline-flex items-center gap-1 font-semibold text-brand group-hover:underline">Voir les vidéos<i data-lucide="arrow-right" class="h-4 w-4 transition group-hover:translate-x-1"></i></span>
    </div>
  </a>
</section>

<!-- ===================== CTA VENDEUR ===================== -->
<section class="mx-auto max-w-7xl px-4 pb-16 sm:px-6">
  <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-brand-700 via-brand to-brand-600 p-10 text-white sm:p-14">
    <div class="absolute -right-10 -top-10 h-52 w-52 rounded-full bg-white/10 blur-2xl"></div>
    <div class="relative grid items-center gap-8 lg:grid-cols-2">
      <div>
        <h2 class="text-3xl font-extrabold sm:text-4xl">Vous vendez un terrain ?</h2>
        <p class="mt-3 max-w-lg text-white/80">Publiez votre annonce, ajoutez photos, vidéo drone, visite virtuelle et documents. Chaque annonce est validée avant mise en ligne pour garantir la confiance des acheteurs.</p>
        <a href="<?= url('/publier-choix.php') ?>" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-white px-6 py-3.5 font-semibold text-brand-700 hover:bg-brand-50"><i data-lucide="plus-circle" class="h-5 w-5"></i>Publier un site ou un terrain</a>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <?php foreach ([['camera','Photos HD'],['video','Vidéo drone'],['view','Visite 360°'],['file-check','Documents vérifiés']] as [$i2,$l2]): ?>
          <div class="flex items-center gap-3 rounded-xl bg-white/10 p-4"><i data-lucide="<?= $i2 ?>" class="h-5 w-5"></i><span class="text-sm font-semibold"><?= $l2 ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
