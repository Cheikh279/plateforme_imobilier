<?php
require_once __DIR__ . '/includes/functions.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare("SELECT t.*, u.prenom v_prenom, u.nom v_nom, u.telephone v_tel, u.email v_email, u.cree_le v_since
                       FROM terrains t LEFT JOIN utilisateurs u ON u.id=t.vendeur_id WHERE t.id = ? AND t.valide=1");
$stmt->execute([$id]);
$t = $stmt->fetch();
if (!$t) { http_response_code(404); require __DIR__.'/includes/header.php'; echo '<div class="mx-auto max-w-3xl px-4 py-24 text-center"><h1 class="text-2xl font-bold">Terrain introuvable</h1><a href="'.url('/annonces.php').'" class="mt-4 inline-block text-brand">← Retour aux annonces</a></div>'; require __DIR__.'/includes/footer.php'; exit; }

db()->prepare('UPDATE terrains SET vues = vues + 1 WHERE id = ?')->execute([$id]);

$medias    = db()->prepare("SELECT * FROM medias WHERE terrain_id=? ORDER BY principale DESC, id"); $medias->execute([$id]); $medias = $medias->fetchAll();
$documents = db()->prepare("SELECT * FROM documents WHERE terrain_id=?"); $documents->execute([$id]); $documents = $documents->fetchAll();
$photos = array_values(array_filter($medias, fn($m) => $m['type'] !== 'video'));
$videos = array_values(array_filter($medias, fn($m) => $m['type'] === 'video'));
$photoMain = $photos[0]['url'] ?? image_terrain(null);

