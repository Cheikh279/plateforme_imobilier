<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u = current_user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM terrains WHERE id=?'); $stmt->execute([$id]); $t = $stmt->fetch();
if (!$t) { flash('erreur','Terrain introuvable.'); redirect('/dashboard/'); }
// Seul le proprietaire ou un admin
if ($t['vendeur_id'] != $u['id'] && $u['role'] !== 'admin') { flash('erreur','Action non autorisée.'); redirect('/dashboard/'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $statut = in_array($_POST['statut'] ?? '', ['disponible','reserve','en_verification','vendu'], true) ? $_POST['statut'] : $t['statut'];
    db()->prepare('UPDATE terrains SET titre=?, description=?, prix=?, superficie=?, region=?, departement=?, commune=?, quartier=?, adresse=?, latitude=?, longitude=?, type_document=?, statut=? WHERE id=?')
       ->execute([
        trim($_POST['titre']), trim($_POST['description']), (int)$_POST['prix'], (int)$_POST['superficie'],
        trim($_POST['region']), trim($_POST['departement']), trim($_POST['commune']), trim($_POST['quartier']), trim($_POST['adresse']),
        ($_POST['latitude']??'')!==''?(float)$_POST['latitude']:null, ($_POST['longitude']??'')!==''?(float)$_POST['longitude']:null,
        (trim($_POST['type_document']??'')!=='') ? mb_substr(trim($_POST['type_document']),0,100) : $t['type_document'],
        $statut, $id,
       ]);

    /* ---- Gestion des médias ---- */
    // 1. Suppression des médias cochés
    if (!empty($_POST['delete_media']) && is_array($_POST['delete_media'])) {
        foreach ($_POST['delete_media'] as $mid) {
            $mid = (int) $mid;
            $m = db()->prepare('SELECT url FROM medias WHERE id=? AND terrain_id=?'); $m->execute([$mid, $id]); $m = $m->fetch();
            if ($m) {
                if (str_starts_with((string)$m['url'], UPLOAD_URL)) @unlink(UPLOAD_DIR . substr($m['url'], strlen(UPLOAD_URL)));
                db()->prepare('DELETE FROM medias WHERE id=?')->execute([$mid]);
            }
        }
    }
    // 2. Ajout de nouvelles photos
    @mkdir(UPLOAD_DIR.'/terrains', 0777, true);
    if (!empty($_FILES['photos']['name'][0])) {
        foreach ($_FILES['photos']['tmp_name'] as $i=>$tmp) {
            if (!is_uploaded_file($tmp)) continue;
            if (!upload_valide($_FILES['photos']['name'][$i], (int)$_FILES['photos']['size'][$i], ['jpg','jpeg','png','gif','webp'], 5)) continue;
            $safe = $id.'_'.time().$i.'_'.nom_fichier_sur($_FILES['photos']['name'][$i]);
            if (@move_uploaded_file($tmp, UPLOAD_DIR.'/terrains/'.$safe))
                db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,0)')->execute([$id, UPLOAD_URL.'/terrains/'.$safe, 'photo']);
        }
    }
    // 3. Ajout de vidéos (fichiers + lien)
    if (!empty($_FILES['videos']['name'][0])) {
        foreach ($_FILES['videos']['tmp_name'] as $i=>$tmp) {
            if (!is_uploaded_file($tmp)) continue;
            if (!upload_valide($_FILES['videos']['name'][$i], (int)$_FILES['videos']['size'][$i], ['mp4','webm','ogg','mov','m4v'], 50)) continue;
            $safe = $id.'_v'.time().$i.'_'.nom_fichier_sur($_FILES['videos']['name'][$i]);
            if (@move_uploaded_file($tmp, UPLOAD_DIR.'/terrains/'.$safe))
                db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,0)')->execute([$id, UPLOAD_URL.'/terrains/'.$safe, 'video']);
        }
    }
    $lienVideo = trim($_POST['video_url'] ?? '');
    if ($lienVideo !== '' && filter_var($lienVideo, FILTER_VALIDATE_URL))
        db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,0)')->execute([$id, $lienVideo, 'video']);

    // 4. Photo principale
    $princ = (int) ($_POST['principale'] ?? 0);
    if ($princ) {
        $chk = db()->prepare("SELECT id FROM medias WHERE id=? AND terrain_id=? AND type<>'video'"); $chk->execute([$princ, $id]);
        if ($chk->fetch()) {
            db()->prepare('UPDATE medias SET principale=0 WHERE terrain_id=?')->execute([$id]);
            db()->prepare('UPDATE medias SET principale=1 WHERE id=?')->execute([$princ]);
        }
    }
    // 5. S'assurer qu'une photo principale existe
    $hasPrinc = db()->prepare("SELECT COUNT(*) FROM medias WHERE terrain_id=? AND principale=1 AND type<>'video'"); $hasPrinc->execute([$id]);
    if (!$hasPrinc->fetchColumn()) {
        $first = db()->prepare("SELECT id FROM medias WHERE terrain_id=? AND type<>'video' ORDER BY id LIMIT 1"); $first->execute([$id]);
        if ($fid = $first->fetchColumn()) db()->prepare('UPDATE medias SET principale=1 WHERE id=?')->execute([(int)$fid]);
    }

    audit('modifier_terrain', $t['reference']);
    flash('succes','Annonce mise à jour (infos et médias).');
    redirect('/annonce.php?id='.$id);
}

