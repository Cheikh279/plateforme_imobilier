<?php
require_once __DIR__ . '/includes/functions.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare("SELECT t.*, u.prenom v_prenom, u.nom v_nom FROM terrains t LEFT JOIN utilisateurs u ON u.id=t.vendeur_id WHERE t.id=?");
$stmt->execute([$id]);
$t = $stmt->fetch();
if (!$t) { http_response_code(404); require __DIR__.'/includes/header.php'; echo '<div class="mx-auto max-w-3xl px-4 py-24 text-center"><h1 class="text-2xl font-bold">Passeport introuvable</h1></div>'; require __DIR__.'/includes/footer.php'; exit; }

$histo = db()->prepare("SELECT * FROM historique WHERE terrain_id=? ORDER BY cree_le ASC"); $histo->execute([$id]); $histo = $histo->fetchAll();
$docs  = db()->prepare("SELECT * FROM documents WHERE terrain_id=?"); $docs->execute([$id]); $docs = $docs->fetchAll();
$media = db()->prepare("SELECT * FROM medias WHERE terrain_id=? LIMIT 6"); $media->execute([$id]); $media = $media->fetchAll();
$ventes= db()->prepare("SELECT v.*, u.prenom, u.nom FROM ventes v LEFT JOIN utilisateurs u ON u.id=v.acheteur_id WHERE v.terrain_id=? ORDER BY v.cree_le DESC"); $ventes->execute([$id]); $ventes = $ventes->fetchAll();

$passUrl = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('/passeport.php?id=' . $id);
$qr = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=8&data=' . urlencode($passUrl);
$pageTitle = 'Passeport · ' . $t['titre'];
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
  <!-- En-tete passeport -->
  <div class="overflow-hidden rounded-3xl border border-slate-200 shadow-card dark:border-slate-800">
    <div class="relative bg-gradient-to-br from-brand-700 via-brand to-trust p-8 text-white">
      <div class="absolute right-6 top-6 flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold"><i data-lucide="shield-check" class="h-4 w-4"></i>Passeport numérique</div>
      <p class="text-sm text-white/70">SECURSUUF · Identité foncière</p>
      <h1 class="mt-2 text-3xl font-extrabold"><?= e($t['titre']) ?></h1>
      <p class="mt-1 text-white/80"><i data-lucide="map-pin" class="inline h-4 w-4"></i> <?= e("{$t['quartier']}, {$t['commune']}, {$t['region']}") ?></p>
      <div class="mt-6 flex flex-wrap items-end justify-between gap-6">
        <div class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:grid-cols-4">
          <div><p class="text-white/60">Référence</p><p class="font-bold"><?= e($t['reference']) ?></p></div>
          <div><p class="text-white/60">Superficie</p><p class="font-bold"><?= format_superficie($t['superficie']) ?></p></div>
          <div><p class="text-white/60">Document</p><p class="font-bold"><?= ucfirst(str_replace('_',' ',$t['type_document'])) ?></p></div>
          <div><p class="text-white/60">Statut</p><p class="font-bold"><?= ucfirst($t['statut']) ?></p></div>
        </div>
        <div class="rounded-2xl bg-white p-2 shadow-lg">
          <img src="<?= e($qr) ?>" alt="QR Code" class="h-28 w-28" width="112" height="112">
        </div>
      </div>
    </div>

    <div class="grid gap-8 bg-white p-8 dark:bg-slate-900 lg:grid-cols-[1fr_320px]">
      <!-- Historique -->
      <div>
        <h2 class="flex items-center gap-2 text-lg font-bold"><i data-lucide="history" class="h-5 w-5 text-brand"></i>Historique du terrain</h2>
        <div class="mt-5">
          <?php foreach ($histo as $i=>$h): ?>
            <div class="step-item relative flex gap-4 pb-6 last:pb-0">
              <div class="step-line relative"><span class="grid h-11 w-11 place-items-center rounded-full bg-brand-50 text-brand dark:bg-brand-600/15"><i data-lucide="<?= e($h['icone']) ?>" class="h-5 w-5"></i></span></div>
              <div class="pt-1"><p class="font-bold"><?= e($h['action']) ?></p><p class="text-sm text-slate-500"><?= e($h['description']) ?></p><p class="mt-0.5 text-xs text-slate-400"><?= date('d/m/Y', strtotime($h['cree_le'])) ?></p></div>
            </div>
          <?php endforeach; ?>
          <?php if(!$histo): ?><p class="text-sm text-slate-400">Aucun événement enregistré.</p><?php endif; ?>
        </div>

        <?php if ($ventes): ?>
        <h2 class="mt-6 flex items-center gap-2 text-lg font-bold"><i data-lucide="repeat" class="h-5 w-5 text-brand"></i>Ventes & mutations</h2>
        <div class="mt-3 space-y-2">
          <?php foreach ($ventes as $vt): ?>
            <div class="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
              <span><?= e(trim(($vt['prenom']??'').' '.($vt['nom']??''))) ?: 'Acheteur' ?> · <?= format_prix($vt['prix']) ?></span>
              <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold dark:bg-slate-800"><?= ucfirst(str_replace('_',' ',$vt['statut'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Colonne : docs, photos -->
      <div>
        <h3 class="text-sm font-bold uppercase tracking-wide text-slate-400">Documents</h3>
        <div class="mt-3 space-y-2">
          <?php foreach ($docs as $d): ?>
            <div class="flex items-center gap-2 rounded-lg border border-slate-200 p-2.5 text-sm dark:border-slate-800"><i data-lucide="file-text" class="h-4 w-4 text-red-500"></i><?= e(ucfirst(str_replace('_',' ',$d['type']))) ?></div>
          <?php endforeach; ?>
        </div>
        <h3 class="mt-5 text-sm font-bold uppercase tracking-wide text-slate-400">Galerie</h3>
        <div class="mt-3 grid grid-cols-3 gap-2">
          <?php foreach ($media as $m): ?><img src="<?= e($m['url']) ?>" class="aspect-square rounded-lg object-cover" alt=""><?php endforeach; ?>
        </div>
        <div class="mt-5 rounded-xl bg-slate-50 p-3 text-center text-xs text-slate-500 dark:bg-slate-950">
          Scannez le QR code pour accéder à ce passeport à tout moment.
        </div>
        <a href="<?= url('/annonce.php?id='.$id) ?>" class="mt-3 flex items-center justify-center gap-2 rounded-xl bg-brand py-2.5 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="external-link" class="h-4 w-4"></i>Voir l'annonce</a>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