$isFav = false;
if ($u = current_user()) {
    $f = db()->prepare('SELECT 1 FROM favoris WHERE user_id=? AND terrain_id=?'); $f->execute([$u['id'],$id]); $isFav = (bool)$f->fetch();
}
$pageTitle = $t['titre'];
$docLabels = ['titre_foncier'=>'Titre foncier','bail'=>'Bail','deliberation'=>'Délibération','plan_cadastral'=>'Plan cadastral','permis'=>'Permis','autre'=>'Document'];
$msgWa = "Bonjour, je suis intéressé par votre terrain « {$t['titre']} » ({$t['reference']}) vu sur SECURSUUF. Est-il toujours disponible ?";
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-7xl px-4 py-4 sm:px-6">
  <nav class="mb-3 flex items-center gap-1.5 text-sm text-slate-500">
    <a href="<?= url('/') ?>" class="hover:text-brand">Accueil</a><i data-lucide="chevron-right" class="h-4 w-4"></i>
    <a href="<?= url('/annonces.php') ?>" class="hover:text-brand">Terrains</a><i data-lucide="chevron-right" class="h-4 w-4"></i>
    <span class="text-slate-700 dark:text-slate-300"><?= e($t['commune']) ?></span>
  </nav>

  <!-- ===== VUE GLOBALE : 3 cartes alignées, même hauteur ===== -->
  <div class="grid gap-4 lg:grid-cols-[1.6fr_1.25fr_0.55fr] lg:items-stretch">

    <!-- COLONNE 1 : média + description -->
    <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-3 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <?php $video0 = $videos[0] ?? null; $yt0 = $video0 ? youtube_id($video0['url']) : null; ?>
      <div class="grid min-h-[220px] flex-1 gap-2 <?= $video0 ? 'grid-cols-2' : '' ?>">
        <!-- Image -->
        <div id="mediaMain" class="relative overflow-hidden rounded-xl bg-black">
          <img src="<?= e($photoMain) ?>" alt="<?= e($t['titre']) ?>" class="absolute inset-0 h-full w-full object-cover">
        </div>
        <!-- Vidéo (côte à côte) -->
        <?php if ($video0): ?>
        <div class="relative overflow-hidden rounded-xl bg-black">
          <?php if ($yt0): ?>
            <iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/<?= e($yt0) ?>?rel=0" title="Vidéo" frameborder="0" allow="encrypted-media; picture-in-picture" allowfullscreen></iframe>
          <?php else: ?>
            <video class="absolute inset-0 h-full w-full object-cover" src="<?= e($video0['url']) ?>" controls preload="metadata"></video>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php if (count($photos) > 1): ?>
      <div class="mt-2 flex gap-2 overflow-x-auto pb-1">
        <?php foreach ($photos as $i=>$m): ?>
          <button data-thumb type="button" onclick='showMedia("photo", <?= json_encode($m["url"]) ?>, this)' class="h-12 w-16 shrink-0 overflow-hidden rounded-lg <?= $i===0?'ring-2 ring-brand':'ring-1 ring-slate-200 dark:ring-slate-700' ?>">
            <img src="<?= e($m['url']) ?>" class="h-full w-full object-cover" alt="">
          </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if (!empty($t['description'])): ?>
      <div class="mt-2">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Description</p>
        <p class="mt-1 line-clamp-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300"><?= nl2br(e($t['description'])) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <!-- COLONNE 2 : infos + actions + vendeur + message -->
    <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-center gap-2">
        <?= statut_badge($t['statut']) ?>
        <?php if ($t['verifie']): ?><span class="inline-flex items-center gap-1 rounded-full bg-trust px-2 py-0.5 text-xs font-bold text-white"><i data-lucide="badge-check" class="h-3.5 w-3.5"></i>Vérifié</span><?php endif; ?>
        <span class="ml-auto text-xs text-slate-400"><?= e($t['reference']) ?></span>
      </div>
      <h1 class="mt-1.5 text-xl font-extrabold leading-tight"><?= e($t['titre']) ?></h1>
      <p class="mt-0.5 flex items-center gap-1.5 text-sm text-slate-500"><i data-lucide="map-pin" class="h-4 w-4"></i><?= e("{$t['quartier']}, {$t['commune']}, {$t['region']}") ?></p>

      <div class="mt-2 grid grid-cols-2 gap-2">
        <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-950"><p class="text-[10px] uppercase text-slate-400">Superficie</p><p class="text-sm font-bold"><?= format_superficie($t['superficie']) ?></p></div>
        <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-950"><p class="text-[10px] uppercase text-slate-400">Document</p><p class="truncate text-sm font-bold"><?= e($docLabels[$t['type_document']]??$t['type_document']) ?></p></div>
      </div>

      <div class="mt-2 flex items-end justify-between">
        <div><p class="text-[10px] uppercase text-slate-400">Prix total</p><p class="text-2xl font-extrabold text-brand"><?= format_prix($t['prix']) ?></p></div>
        <a href="<?= url('/passeport.php?id='.$id) ?>" class="flex items-center gap-1.5 rounded-lg border border-trust/30 bg-trust-50 px-2.5 py-1.5 text-xs font-semibold text-trust-700 dark:bg-trust-600/10"><i data-lucide="qr-code" class="h-4 w-4"></i>Passeport</a>
      </div>

      <div class="mt-2 space-y-2">
        <?php if ($t['statut']==='disponible'): ?>
          <a href="<?= url('/paiement.php?terrain='.$id) ?>" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand py-2.5 font-semibold text-white hover:bg-brand-700"><i data-lucide="hand-coins" class="h-5 w-5"></i>Réserver / Payer un acompte</a>
        <?php else: ?>
          <button disabled class="w-full rounded-xl bg-slate-200 py-2.5 font-semibold text-slate-400 dark:bg-slate-800">Indisponible</button>
        <?php endif; ?>
        <div class="grid grid-cols-2 gap-2">
          <form method="post" action="<?= url('/actions/favori.php') ?>"><?= csrf_field() ?><input type="hidden" name="terrain_id" value="<?= $id ?>">
            <button class="flex w-full items-center justify-center gap-2 rounded-xl border border-slate-300 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="heart" class="h-4 w-4 <?= $isFav?'fill-red-500 text-red-500':'' ?>"></i><?= $isFav?'Retiré':'Favori' ?></button></form>
          <button type="button" onclick="document.getElementById('visiteBox').classList.toggle('hidden')" class="flex w-full items-center justify-center gap-2 rounded-xl border border-slate-300 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="calendar-check" class="h-4 w-4"></i>Visite</button>
        </div>
      </div>

      <form method="post" action="<?= url('/actions/visite.php') ?>" id="visiteBox" class="mt-2 hidden space-y-2 rounded-xl bg-slate-50 p-2.5 dark:bg-slate-950">
        <?= csrf_field() ?><input type="hidden" name="terrain_id" value="<?= $id ?>">
        <?php if (!current_user()): ?>
          <input name="nom" placeholder="Votre nom" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm outline-none dark:border-slate-700 dark:bg-slate-900">
          <input name="telephone" placeholder="Téléphone" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm outline-none dark:border-slate-700 dark:bg-slate-900">
        <?php endif; ?>
        <input type="date" name="date_souhaitee" min="<?= date('Y-m-d') ?>" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm outline-none dark:border-slate-700 dark:bg-slate-900">
        <button class="w-full rounded-lg bg-brand py-1.5 text-sm font-semibold text-white hover:bg-brand-700">Demander la visite</button>
      </form>

      <div class="mt-2 border-t border-slate-100 pt-2 dark:border-slate-800">
        <div class="flex items-center gap-2">
          <span class="grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-brand to-trust text-xs font-bold text-white"><?= strtoupper(substr($t['v_prenom']??'V',0,1)) ?></span>
          <div class="min-w-0"><p class="truncate text-sm font-bold"><?= e(trim(($t['v_prenom']??'').' '.($t['v_nom']??'Vendeur'))) ?></p><p class="text-[11px] text-slate-400">Vendeur · <?= e($t['v_tel']?:'—') ?></p></div>
        </div>
        <?php if (!empty($t['v_tel'])): ?>
        <div class="mt-2 grid grid-cols-3 gap-2">
          <a href="tel:<?= e(tel_appel($t['v_tel'])) ?>" class="flex items-center justify-center gap-1 rounded-lg border border-slate-200 py-1.5 text-xs font-semibold hover:bg-brand-50 dark:border-slate-700"><i data-lucide="phone" class="h-4 w-4 text-brand"></i>Appel</a>
          <a href="sms:<?= e(tel_appel($t['v_tel'])) ?>?body=<?= rawurlencode($msgWa) ?>" class="flex items-center justify-center gap-1 rounded-lg border border-slate-200 py-1.5 text-xs font-semibold hover:bg-brand-50 dark:border-slate-700"><i data-lucide="message-square" class="h-4 w-4 text-brand"></i>SMS</a>
          <a href="<?= e(lien_whatsapp($t['v_tel'], $msgWa)) ?>" target="_blank" rel="noopener" class="flex items-center justify-center gap-1 rounded-lg border border-trust/30 bg-trust-50 py-1.5 text-xs font-semibold text-trust-700 dark:bg-trust-600/15"><i data-lucide="message-circle" class="h-4 w-4"></i>WhatsApp</a>
        </div>
        <?php endif; ?>
        <form method="post" action="<?= url('/actions/contact.php') ?>" class="mt-2 flex gap-2">
          <?= csrf_field() ?><input type="hidden" name="terrain_id" value="<?= $id ?>">
          <input name="message" required placeholder="Message au vendeur..." class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
          <button class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-slate-900 text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"><i data-lucide="send" class="h-4 w-4"></i></button>
        </form>
      </div>
    </div>

    <!-- COLONNE 3 : carte -->
    <div class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <p class="px-3 pt-3 text-xs font-bold uppercase tracking-wide text-slate-400">Localisation</p>
      <div id="map" class="mt-2 min-h-[260px] w-full flex-1"></div>
    </div>
  </div>
