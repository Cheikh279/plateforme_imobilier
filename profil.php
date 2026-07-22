<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pageTitle = 'Mon profil';
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $do = $_POST['do'] ?? '';
    if ($do === 'infos') {
        // Photo de profil : mise à jour seulement si un nouveau fichier valide est envoyé
        $avatar = $u['avatar'];
        if (!empty($_FILES['avatar']['name']) && is_uploaded_file($_FILES['avatar']['tmp_name'])
            && upload_valide($_FILES['avatar']['name'], (int) $_FILES['avatar']['size'], ['jpg','jpeg','png','webp'], 4)) {
            @mkdir(UPLOAD_DIR . '/avatars', 0777, true);
            $safe = 'ava_' . $u['id'] . '_' . time() . '_' . nom_fichier_sur($_FILES['avatar']['name']);
            if (@move_uploaded_file($_FILES['avatar']['tmp_name'], UPLOAD_DIR . '/avatars/' . $safe)) {
                $avatar = UPLOAD_URL . '/avatars/' . $safe;
            }
        }
        if (isset($_POST['supprimer_avatar'])) { $avatar = null; }
        db()->prepare('UPDATE utilisateurs SET prenom=?, nom=?, telephone=?, ville=?, bio=?, avatar=? WHERE id=?')
           ->execute([trim($_POST['prenom']), trim($_POST['nom']), trim($_POST['telephone']), trim($_POST['ville']), trim($_POST['bio']), $avatar, $u['id']]);
        flash('succes', 'Profil mis à jour.');
    } elseif ($do === 'mdp') {
        if (!password_verify($_POST['actuel'] ?? '', $u['mot_de_passe'])) {
            flash('erreur', 'Mot de passe actuel incorrect.');
        } elseif (strlen($_POST['nouveau'] ?? '') < 6) {
            flash('erreur', 'Nouveau mot de passe trop court (6 caractères min).');
        } else {
            db()->prepare('UPDATE utilisateurs SET mot_de_passe=? WHERE id=?')->execute([password_hash($_POST['nouveau'], PASSWORD_DEFAULT), $u['id']]);
            audit('changement_mdp');
            flash('succes', 'Mot de passe modifié.');
        }
    } elseif ($do === '2fa') {
        db()->prepare('UPDATE utilisateurs SET deux_fa = 1 - deux_fa WHERE id=?')->execute([$u['id']]);
        flash('info', 'Paramètre de double authentification mis à jour.');
    }
    redirect('/profil.php');
}
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <div class="flex items-center gap-4">
    <?= avatar_html($u, 'h-16 w-16', 'rounded-2xl', 'text-2xl') ?>
    <div><h1 class="text-2xl font-extrabold"><?= e($u['prenom'].' '.$u['nom']) ?></h1>
    <p class="text-sm text-brand"><?= role_label($u['role']) ?> · <?= e($u['email']) ?></p></div>
    <a href="<?= url('/dashboard/') ?>" class="ml-auto rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Tableau de bord</a>
  </div>

  <!-- Infos -->
  <form method="post" enctype="multipart/form-data" class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
    <?= csrf_field() ?><input type="hidden" name="do" value="infos">
    <h2 class="font-bold">Informations personnelles</h2>

    <!-- Photo de profil -->
    <div class="mt-4 flex flex-wrap items-center gap-4 rounded-2xl bg-slate-50 p-4 dark:bg-slate-950">
      <span id="avaPreview"><?= avatar_html($u, 'h-20 w-20', 'rounded-2xl', 'text-3xl') ?></span>
      <div class="min-w-0">
        <p class="text-sm font-semibold">Photo de profil</p>
        <p class="text-xs text-slate-400">JPG, PNG ou WebP — 4 Mo max.</p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
          <label class="flex cursor-pointer items-center gap-2 rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">
            <i data-lucide="camera" class="h-4 w-4"></i>Choisir une photo
            <input type="file" name="avatar" accept="image/*" class="hidden" onchange="previewAvatar(this)">
          </label>
          <?php if (!empty($u['avatar'])): ?>
            <label class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-red-600"><input type="checkbox" name="supprimer_avatar" class="accent-red-600">Retirer la photo</label>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
      <div><label class="mb-1.5 block text-sm font-semibold">Prénom</label><input name="prenom" value="<?= e($u['prenom']) ?>" class="<?= $champ ?>"></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Nom</label><input name="nom" value="<?= e($u['nom']) ?>" class="<?= $champ ?>"></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Téléphone</label><input name="telephone" value="<?= e($u['telephone']) ?>" class="<?= $champ ?>"></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Ville</label><input name="ville" value="<?= e($u['ville']) ?>" class="<?= $champ ?>"></div>
      <div class="sm:col-span-2"><label class="mb-1.5 block text-sm font-semibold">Bio</label><textarea name="bio" rows="3" class="<?= $champ ?>"><?= e($u['bio']) ?></textarea></div>
    </div>
    <button class="mt-4 rounded-xl bg-brand px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Enregistrer</button>
  </form>

  <div class="mt-6 grid gap-6 sm:grid-cols-2">
    <!-- Mot de passe -->
    <form method="post" class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <?= csrf_field() ?><input type="hidden" name="do" value="mdp">
      <h2 class="font-bold">Mot de passe</h2>
      <div class="mt-4 space-y-3">
        <input type="password" name="actuel" placeholder="Mot de passe actuel" required class="<?= $champ ?>">
        <input type="password" name="nouveau" placeholder="Nouveau mot de passe" required class="<?= $champ ?>">
      </div>
      <button class="mt-4 rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900">Modifier</button>
    </form>

    <!-- Securite -->
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Sécurité</h2>
      <div class="mt-4 flex items-center justify-between rounded-xl bg-slate-50 p-4 dark:bg-slate-950">
        <div class="flex items-center gap-3">
          <i data-lucide="shield" class="h-5 w-5 text-trust-600"></i>
          <div><p class="text-sm font-semibold">Double authentification (2FA)</p>
          <p class="text-xs text-slate-500"><?= $u['deux_fa'] ? 'Activée' : 'Désactivée' ?></p></div>
        </div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="2fa">
          <button class="relative h-6 w-11 rounded-full transition <?= $u['deux_fa']?'bg-trust':'bg-slate-300 dark:bg-slate-700' ?>">
            <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white transition-all <?= $u['deux_fa']?'left-[22px]':'left-0.5' ?>"></span>
          </button>
        </form>
      </div>
      <p class="mt-3 text-xs text-slate-400">Membre depuis <?= date('d/m/Y', strtotime($u['cree_le'])) ?>.</p>
    </div>
  </div>
</section>
<script>
function previewAvatar(input) {
  var f = input.files && input.files[0];
  if (!f) return;
  var url = URL.createObjectURL(f);
  document.getElementById('avaPreview').innerHTML =
    '<img src="' + url + '" alt="" class="h-20 w-20 rounded-2xl object-cover">';
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
