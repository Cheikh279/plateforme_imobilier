<?php
require_once __DIR__ . '/functions.php';
$currentUser = current_user();
$pageTitle   = $pageTitle ?? APP_NAME;
$pageClass   = $pageClass ?? '';
$nav = [
    '/annonces.php' => ['Terrains', 'search'],
    '/sites.php'    => ['Nos sites', 'layout-grid'],
    '/verifier.php' => ['Vérifier', 'shield-check'],
    '/carte.php'    => ['Carte', 'map'],
    '/assistant.php'=> ['Assistant IA', 'sparkles'],
];
$here = strtok($_SERVER['REQUEST_URI'], '?');
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<meta name="description" content="<?= APP_SLOGAN ?>. Vente de terrains, verification fonciere et accompagnement administratif au Senegal.">
<script>
// Applique le theme avant le rendu pour eviter le flash
(function(){var t=localStorage.getItem('theme');if(t==='dark'||(!t&&window.matchMedia('(prefers-color-scheme: dark)').matches)){document.documentElement.classList.add('dark');}})();
</script>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
  darkMode: 'class',
  theme: { extend: {
    colors: {
      // Charte SECURSUUF : marine (brand), rouge (accent), vert (trust), or (gold)
      brand:  { DEFAULT:'#0C2340', 50:'#eef2f7',100:'#d6e0ec',200:'#adc0d7',300:'#7d97b5',500:'#1e456f',600:'#0C2340',700:'#081a30',900:'#050f1c' },
      accent: { DEFAULT:'#E11D2A', 50:'#fdecec',100:'#fbd5d7',200:'#f6adb1',300:'#f28088',500:'#ef3e49',600:'#E11D2A',700:'#b8121e' },
      trust:  { DEFAULT:'#0E7A3C', 50:'#eaf6ef',100:'#cdebd8',200:'#a6d8ba',300:'#7fc79b',500:'#16a34a',600:'#0E7A3C',700:'#0a5c2d' },
      gold:   { DEFAULT:'#C1913A', 50:'#f8f2e6',100:'#eeddb9',200:'#e0c489',300:'#dcc07f',500:'#d4a94f',600:'#C1913A',700:'#9a7328' },
    },
    fontFamily: { sans:['Plus Jakarta Sans','Inter','system-ui','sans-serif'] },
    boxShadow: { soft:'0 4px 24px -6px rgba(15,23,42,.12)', card:'0 10px 40px -12px rgba(12,35,64,.28)' },
    keyframes: {
      floaty:{'0%,100%':{transform:'translateY(0)'},'50%':{transform:'translateY(-8px)'}},
      fadeup:{'0%':{opacity:0,transform:'translateY(16px)'},'100%':{opacity:1,transform:'translateY(0)'}},
    },
    animation: { floaty:'floaty 6s ease-in-out infinite', fadeup:'fadeup .6s ease both' },
  }}
}
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= url('/assets/css/style.css') ?>">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><path d='M50 5 L87 19 V49 C87 72 71 88 50 96 C29 88 13 72 13 49 V19 Z' fill='%230C2340'/><path d='M50 12 L82 24 V49 C82 69 68 83 50 90 Z' fill='%23E11D2A'/><path d='M33 55 L45 67 L70 40' stroke='white' stroke-width='9' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>">
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100 font-sans <?= e($pageClass) ?>">

<div class="bg-accent text-white">
  <div class="mx-auto flex max-w-7xl items-center justify-center gap-2 px-4 py-1.5 text-center text-xs font-semibold sm:text-sm">
    <i data-lucide="shield-check" class="h-4 w-4 shrink-0"></i><?= APP_BASELINE ?>
  </div>
</div>