</section>

<script>
function showMedia(type, src, btn){
  const box = document.getElementById('mediaMain');
  if (type === 'youtube') box.innerHTML = '<iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/'+src+'?autoplay=1&rel=0" frameborder="0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>';
  else if (type === 'video') box.innerHTML = '<video class="absolute inset-0 h-full w-full" src="'+src+'" controls autoplay></video>';
  else box.innerHTML = '<img src="'+src+'" class="absolute inset-0 h-full w-full object-cover" alt="">';
  document.querySelectorAll('[data-thumb]').forEach(t=>{ t.classList.remove('ring-2','ring-brand'); t.classList.add('ring-1'); });
  if (btn){ btn.classList.remove('ring-1'); btn.classList.add('ring-2','ring-brand'); }
}
document.addEventListener('DOMContentLoaded', function(){
  var lat = <?= json_encode((float)$t['latitude']) ?>, lng = <?= json_encode((float)$t['longitude']) ?>;
  var map = L.map('map', {scrollWheelZoom:false}).setView([lat,lng], 14);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'© OpenStreetMap'}).addTo(map);
  var icon = L.divIcon({className:'', html:'<div class="terra-pin"><span>◆</span></div>', iconSize:[38,38], iconAnchor:[19,38]});
  L.marker([lat,lng], {icon:icon}).addTo(map).bindPopup(<?= json_encode($t['titre']) ?>);
  setTimeout(function(){ map.invalidateSize(); }, 250);
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
