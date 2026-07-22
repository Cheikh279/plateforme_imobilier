<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u = current_user();
$pageTitle = 'Créer un site';

if (!has_role('vendeur', 'admin')) {
    require __DIR__ . '/includes/header.php';
    echo '<section class="mx-auto max-w-xl px-4 py-20 text-center"><h1 class="text-2xl font-extrabold">Réservé aux vendeurs</h1><p class="mt-3 text-slate-500">La création de sites est réservée aux comptes vendeurs (créés par l\'administrateur).</p><a href="'.url('/contact.php').'" class="mt-6 inline-block rounded-xl bg-brand px-5 py-3 font-semibold text-white">Nous contacter</a></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $nom = trim($_POST['nom'] ?? '');
    if (mb_strlen($nom) < 3) { flash('erreur','Le nom du site est requis.'); set_old($_POST); redirect('/publier-site.php'); }

    $ref = generer_reference('SITE');
    @mkdir(UPLOAD_DIR.'/sites', 0777, true);

    // Image / plan global du site
    $cover = BASE_URL . '/assets/img/illustration-fonciere.svg';
    if (!empty($_FILES['image']['name']) && is_uploaded_file($_FILES['image']['tmp_name'])
        && upload_valide($_FILES['image']['name'], (int)$_FILES['image']['size'], ['jpg','jpeg','png','webp'], 8)) {
        $safe = 'plan_'.time().'_'.nom_fichier_sur($_FILES['image']['name']);
        if (@move_uploaded_file($_FILES['image']['tmp_name'], UPLOAD_DIR.'/sites/'.$safe)) $cover = UPLOAD_URL.'/sites/'.$safe;
    }

    // Vidéo : lien (YouTube…) OU fichier
    $video = null;
    $lien = trim($_POST['video_url'] ?? '');
    if ($lien !== '' && filter_var($lien, FILTER_VALIDATE_URL)) {
        $video = $lien;
    } elseif (!empty($_FILES['video']['name']) && is_uploaded_file($_FILES['video']['tmp_name'])
        && upload_valide($_FILES['video']['name'], (int)$_FILES['video']['size'], ['mp4','webm','ogg','mov','m4v'], 60)) {
        $vsafe = 'video_'.time().'_'.nom_fichier_sur($_FILES['video']['name']);
        if (@move_uploaded_file($_FILES['video']['tmp_name'], UPLOAD_DIR.'/sites/'.$vsafe)) $video = UPLOAD_URL.'/sites/'.$vsafe;
    }

    $mode = ($_POST['mode'] ?? 'parcelles') === 'plan' ? 'plan' : 'parcelles';

    $stmt = db()->prepare('INSERT INTO sites (reference,nom,description,region,departement,commune,quartier,adresse,latitude,longitude,image,video,vendeur_id,statut,mode)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $ref, $nom, trim($_POST['description']??''),
        trim($_POST['region']??''), trim($_POST['departement']??''), trim($_POST['commune']??''), trim($_POST['quartier']??''), trim($_POST['adresse']??''),
        ($_POST['latitude']??'')!==''?(float)$_POST['latitude']:null,
        ($_POST['longitude']??'')!==''?(float)$_POST['longitude']:null,
        $cover, $video, (int)$u['id'], 'disponible', $mode,
    ]);
    $sid = (int) db()->lastInsertId();
    audit('creer_site', $ref);

    if ($mode === 'plan') {
        flash('succes', 'Site créé en mode plan interactif ! Les acheteurs pourront cliquer sur le plan pour commander une parcelle.');
        redirect('/site.php?id=' . $sid);
    }

    /* ---- Génération des parcelles saisies pendant la création ---- */
    $reg=trim($_POST['region']??''); $dep=trim($_POST['departement']??''); $com=trim($_POST['commune']??''); $qua=trim($_POST['quartier']??'');
    $baseLat = ($_POST['latitude']??'')!==''?(float)$_POST['latitude']:null;
    $baseLng = ($_POST['longitude']??'')!==''?(float)$_POST['longitude']:null;
    $verifie = isset($_POST['parcelles_verifiees']) ? 1 : 0;

    $lots = []; // [numero, superficie, prix]
    if (($_POST['parc_mode'] ?? '') === 'uniforme') {
        $surfC = (int) ($_POST['superficie_commune'] ?? 0);
        $prixC = (int) ($_POST['prix_commun'] ?? 0);
        if ($surfC > 0 && $prixC > 0) {
            foreach (parse_numeros_parcelles($_POST['numeros'] ?? '') as $n) $lots[] = [$n, $surfC, $prixC];
        }
    } elseif (($_POST['parc_mode'] ?? '') === 'varie') {
        $nn = (array)($_POST['p_numero'] ?? []); $ss = (array)($_POST['p_superficie'] ?? []); $pp = (array)($_POST['p_prix'] ?? []);
        foreach ($nn as $i => $n) {
            $s = (int)($ss[$i] ?? 0); $p = (int)($pp[$i] ?? 0);
            if ($s > 0 && $p > 0) $lots[] = [trim((string)$n) !== '' ? trim((string)$n) : (string)(count($lots)+1), $s, $p];
        }
    }
    $lots = array_slice($lots, 0, 500);

    if ($lots) {
        $insP = db()->prepare('INSERT INTO terrains (reference,titre,description,prix,superficie,region,departement,commune,quartier,latitude,longitude,type_document,statut,valide,verifie,vendeur_id,site_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)');
        $insM = db()->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,1)');
        foreach ($lots as $k => [$n, $s, $p]) {
            $pref = 'PARC-'.date('Y').'-'.$sid.str_pad((string)($k+1), 3, '0', STR_PAD_LEFT);
            $lat = $baseLat!==null ? $baseLat + (mt_rand(-40,40)/10000) : null;
            $lng = $baseLng!==null ? $baseLng + (mt_rand(-40,40)/10000) : null;
            $insP->execute([$pref, 'Parcelle N° '.$n.' — '.$nom, 'Parcelle du site '.$nom.'.', $p, $s, $reg, $dep, $com, $qua, $lat, $lng, 'titre_foncier', 'disponible', $verifie, (int)$u['id'], $sid]);
            $insM->execute([(int)db()->lastInsertId(), $cover, 'photo']);
        }
        flash('succes', 'Site créé avec ' . count($lots) . ' parcelle(s) !');
        redirect('/site.php?id=' . $sid);
    }

    flash('succes', 'Site créé ! Ajoutez maintenant des parcelles à ce site.');
    redirect('/publier.php?site=' . $sid);
}
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <h1 class="text-3xl font-extrabold">Créer un site (lotissement)</h1>
  <p class="mt-2 text-slate-500">Un site regroupe plusieurs parcelles. Après création, vous pourrez y ajouter des parcelles.</p>

  <form method="post" enctype="multipart/form-data" class="mt-8 space-y-6">
    <?= csrf_field() ?>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Type de site</h2>
      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <label class="flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-slate-200 p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
          <span class="flex items-center gap-2 font-semibold"><input type="radio" name="mode" value="parcelles" checked class="accent-brand"><i data-lucide="list" class="h-4 w-4"></i>Parcelles individuelles</span>
          <span class="pl-6 text-xs text-slate-500">Vous ajoutez chaque parcelle une à une (petit/moyen lotissement).</span>
        </label>
        <label class="flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-slate-200 p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
          <span class="flex items-center gap-2 font-semibold"><input type="radio" name="mode" value="plan" class="accent-brand"><i data-lucide="map" class="h-4 w-4"></i>Plan interactif</span>
          <span class="pl-6 text-xs text-slate-500">Grand lotissement : l'acheteur clique sur le plan pour commander une parcelle. <b>Le plan est obligatoire.</b></span>
        </label>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <div class="space-y-4">
        <div><label class="mb-1.5 block text-sm font-semibold">Nom du site *</label><input name="nom" value="<?= old('nom') ?>" required placeholder="Ex : Cité Les Almadies Prestige" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Description</label><textarea name="description" rows="4" class="<?= $champ ?>" placeholder="Viabilisation, atouts, environnement, sécurité..."><?= old('description') ?></textarea></div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Image du plan global du site</label>
          <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-8 text-center hover:border-brand dark:border-slate-700 dark:bg-slate-950">
            <i data-lucide="map" class="h-8 w-8 text-brand"></i><span class="text-sm font-semibold">Ajouter le plan / la photo du site</span><span class="text-xs text-slate-400">JPG, PNG — plan de lotissement ou vue d'ensemble</span>
            <input type="file" name="image" accept="image/*" class="hidden" onchange="this.previousElementSibling.previousElementSibling.previousElementSibling.textContent=this.files[0]?.name||'Plan choisi'">
          </label>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Vidéo du site <span class="font-normal text-slate-400">(facultatif)</span></label>
          <input name="video_url" value="<?= old('video_url') ?>" placeholder="Lien YouTube : https://youtu.be/..." class="<?= $champ ?>">
          <label class="mt-2 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-6 text-center hover:border-accent dark:border-slate-700 dark:bg-slate-950">
            <i data-lucide="video" class="h-7 w-7 text-accent"></i><span class="text-sm font-semibold">…ou importer un fichier vidéo</span><span class="text-xs text-slate-400">MP4, WebM</span>
            <input type="file" name="video" accept="video/*" class="hidden" onchange="this.previousElementSibling.previousElementSibling.previousElementSibling.textContent=this.files[0]?.name||'Vidéo choisie'">
          </label>
        </div>
      </div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Localisation du site</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-sm font-semibold">Région</label><input name="region" value="<?= old('region') ?>" placeholder="Dakar" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Département</label><input name="departement" value="<?= old('departement') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Commune</label><input name="commune" value="<?= old('commune') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Quartier</label><input name="quartier" value="<?= old('quartier') ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Latitude GPS</label><input name="latitude" value="<?= old('latitude') ?>" placeholder="14.7439" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Longitude GPS</label><input name="longitude" value="<?= old('longitude') ?>" placeholder="-17.5170" class="<?= $champ ?>"></div>
      </div>
    </div>

    <!-- Parcelles (mode "parcelles individuelles") -->
    <div id="parcellesCard" class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Parcelles du site <span class="font-normal text-slate-400">(facultatif — vous pourrez aussi en ajouter après)</span></h2>
      <p class="mt-1 text-xs text-slate-500">Renseignez directement les parcelles connues : numéro, superficie et prix.</p>

      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <label class="flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
          <span class="flex items-center gap-2 text-sm font-semibold"><input type="radio" name="parc_mode" value="uniforme" checked onchange="majParcMode()" class="accent-brand"><i data-lucide="copy" class="h-4 w-4"></i>Toutes identiques</span>
          <span class="pl-6 text-xs text-slate-500">Même superficie et même prix → saisis une seule fois.</span>
        </label>
        <label class="flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
          <span class="flex items-center gap-2 text-sm font-semibold"><input type="radio" name="parc_mode" value="varie" onchange="majParcMode()" class="accent-brand"><i data-lucide="list" class="h-4 w-4"></i>Différentes</span>
          <span class="pl-6 text-xs text-slate-500">Chaque parcelle a sa propre superficie / prix.</span>
        </label>
      </div>

      <!-- Uniforme -->
      <div id="blocUniforme" class="mt-4 grid gap-4 sm:grid-cols-3">
        <div><label class="mb-1.5 block text-sm font-semibold">Superficie commune (m²)</label><input type="number" name="superficie_commune" placeholder="Ex : 300" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Prix commun (FCFA)</label><input type="number" name="prix_commun" placeholder="Ex : 15000000" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Numéros de parcelles</label><input name="numeros" placeholder="Ex : 1-20 ou 1,2,5,8" class="<?= $champ ?>"><p class="mt-1 text-[11px] text-slate-400">Plage « 1-20 » ou liste « 1,2,5 ».</p></div>
      </div>

      <!-- Varie -->
      <div id="blocVarie" class="mt-4 hidden">
        <div id="lignesParcelles" class="space-y-2">
          <div class="grid grid-cols-[1fr_1fr_1fr_auto] gap-2">
            <input name="p_numero[]" placeholder="N°" class="<?= $champ ?>">
            <input type="number" name="p_superficie[]" placeholder="Superficie m²" class="<?= $champ ?>">
            <input type="number" name="p_prix[]" placeholder="Prix FCFA" class="<?= $champ ?>">
            <button type="button" onclick="this.closest('.grid').remove()" class="grid h-11 w-11 place-items-center rounded-xl border border-slate-300 text-red-500 hover:bg-red-50 dark:border-slate-700"><i data-lucide="x" class="h-4 w-4"></i></button>
          </div>
        </div>
        <button type="button" onclick="ajouterLigne()" class="mt-2 flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="plus" class="h-4 w-4"></i>Ajouter une parcelle</button>
      </div>

      <label class="mt-4 flex cursor-pointer items-center gap-2 text-sm font-semibold"><input type="checkbox" name="parcelles_verifiees" value="1" class="h-4 w-4 rounded accent-trust">Ces parcelles sont vérifiées (badge « Vérifié »)</label>
    </div>

    <button class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand py-3.5 font-semibold text-white hover:bg-brand-700"><i data-lucide="layout-grid" class="h-5 w-5"></i>Créer le site</button>
  </form>