<header class="sticky top-0 z-50 border-b border-slate-200/70 bg-white/85 backdrop-blur-lg dark:border-slate-800 dark:bg-slate-950/85">
  <nav class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
    <a href="<?= url('/') ?>" class="flex items-center gap-2.5 shrink-0">
      <span class="grid h-11 w-11 place-items-center">
        <svg viewBox="0 0 100 100" class="h-10 w-10">
          <path d="M50 5 L87 19 V49 C87 72 71 88 50 96 C29 88 13 72 13 49 V19 Z" fill="#0C2340"/>
          <path d="M50 12 L82 24 V49 C82 69 68 83 50 90 Z" fill="#E11D2A"/>
          <path d="M30 40 L50 24 L70 40" stroke="#fff" stroke-width="6" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M33 55 L45 67 L70 40" stroke="#fff" stroke-width="9" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M20 70 C34 62 66 62 80 70" stroke="#0E7A3C" stroke-width="7" fill="none" stroke-linecap="round"/>
        </svg>
      </span>
      <span class="text-xl font-extrabold tracking-tight"><span class="text-brand dark:text-white">SECUR</span><span class="text-accent">SUUF</span></span>
    </a>

    <div class="hidden items-center gap-1 lg:flex">
      <?php foreach ($nav as $path => [$label, $icon]): $active = $here === BASE_URL . $path; ?>
        <a href="<?= url($path) ?>" class="flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition <?= $active ? 'bg-brand-50 text-brand-700 dark:bg-brand-600/15 dark:text-brand-200' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' ?>">
          <i data-lucide="<?= $icon ?>" class="h-4 w-4"></i><?= $label ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="flex items-center gap-2">
      <button id="themeToggle" class="grid h-10 w-10 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" title="Mode clair / sombre">
        <i data-lucide="sun" class="h-5 w-5 hidden dark:block"></i>
        <i data-lucide="moon" class="h-5 w-5 block dark:hidden"></i>
      </button>

      <?php if ($currentUser): $unread = notifications_non_lues((int)$currentUser['id']); ?>
        <a href="<?= url('/dashboard/') ?>" class="relative grid h-10 w-10 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" title="Notifications">
          <i data-lucide="bell" class="h-5 w-5"></i>
          <?php if ($unread): ?><span class="absolute -right-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white"><?= $unread ?></span><?php endif; ?>
        </a>
        <div class="relative" x-menu>
          <button class="flex items-center gap-2 rounded-lg py-1 pl-1 pr-2 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.nextElementSibling.classList.toggle('hidden')">
            <?= avatar_html($currentUser, 'h-8 w-8', 'rounded-full', 'text-sm') ?>
            <span class="hidden text-sm font-semibold sm:block"><?= e($currentUser['prenom']) ?></span>
            <i data-lucide="chevron-down" class="h-4 w-4 text-slate-400"></i>
          </button>
          <div class="absolute right-0 mt-2 hidden w-56 rounded-xl border border-slate-200 bg-white p-1.5 shadow-card dark:border-slate-800 dark:bg-slate-900">
            <div class="px-3 py-2">
              <p class="text-sm font-semibold"><?= e($currentUser['prenom'].' '.$currentUser['nom']) ?></p>
              <p class="text-xs text-slate-500"><?= role_label($currentUser['role']) ?></p>
            </div>
            <hr class="my-1 border-slate-100 dark:border-slate-800">
            <a href="<?= url('/dashboard/') ?>" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="layout-dashboard" class="h-4 w-4"></i>Mon tableau de bord</a>
            <?php $msgUnread = (int) db()->query('SELECT COUNT(*) FROM messages WHERE destinataire_id='.(int)$currentUser['id'].' AND lu=0 AND expediteur_id IS NOT NULL')->fetchColumn(); ?>
            <a href="<?= url('/messagerie.php') ?>" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="mail" class="h-4 w-4"></i>Messagerie<?php if($msgUnread): ?><span class="ml-auto grid h-5 min-w-5 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white"><?= $msgUnread ?></span><?php endif; ?></a>
            <a href="<?= url('/profil.php') ?>" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="user-cog" class="h-4 w-4"></i>Mon profil</a>
            <a href="<?= url('/deconnexion.php') ?>" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><i data-lucide="log-out" class="h-4 w-4"></i>Deconnexion</a>
          </div>
        </div>
      <?php else: ?>
        <a href="<?= url('/connexion.php') ?>" class="hidden rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800 sm:block">Connexion</a>
        <a href="<?= url('/inscription.php') ?>" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white shadow-card transition hover:bg-brand-700">Créer un compte</a>
      <?php endif; ?>

      <button class="grid h-10 w-10 place-items-center rounded-lg text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 lg:hidden" onclick="document.getElementById('mobileNav').classList.toggle('hidden')">
        <i data-lucide="menu" class="h-6 w-6"></i>
      </button>
    </div>
  </nav>

  <div id="mobileNav" class="hidden border-t border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-950 lg:hidden">
    <?php foreach ($nav as $path => [$label, $icon]): ?>
      <a href="<?= url($path) ?>" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
        <i data-lucide="<?= $icon ?>" class="h-5 w-5 text-brand"></i><?= $label ?>
      </a>
    <?php endforeach; ?>
  </div>
</header>

<?php $flashes = get_flashes(); if ($flashes): ?>
<div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6">
  <?php foreach ($flashes as $f):
    $styles = [
      'succes'  => ['bg-trust-50 text-trust-700 border-trust-500/30','check-circle'],
      'alerte'  => ['bg-amber-50 text-amber-700 border-amber-500/30','alert-triangle'],
      'erreur'  => ['bg-red-50 text-red-700 border-red-500/30','x-circle'],
      'info'    => ['bg-brand-50 text-brand-700 border-brand-500/30','info'],
    ][$f['type']] ?? ['bg-slate-100 text-slate-700 border-slate-300','info'];
  ?>
  <div class="mb-3 flex items-center gap-3 rounded-xl border px-4 py-3 text-sm font-medium <?= $styles[0] ?> dark:bg-opacity-10">
    <i data-lucide="<?= $styles[1] ?>" class="h-5 w-5 shrink-0"></i><?= e($f['message']) ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<main>
