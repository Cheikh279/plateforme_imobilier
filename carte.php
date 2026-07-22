<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Carte interactive';

// Limite le nombre de marqueurs pour ne pas surcharger le navigateur (montée en charge)
const CARTE_MAX = 800;
$totalCarte = (int) db()->query("SELECT COUNT(*) FROM terrains WHERE valide=1 AND latitude IS NOT NULL")->fetchColumn();
$rows = db()->query("SELECT t.id,t.titre,t.prix,t.superficie,t.statut,t.verifie,t.commune,t.region,t.latitude,t.longitude,
    (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) AS photo
    FROM terrains t WHERE t.valide=1 AND t.latitude IS NOT NULL ORDER BY t.cree_le DESC LIMIT " . CARTE_MAX)->fetchAll();

$points = array_map(fn($t) => [
    'id'=>(int)$t['id'],'titre'=>$t['titre'],'prix'=>format_prix($t['prix']),
    'superficie'=>format_superficie($t['superficie']),'statut'=>$t['statut'],
    'verifie'=>(bool)$t['verifie'],'lieu'=>$t['commune'].', '.$t['region'],
    'lat'=>(float)$t['latitude'],'lng'=>(float)$t['longitude'],
    'photo'=>image_terrain($t['photo']),'url'=>url('/annonce.php?id='.$t['id']),
], $rows);

require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
  <div class="flex items-end justify-between">
    <div><h1 class="text-3xl font-extrabold">Carte des terrains</h1>
    <p class="mt-1 text-slate-500"><?= count($points) ?> terrains affichés<?= $totalCarte>CARTE_MAX?' (sur '.$totalCarte.' — affinez la recherche pour voir les autres)':'' ?></p></div>
    <a href="<?= url('/annonces.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="list" class="h-4 w-4"></i>Vue liste</a>
  </div>
  <div class="mt-5 flex flex-wrap gap-3 text-sm">
    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-brand"></span>Disponible</span>
    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-amber-500"></span>Réservé</span>
    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-slate-500"></span>Vendu</span>
    <span class="flex items-center gap-1.5"><i data-lucide="badge-check" class="h-4 w-4 text-trust"></i>Vérifié</span>
  </div>
  <div id="map" class="mt-4 h-[70vh] w-full rounded-2xl border border-slate-200 shadow-soft dark:border-slate-800"></div>
</section>

<script>
const points = <?= json_encode($points, JSON_UNESCAPED_UNICODE) ?>;
document.addEventListener('DOMContentLoaded', function(){
  const map = L.map('map').setView([14.6928, -16.5], 7);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'© OpenStreetMap'}).addTo(map);
  const group = [];
  points.forEach(p => {
    const cls = p.statut==='vendu'?'vendu':(p.statut==='reserve'?'reserve':'');
    const icon = L.divIcon({className:'', html:`<div class="terra-pin ${cls}"><span>◆</span></div>`, iconSize:[38,38], iconAnchor:[19,38]});
    const m = L.marker([p.lat,p.lng],{icon}).addTo(map);
    m.bindPopup(`
      <div style="width:220px">
        <img src="${p.photo}" style="width:100%;height:120px;object-fit:cover;border-radius:10px">
        <div style="margin-top:8px">
          <div style="font-weight:800;color:#0C2340">${p.prix}</div>
          <div style="font-weight:700;font-size:13px">${p.titre}</div>
          <div style="font-size:12px;color:#64748b">📍 ${p.lieu} · ${p.superficie}</div>
          ${p.verifie?'<span style="display:inline-block;margin-top:4px;background:#0E7A3C;color:#fff;font-size:10px;font-weight:700;padding:2px 8px;border-radius:99px">✓ Vérifié</span>':''}
          <a href="${p.url}" style="display:block;margin-top:8px;text-align:center;background:#0C2340;color:#fff;padding:7px;border-radius:9px;font-weight:700;font-size:13px;text-decoration:none">Voir le terrain</a>
        </div>
      </div>`);
    group.push(m);
  });
  if (group.length) map.fitBounds(L.featureGroup(group).getBounds().pad(0.2));
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
