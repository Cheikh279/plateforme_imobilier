<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Publier un terrain';
require_login();
$u = current_user();

// Seuls les vendeurs (comptes créés par l'admin) et l'admin peuvent publier
if (!has_role('vendeur', 'admin')) {
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="mx-auto max-w-xl px-4 py-20 text-center sm:px-6">
      <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-brand-50 text-brand dark:bg-brand-600/15"><i data-lucide="store" class="h-8 w-8"></i></span>
      <h1 class="mt-5 text-2xl font-extrabold">Publier un terrain</h1>
      <p class="mt-3 text-slate-500">La publication d'annonces est réservée aux <b>comptes vendeurs</b>. Pour des raisons de sécurité, un compte vendeur est créé par l'administrateur SECURSUUF après vérification.</p>
      <div class="mt-6 flex justify-center gap-3">
        <a href="<?= url('/contact.php') ?>" class="flex items-center gap-2 rounded-xl bg-brand px-5 py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="mail" class="h-5 w-5"></i>Demander un compte vendeur</a>
        <a href="<?= url('/annonces.php') ?>" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Voir les terrains</a>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('erreur','Session expiree.'); redirect('/publier.php'); }
    $titre = trim($_POST['titre'] ?? '');
    $prix  = (int) ($_POST['prix'] ?? 0);
    $surf  = (int) ($_POST['superficie'] ?? 0);
    $errors = [];
    if ($prix <= 0)            $errors[] = 'Prix invalide.';
    if ($surf <= 0)            $errors[] = 'Superficie invalide.';
    if ($errors) { foreach ($errors as $er) flash('erreur',$er); set_old($_POST); redirect('/publier.php'); }

    $ref = generer_reference('TER');
    // Type de document : liste OU saisie libre (nettoye)
    $typeDoc = trim($_POST['type_document'] ?? '');
    if ($typeDoc === '') $typeDoc = 'titre_foncier';
    $typeDoc = mb_substr($typeDoc, 0, 100);
    // Titre optionnel : genere un titre par defaut si vide
    if ($titre === '') {
        $lieu = trim(($_POST['commune'] ?? '') . ' ' . ($_POST['region'] ?? ''));
        $titre = 'Terrain ' . ($lieu !== '' ? 'à ' . $lieu : $ref);
    }

    // Rattachement éventuel à un site du vendeur (ou de tout site si admin)
    $siteId = (int) ($_POST['site_id'] ?? 0);
    if ($siteId) {
        $chk = db()->prepare('SELECT id FROM sites WHERE id=?' . (has_role('admin') ? '' : ' AND vendeur_id=?'));
        $chk->execute(has_role('admin') ? [$siteId] : [$siteId, $u['id']]);
        if (!$chk->fetch()) $siteId = 0;
    }

    $stmt = db()->prepare('INSERT INTO terrains
        (reference,titre,description,prix,superficie,region,departement,commune,quartier,adresse,latitude,longitude,type_document,statut,valide,vendeur_id,site_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)');   // publication immediate (valide=1)
    $stmt->execute([
        $ref,$titre,trim($_POST['description']??''),$prix,$surf,
        trim($_POST['region']??''),trim($_POST['departement']??''),trim($_POST['commune']??''),trim($_POST['quartier']??''),trim($_POST['adresse']??''),
        ($_POST['latitude']??'')!==''?(float)$_POST['latitude']:null,
        ($_POST['longitude']??'')!==''?(float)$_POST['longitude']:null,
        $typeDoc,'disponible',(int)$u['id'], $siteId ?: null,
    ]);
    $tid = (int) db()->lastInsertId();

    // Photos
    @mkdir(UPLOAD_DIR.'/terrains', 0777, true);
    $hasPhoto = false;
    if (!empty($_FILES['photos']['name'][0])) {
        foreach ($_FILES['photos']['tmp_name'] as $i=>$tmp) {
            if (!is_uploaded_file($tmp)) continue;
            if (!upload_valide($_FILES['photos']['name'][$i], (int)$_FILES['photos']['size'][$i], ['jpg','jpeg','png','gif','webp'], 5)) continue;
            $safe = $tid.'_'.$i.'_'.nom_fichier_sur($_FILES['photos']['name'][$i]);
            if (@move_uploaded_file($tmp, UPLOAD_DIR.'/terrains/'.$safe)) {
                db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,?)')
                   ->execute([$tid, UPLOAD_URL.'/terrains/'.$safe, 'photo', $hasPhoto?0:1]);
                $hasPhoto = true;
            }
        }
    }
    if (!$hasPhoto) { // image par defaut
        db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,1)')
           ->execute([$tid, BASE_URL . '/assets/img/illustration-fonciere.svg', 'photo']);
    }

    // Videos (fichiers)
    if (!empty($_FILES['videos']['name'][0])) {
        foreach ($_FILES['videos']['tmp_name'] as $i=>$tmp) {
            if (!is_uploaded_file($tmp)) continue;
            if (!upload_valide($_FILES['videos']['name'][$i], (int)$_FILES['videos']['size'][$i], ['mp4','webm','ogg','mov','m4v'], 50)) continue;
            $safe = $tid.'_v'.$i.'_'.nom_fichier_sur($_FILES['videos']['name'][$i]);
            if (@move_uploaded_file($tmp, UPLOAD_DIR.'/terrains/'.$safe)) {
                db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,0)')
                   ->execute([$tid, UPLOAD_URL.'/terrains/'.$safe, 'video']);
            }
        }
    }
    // Video (lien YouTube / URL)
    $lienVideo = trim($_POST['video_url'] ?? '');
    if ($lienVideo !== '' && filter_var($lienVideo, FILTER_VALIDATE_URL)) {
        db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,0)')
           ->execute([$tid, $lienVideo, 'video']);
    }

    db()->prepare('INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)')
       ->execute([$tid,'Publication','Annonce publiée par le vendeur','check-circle']);

    foreach (db()->query("SELECT id FROM utilisateurs WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
        notifier((int)$adminId, 'Nouvelle annonce publiée', "Le vendeur a publié « $titre ».", 'info', '/annonce.php?id='.$tid);
    }
    notifier((int)$u['id'],'Annonce en ligne', 'Votre terrain est désormais visible par tous les visiteurs.', 'succes');
    audit('publier_terrain', $ref);
    flash('succes', 'Terrain publié ! Il est immédiatement visible par tout le monde.');
    redirect($siteId ? '/site.php?id=' . $siteId : '/annonce.php?id=' . $tid);
}
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
// Sites du vendeur (pour rattacher la parcelle)
$mesSites = db()->prepare("SELECT id, nom FROM sites WHERE " . (has_role('admin') ? '1=1' : 'vendeur_id=?') . " ORDER BY nom");
$mesSites->execute(has_role('admin') ? [] : [$u['id']]);
$mesSites = $mesSites->fetchAll();
$sitePre = (int) ($_GET['site'] ?? 0);
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="text-3xl font-extrabold">Publier un terrain</h1>
      <p class="mt-2 text-slate-500">Publication <b>immédiate</b> et visible par tous.</p>
    </div>
    <a href="<?= url('/publier-site.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="layout-grid" class="h-4 w-4"></i>Créer un site</a>
  </div>

  <form method="post" enctype="multipart/form-data" class="mt-8 space-y-6">
    <?= csrf_field() ?>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Informations générales</h2>
      <div class="mt-4 space-y-4">
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Rattacher à un site <span class="font-normal text-slate-400">(facultatif)</span></label>
          <select name="site_id" class="<?= $champ ?>">
            <option value="0">— Terrain indépendant (hors site) —</option>
            <?php foreach ($mesSites as $ms): ?><option value="<?= $ms['id'] ?>" <?= $sitePre===(int)$ms['id']?'selected':'' ?>><?= e($ms['nom']) ?></option><?php endforeach; ?>
          </select>
          <p class="mt-1 text-xs text-slate-400">Choisissez un site pour en faire une parcelle, ou laissez « indépendant ». <a href="<?= url('/publier-site.php') ?>" class="text-brand hover:underline">Créer un site</a></p>
        </div>
        <div><label class="mb-1.5 block text-sm font-semibold">Titre de l'annonce <span class="font-normal text-slate-400">(facultatif)</span></label><input name="titre" value="<?= old('titre') ?>" placeholder="Ex : Terrain vue mer aux Almadies (généré automatiquement si vide)" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Description</label><textarea name="description" rows="4" class="<?= $champ ?>" placeholder="Décrivez le terrain, ses atouts, sa viabilisation..."><?= old('description') ?></textarea></div>
        <div class="grid gap-4 sm:grid-cols-3">
          <div><label class="mb-1.5 block text-sm font-semibold">Prix (FCFA) *</label><input type="number" name="prix" value="<?= old('prix') ?>" required class="<?= $champ ?>"></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Superficie (m²) *</label><input type="number" name="superficie" value="<?= old('superficie') ?>" required class="<?= $champ ?>"></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Type de document</label>
            <input name="type_document" list="doctypes" value="<?= old('type_document') ?>" placeholder="Choisir ou saisir…" class="<?= $champ ?>">
            <datalist id="doctypes">
              <option value="Titre foncier"><option value="Bail"><option value="Délibération"><option value="Plan cadastral"><option value="Permis d'occuper"><option value="Acte de vente"><option value="Certificat de non-litige">
            </datalist>
            <p class="mt-1 text-xs text-slate-400">Sélectionnez dans la liste ou écrivez votre propre type.</p>
          </div>
        </div>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Localisation</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-sm font-semibold">Région</label><input name="region" value="<?= old('region') ?>" placeholder="Dakar" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Département</label><input name="departement" value="<?= old('departement') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Commune</label><input name="commune" value="<?= old('commune') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Quartier</label><input name="quartier" value="<?= old('quartier') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Latitude GPS</label><input name="latitude" value="<?= old('latitude') ?>" placeholder="14.7439" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Longitude GPS</label><input name="longitude" value="<?= old('longitude') ?>" placeholder="-17.5170" class="<?= $champ ?>"></div>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Photos & vidéos</h2>

      <label class="mt-4 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-8 text-center hover:border-brand dark:border-slate-700 dark:bg-slate-950">
        <i data-lucide="image-plus" class="h-8 w-8 text-brand"></i>
        <span class="text-sm font-semibold">Ajouter des photos</span>
        <span class="text-xs text-slate-400">JPG, PNG — plusieurs fichiers possibles</span>
        <input type="file" name="photos[]" multiple accept="image/*" class="hidden" onchange="this.previousElementSibling.previousElementSibling.previousElementSibling.textContent=this.files.length+' photo(s) sélectionnée(s)'">
      </label>

      <label class="mt-3 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-8 text-center hover:border-accent dark:border-slate-700 dark:bg-slate-950">
        <i data-lucide="video" class="h-8 w-8 text-accent"></i>
        <span class="text-sm font-semibold">Ajouter des vidéos</span>
        <span class="text-xs text-slate-400">MP4, WebM (vidéo du terrain, drone…)</span>
        <input type="file" name="videos[]" multiple accept="video/*" class="hidden" onchange="this.previousElementSibling.previousElementSibling.previousElementSibling.textContent=this.files.length+' vidéo(s) sélectionnée(s)'">
      </label>

      <div class="mt-4">
        <label class="mb-1.5 block text-sm font-semibold">Ou lien vidéo (YouTube)</label>
        <input name="video_url" value="<?= old('video_url') ?>" placeholder="https://youtu.be/..." class="<?= $champ ?>">
        <p class="mt-1 text-xs text-slate-400">Idéal pour une visite guidée ou une vidéo drone hébergée sur YouTube.</p>
      </div>
    </div>

    <button class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand py-3.5 font-semibold text-white hover:bg-brand-700"><i data-lucide="send" class="h-5 w-5"></i>Soumettre l'annonce</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