$medias = db()->prepare('SELECT * FROM medias WHERE terrain_id=? ORDER BY type, principale DESC, id'); $medias->execute([$id]); $medias = $medias->fetchAll();
$pageTitle = 'Modifier — ' . $t['titre'];
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <div class="flex items-center justify-between">
    <h1 class="text-3xl font-extrabold">Modifier l'annonce</h1>
    <form method="post" action="<?= url('/actions/supprimer-terrain.php') ?>" onsubmit="return confirm('Supprimer définitivement cette annonce ?')">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
      <button class="flex items-center gap-2 rounded-xl border border-red-300 px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-900 dark:hover:bg-red-950/30"><i data-lucide="trash-2" class="h-4 w-4"></i>Supprimer</button>
    </form>
  </div>

  <form method="post" enctype="multipart/form-data" class="mt-6 space-y-6">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <div class="space-y-4">
        <div><label class="mb-1.5 block text-sm font-semibold">Titre</label><input name="titre" value="<?= e($t['titre']) ?>" required class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Description</label><textarea name="description" rows="4" class="<?= $champ ?>"><?= e($t['description']) ?></textarea></div>
        <div class="grid gap-4 sm:grid-cols-4">
          <div><label class="mb-1.5 block text-sm font-semibold">Prix (FCFA)</label><input type="number" name="prix" value="<?= (int)$t['prix'] ?>" required class="<?= $champ ?>"></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Superficie</label><input type="number" name="superficie" value="<?= (int)$t['superficie'] ?>" required class="<?= $champ ?>"></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Document</label>
            <input name="type_document" list="doctypes" value="<?= e($t['type_document']) ?>" class="<?= $champ ?>">
            <datalist id="doctypes"><option value="Titre foncier"><option value="Bail"><option value="Délibération"><option value="Plan cadastral"><option value="Permis d'occuper"><option value="Acte de vente"><option value="Certificat de non-litige"></datalist></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Statut</label>
            <select name="statut" class="<?= $champ ?>"><?php foreach (['disponible'=>'Disponible','reserve'=>'Réservé','en_verification'=>'En vérification','vendu'=>'Vendu'] as $k=>$v): ?><option value="<?= $k ?>" <?= $t['statut']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        </div>
      </div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Localisation</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-sm font-semibold">Région</label><input name="region" value="<?= e($t['region']) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Département</label><input name="departement" value="<?= e($t['departement']) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Commune</label><input name="commune" value="<?= e($t['commune']) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Quartier</label><input name="quartier" value="<?= e($t['quartier']) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Latitude</label><input name="latitude" value="<?= e($t['latitude']) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Longitude</label><input name="longitude" value="<?= e($t['longitude']) ?>" class="<?= $champ ?>"></div>
        <div class="sm:col-span-2"><label class="mb-1.5 block text-sm font-semibold">Adresse</label><input name="adresse" value="<?= e($t['adresse']) ?>" class="<?= $champ ?>"></div>
      </div>
    </div>
    <!-- Médias -->
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Photos & vidéos</h2>

      <?php $mPhotos = array_filter($medias, fn($m)=>$m['type']!=='video'); $mVideos = array_filter($medias, fn($m)=>$m['type']==='video'); ?>
      <?php if ($mPhotos): ?>
      <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Photos actuelles <span class="font-normal normal-case">— choisissez la principale, cochez pour supprimer</span></p>
      <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <?php foreach ($mPhotos as $m): ?>
          <div class="overflow-hidden rounded-xl border <?= $m['principale']?'border-brand ring-2 ring-brand':'border-slate-200 dark:border-slate-700' ?>">
            <img src="<?= e($m['url']) ?>" class="aspect-square w-full object-cover" alt="">
            <div class="flex items-center justify-between gap-1 p-1.5 text-xs">
              <label class="flex cursor-pointer items-center gap-1 font-semibold"><input type="radio" name="principale" value="<?= $m['id'] ?>" <?= $m['principale']?'checked':'' ?> class="accent-brand">Principale</label>
              <label class="flex cursor-pointer items-center gap-1 text-red-600"><input type="checkbox" name="delete_media[]" value="<?= $m['id'] ?>" class="accent-red-600"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if ($mVideos): ?>
      <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-400">Vidéos actuelles</p>
      <div class="mt-2 space-y-1.5">
        <?php foreach ($mVideos as $m): ?>
          <label class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 p-2 text-sm dark:border-slate-700">
            <span class="flex min-w-0 items-center gap-2"><i data-lucide="video" class="h-4 w-4 shrink-0 text-accent"></i><span class="truncate"><?= e($m['url']) ?></span></span>
            <span class="flex shrink-0 items-center gap-1 text-xs font-semibold text-red-600"><input type="checkbox" name="delete_media[]" value="<?= $m['id'] ?>" class="accent-red-600">Supprimer</span>
          </label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-6 text-center hover:border-brand dark:border-slate-700 dark:bg-slate-950">
          <i data-lucide="image-plus" class="h-7 w-7 text-brand"></i><span class="text-sm font-semibold">Ajouter des photos</span>
          <input type="file" name="photos[]" multiple accept="image/*" class="hidden" onchange="this.previousElementSibling.textContent=this.files.length+' photo(s)'">
        </label>
        <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-6 text-center hover:border-accent dark:border-slate-700 dark:bg-slate-950">
          <i data-lucide="video" class="h-7 w-7 text-accent"></i><span class="text-sm font-semibold">Ajouter des vidéos</span>
          <input type="file" name="videos[]" multiple accept="video/*" class="hidden" onchange="this.previousElementSibling.textContent=this.files.length+' vidéo(s)'">
        </label>
      </div>
      <div class="mt-3">
        <label class="mb-1.5 block text-sm font-semibold">Ou lien vidéo (YouTube)</label>
        <input name="video_url" placeholder="https://youtu.be/..." class="<?= $champ ?>">
      </div>
    </div>

    <div class="flex gap-2">
      <button class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="save" class="h-5 w-5"></i>Enregistrer</button>
      <a href="<?= url('/annonce.php?id='.$id) ?>" class="rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Annuler</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
