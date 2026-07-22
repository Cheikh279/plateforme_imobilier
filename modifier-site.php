<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u  = current_user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$q = db()->prepare('SELECT * FROM sites WHERE id=?');
$q->execute([$id]);
$site = $q->fetch();
if (!$site) { http_response_code(404); exit('Site introuvable.'); }

// Accès : administrateur, ou le vendeur propriétaire du site
$estAdmin = has_role('admin');
if (!$estAdmin && (int) $site['vendeur_id'] !== (int) $u['id']) {
    http_response_code(403);
    exit('Vous ne pouvez modifier que vos propres sites.');
}

$pageTitle = 'Modifier le site';
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $nom = trim($_POST['nom'] ?? '');
    if (mb_strlen($nom) < 3) { flash('erreur', 'Le nom du site est requis.'); set_old($_POST); redirect('/modifier-site.php?id=' . $id); }

    // Image (plan) : remplacée seulement si un nouveau fichier est fourni
    $cover = $site['image'];
    if (!empty($_FILES['image']['name']) && is_uploaded_file($_FILES['image']['tmp_name'])
        && upload_valide($_FILES['image']['name'], (int) $_FILES['image']['size'], ['jpg','jpeg','png','webp'], 8)) {
        @mkdir(UPLOAD_DIR . '/sites', 0777, true);
        $safe = 'plan_' . time() . '_' . nom_fichier_sur($_FILES['image']['name']);
        if (@move_uploaded_file($_FILES['image']['tmp_name'], UPLOAD_DIR . '/sites/' . $safe)) $cover = UPLOAD_URL . '/sites/' . $safe;
    }

    // Vidéo : lien YouTube prioritaire, sinon fichier ; sinon on garde l'existante
    $video = $site['video'];
    $lien = trim($_POST['video_url'] ?? '');
    if ($lien !== '') {
        $video = $lien;
    } elseif (!empty($_FILES['video']['name']) && is_uploaded_file($_FILES['video']['tmp_name'])
        && upload_valide($_FILES['video']['name'], (int) $_FILES['video']['size'], ['mp4','webm','ogg','mov','m4v'], 60)) {
        @mkdir(UPLOAD_DIR . '/sites', 0777, true);
        $vsafe = 'video_' . time() . '_' . nom_fichier_sur($_FILES['video']['name']);
        if (@move_uploaded_file($_FILES['video']['tmp_name'], UPLOAD_DIR . '/sites/' . $vsafe)) $video = UPLOAD_URL . '/sites/' . $vsafe;
    }
    if (isset($_POST['supprimer_video'])) { $video = null; }

    db()->prepare('UPDATE sites SET nom=?, description=?, region=?, departement=?, commune=?, quartier=?, adresse=?, image=?, video=? WHERE id=?')
        ->execute([
            $nom, trim($_POST['description'] ?? ''),
            trim($_POST['region'] ?? ''), trim($_POST['departement'] ?? ''),
            trim($_POST['commune'] ?? ''), trim($_POST['quartier'] ?? ''), trim($_POST['adresse'] ?? ''),
            $cover, $video, $id,
        ]);
    audit('modifier_site', $nom . ' (#' . $id . ')');
    flash('succes', 'Site « ' . $nom . ' » mis à jour.');
    redirect($estAdmin ? '/dashboard/#sitesSection' : '/dashboard/');
}

require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <a href="<?= url($estAdmin ? '/dashboard/#sitesSection' : '/dashboard/') ?>" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour</a>

  <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 sm:p-8">
    <h1 class="flex items-center gap-2 text-2xl font-extrabold"><i data-lucide="layout-grid" class="h-6 w-6 text-brand"></i>Modifier le site</h1>
    <p class="mt-1 text-sm text-slate-500">Réf. <?= e($site['reference']) ?> · <?= (int) (db()->query('SELECT COUNT(*) FROM terrains WHERE site_id=' . $id)->fetchColumn()) ?> parcelle(s) rattachée(s). La modification des parcelles se fait terrain par terrain.</p>

    <form method="post" enctype="multipart/form-data" class="mt-6 space-y-4">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">

      <div><label class="mb-1.5 block text-sm font-semibold">Nom du site *</label>
        <input name="nom" value="<?= e(old('nom', $site['nom'])) ?>" required class="<?= $champ ?>"></div>

      <div><label class="mb-1.5 block text-sm font-semibold">Description</label>
        <textarea name="description" rows="3" class="<?= $champ ?>"><?= e(old('description', $site['description'])) ?></textarea></div>

      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-sm font-semibold">Région</label><input name="region" value="<?= e(old('region', $site['region'])) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Département</label><input name="departement" value="<?= e(old('departement', $site['departement'])) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Commune</label><input name="commune" value="<?= e(old('commune', $site['commune'])) ?>" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Quartier</label><input name="quartier" value="<?= e(old('quartier', $site['quartier'])) ?>" class="<?= $champ ?>"></div>
      </div>
      <div><label class="mb-1.5 block text-sm font-semibold">Adresse</label><input name="adresse" value="<?= e(old('adresse', $site['adresse'])) ?>" class="<?= $champ ?>"></div>

      <!-- Image (plan) -->
      <div>
        <label class="mb-1.5 block text-sm font-semibold">Image / plan du site</label>
        <div class="flex items-center gap-3">
          <img src="<?= e($site['image'] ?: image_terrain(null)) ?>" class="h-16 w-20 rounded-lg object-cover" alt="">
          <label class="flex cursor-pointer items-center gap-2 rounded-xl border-2 border-dashed border-slate-300 px-4 py-3 text-sm hover:border-brand dark:border-slate-700">
            <i data-lucide="image" class="h-5 w-5 text-brand"></i><span id="imgLbl">Changer l'image</span>
            <input type="file" name="image" accept="image/*" class="hidden" onchange="document.getElementById('imgLbl').textContent=this.files[0]?.name||'Changer l\'image'">
          </label>
        </div>
      </div>

      <!-- Vidéo -->
      <div>
        <label class="mb-1.5 block text-sm font-semibold">Vidéo du site</label>
        <?php if ($site['video']): ?>
          <label class="mb-2 flex items-center gap-2 text-xs font-semibold text-red-600"><input type="checkbox" name="supprimer_video" class="accent-red-600">Supprimer la vidéo actuelle</label>
        <?php endif; ?>
        <input name="video_url" placeholder="Lien YouTube : https://youtu.be/…" class="<?= $champ ?>">
        <label class="mt-2 flex cursor-pointer items-center gap-2 rounded-xl border-2 border-dashed border-slate-300 px-4 py-3 text-sm hover:border-accent dark:border-slate-700">
          <i data-lucide="video" class="h-5 w-5 text-accent"></i><span id="vidLbl">…ou importer un fichier vidéo</span>
          <input type="file" name="video" accept="video/*" class="hidden" onchange="document.getElementById('vidLbl').textContent=this.files[0]?.name||'Vidéo choisie'">
        </label>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <a href="<?= url('/site.php?id=' . $id) ?>" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Voir le site</a>
        <button class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="save" class="h-4 w-4"></i>Enregistrer</button>
      </div>
    </form>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
