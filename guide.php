<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Guide d\'utilisation';

/* =====================================================================
 *  VIDEOS EXPLICATIVES
 *  Pour ajouter/changer une video, il suffit de modifier ce tableau.
 *   - 'youtube' : l'identifiant d'une video YouTube (la partie apres
 *                 "watch?v="). Ex : pour https://youtu.be/AbCdEf12345
 *                 mettez 'youtube' => 'AbCdEf12345'.
 *   - 'mp4'     : OU le chemin d'un fichier video place dans
 *                 assets/uploads/videos/ (ex : 'assets/uploads/videos/demo.mp4').
 *   - Laissez 'youtube' et 'mp4' vides ('') pour afficher « bientot disponible ».
 * ===================================================================== */
// 'roles' : qui voit le tuto ('tous' ou liste de rôles). 'lien' : guide interactif réel à ouvrir. 'cta' : libellé du bouton.
// Chaque tuto ouvre sa DÉMONSTRATION ANIMÉE (demo.php?scenario=…). 'roles' filtre selon le profil.
$tutoriels = [
    ['titre'=>'Présentation de SECURSUUF','desc'=>'La plateforme en un coup d\'œil.','icone'=>'play-circle','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>'tous','lien'=>'/demo.php?scenario=presentation','cta'=>'Regarder la démo'],
    ['titre'=>'Acheter un terrain','desc'=>'Démonstration : réserver et payer un acompte.','icone'=>'search','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>['acheteur'],'lien'=>'/demo.php?scenario=achat','cta'=>'Regarder la démo'],
    ['titre'=>'Faire vérifier un terrain','desc'=>'Le parcours de vérification, animé.','icone'=>'shield-check','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>['acheteur'],'lien'=>'/demo.php?scenario=verification','cta'=>'Regarder la démo'],
    ['titre'=>'Suivre mon dossier','desc'=>'Retrouver l\'avancement et son rapport.','icone'=>'route','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>['acheteur'],'lien'=>'/demo.php?scenario=suivi','cta'=>'Regarder la démo'],
    ['titre'=>'Publier une annonce','desc'=>'Démonstration : mettre un terrain en ligne.','icone'=>'plus-circle','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>['vendeur','admin'],'lien'=>'/demo.php?scenario=publier','cta'=>'Regarder la démo'],
    ['titre'=>'Traiter les vérifications','desc'=>'Démonstration : du document au rapport.','icone'=>'clipboard-check','duree'=>'1 min','youtube'=>'','mp4'=>'','roles'=>['agent','admin','vendeur'],'lien'=>'/demo.php?scenario=traiter','cta'=>'Regarder la démo'],
];

// Le client ne voit que ce qui le concerne : on filtre selon le rôle courant.
$roleCourant = current_user()['role'] ?? 'visiteur';
$tutoriels = array_values(array_filter($tutoriels, function ($t) use ($roleCourant) {
    $r = $t['roles'] ?? 'tous';
    if ($r === 'tous') return true;
    // un visiteur non connecté voit les tutos destinés aux acheteurs (grand public)
    if ($roleCourant === 'visiteur') return in_array('acheteur', (array) $r, true);
    return in_array($roleCourant, (array) $r, true);
}));
require __DIR__ . '/includes/header.php';
?>
<section class="border-b border-slate-200 bg-gradient-to-br from-brand-50 to-white dark:border-slate-800 dark:from-brand-600/10 dark:to-slate-950">
  <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
    <span class="inline-flex items-center gap-2 rounded-full bg-brand px-3 py-1 text-sm font-semibold text-white"><i data-lucide="clapperboard" class="h-4 w-4"></i>Centre d'aide</span>
    <h1 class="mt-4 text-4xl font-extrabold sm:text-5xl">Apprenez à utiliser SECURSUUF</h1>
    <p class="mt-4 max-w-2xl text-lg text-slate-600 dark:text-slate-300">Des guides interactifs, adaptés à votre profil : cliquez sur une carte pour être guidé pas à pas dans la plateforme.</p>
  </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
  <div class="grid gap-8 md:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($tutoriels as $i => $v):
      $ytPoster = $v['youtube'] ? 'https://img.youtube.com/vi/'.$v['youtube'].'/hqdefault.jpg' : '';
      $hasVideo = $v['youtube'] || $v['mp4'];
    ?>
      <?php $lien = $v['lien'] ?? ''; $cta = $v['cta'] ?? 'Découvrir'; ?>
      <div class="group overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft transition hover:-translate-y-0.5 hover:border-brand hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
        <div class="relative aspect-video bg-slate-900" id="video-<?= $i ?>">
          <?php if ($hasVideo): ?>
            <!-- Miniature cliquable (charge la video au clic) -->
            <button type="button"
              onclick='loadVideo(<?= $i ?>, <?= json_encode($v["youtube"]) ?>, <?= json_encode($v["mp4"] ? url("/".$v["mp4"]) : "") ?>)'
              class="absolute inset-0 h-full w-full">
              <?php if ($ytPoster): ?><img src="<?= e($ytPoster) ?>" class="h-full w-full object-cover opacity-80 transition group-hover:opacity-100" alt="">
              <?php else: ?><div class="h-full w-full bg-gradient-to-br from-brand to-trust"></div><?php endif; ?>
              <span class="absolute inset-0 grid place-items-center">
                <span class="grid h-16 w-16 place-items-center rounded-full bg-white/90 text-brand shadow-lg transition group-hover:scale-110"><i data-lucide="play" class="h-7 w-7 fill-brand"></i></span>
              </span>
            </button>
          <?php else: ?>
            <!-- Guide interactif : la carte mène directement à la fonctionnalité réelle -->
            <a href="<?= url($lien) ?>" class="absolute inset-0 grid place-items-center bg-gradient-to-br from-brand to-trust text-center text-white">
              <div>
                <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-white/20 transition group-hover:scale-110"><i data-lucide="<?= e($v['icone']) ?>" class="h-8 w-8"></i></span>
                <p class="mt-3 flex items-center justify-center gap-1.5 text-sm font-bold"><?= e($cta) ?> <i data-lucide="arrow-right" class="h-4 w-4"></i></p>
              </div>
            </a>
          <?php endif; ?>
          <span class="absolute bottom-2 right-2 rounded-md bg-black/70 px-2 py-0.5 text-xs font-semibold text-white"><?= e($v['duree']) ?></span>
        </div>
        <a href="<?= url($lien) ?>" class="block p-5">
          <h3 class="flex items-center gap-2 font-bold"><i data-lucide="<?= e($v['icone']) ?>" class="h-5 w-5 text-brand"></i><?= e($v['titre']) ?></h3>
          <p class="mt-1 text-sm text-slate-500"><?= e($v['desc']) ?></p>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Aide pour l'administrateur -->
  <?php if (has_role('admin')): ?>
  <div class="mt-10 rounded-2xl border border-brand/20 bg-brand-50 p-5 text-sm text-brand-800 dark:bg-brand-600/10 dark:text-brand-200">
    <p class="flex items-center gap-2 font-bold"><i data-lucide="info" class="h-5 w-5"></i>Comment ajouter vos vidéos ?</p>
    <ol class="mt-2 list-decimal space-y-1 pl-6">
      <li>Enregistrez votre écran (Loom, OBS) ou filmez une démonstration.</li>
      <li>Mettez la vidéo en ligne sur YouTube en « <b>Non répertoriée</b> ».</li>
      <li>Ouvrez <code>guide.php</code> et renseignez l'identifiant dans <code>'youtube' =&gt; '...'</code> (la partie après <code>watch?v=</code>).</li>
      <li>Alternative : déposez un fichier <code>.mp4</code> dans <code>assets/uploads/videos/</code> et indiquez son chemin dans <code>'mp4'</code>.</li>
    </ol>
  </div>
  <?php endif; ?>
</section>

<script>
function loadVideo(i, ytId, mp4) {
  const box = document.getElementById('video-' + i);
  if (ytId) {
    box.innerHTML = '<iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/' + ytId + '?autoplay=1&rel=0" title="Vidéo" frameborder="0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>';
  } else if (mp4) {
    box.innerHTML = '<video class="absolute inset-0 h-full w-full" src="' + mp4 + '" controls autoplay></video>';
  }
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