</section>

<script>
function majParcMode(){
  const uniforme = document.querySelector('input[name="parc_mode"]:checked')?.value === 'uniforme';
  document.getElementById('blocUniforme').classList.toggle('hidden', !uniforme);
  document.getElementById('blocVarie').classList.toggle('hidden', uniforme);
}
function ajouterLigne(){
  const html = `<div class="grid grid-cols-[1fr_1fr_1fr_auto] gap-2">
    <input name="p_numero[]" placeholder="N°" class="<?= $champ ?>">
    <input type="number" name="p_superficie[]" placeholder="Superficie m²" class="<?= $champ ?>">
    <input type="number" name="p_prix[]" placeholder="Prix FCFA" class="<?= $champ ?>">
    <button type="button" onclick="this.closest('.grid').remove()" class="grid h-11 w-11 place-items-center rounded-xl border border-slate-300 text-red-500 hover:bg-red-50 dark:border-slate-700"><i data-lucide="x" class="h-4 w-4"></i></button>
  </div>`;
  document.getElementById('lignesParcelles').insertAdjacentHTML('beforeend', html);
  if (window.lucide) lucide.createIcons();
}
// Masque la section parcelles en mode "plan interactif"
function majModeSite(){
  const plan = document.querySelector('input[name="mode"]:checked')?.value === 'plan';
  document.getElementById('parcellesCard').classList.toggle('hidden', plan);
}
document.querySelectorAll('input[name="mode"]').forEach(r=>r.addEventListener('change', majModeSite));
majModeSite();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
