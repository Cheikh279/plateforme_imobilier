<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$moi = current_user();
$id  = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM utilisateurs WHERE id=?'); $stmt->execute([$id]); $cible = $stmt->fetch();
if (!$cible) { flash('erreur','Utilisateur introuvable.'); redirect('/dashboard/'); }

$estMoi = ((int)$cible['id'] === (int)$moi['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $prenom = trim($_POST['prenom'] ?? '');
    $nom    = trim($_POST['nom'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $tel    = trim($_POST['telephone'] ?? '');
    $ville  = trim($_POST['ville'] ?? '');
    // Le rôle et l'activation sont modifiables sauf pour son propre compte (evite l'auto-blocage)
    $role   = $estMoi ? $cible['role'] : (in_array($_POST['role'] ?? '', ['acheteur','vendeur','agent','notaire','admin'], true) ? $_POST['role'] : $cible['role']);
    $actif  = $estMoi ? 1 : (isset($_POST['actif']) ? 1 : 0);
    $newpwd = $_POST['mot_de_passe'] ?? '';
    $err = null;

    if (mb_strlen($prenom) < 2 || mb_strlen($nom) < 2) $err = 'Nom et prénom requis.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Email invalide.';
    else {
        $c = db()->prepare('SELECT 1 FROM utilisateurs WHERE email=? AND id<>?'); $c->execute([$email,$id]);
        if ($c->fetch()) $err = 'Cet email est déjà utilisé par un autre compte.';
    }

    if ($err) { flash('erreur',$err); }
    else {
        db()->prepare('UPDATE utilisateurs SET prenom=?, nom=?, email=?, telephone=?, ville=?, role=?, actif=? WHERE id=?')
           ->execute([$prenom,$nom,$email,$tel,$ville,$role,$actif,$id]);
        if ($newpwd !== '') {
            if (strlen($newpwd) < 6) { flash('alerte','Mot de passe non modifié (6 caractères minimum).'); }
            else {
                db()->prepare('UPDATE utilisateurs SET mot_de_passe=? WHERE id=?')->execute([password_hash($newpwd, PASSWORD_DEFAULT), $id]);
                notifier($id,'Mot de passe réinitialisé','Votre mot de passe a été mis à jour par l\'administrateur.','info');
            }
        }
        audit('modifier_user', $email.' ('.$role.')');
        flash('succes','Utilisateur mis à jour.');
        redirect('/dashboard/');
    }
    // en cas d'erreur, recharge les valeurs saisies
    $cible = array_merge($cible, compact('prenom','nom','email','tel','ville') + ['telephone'=>$tel,'role'=>$role,'actif'=>$actif]);
}

$pageTitle = 'Modifier ' . $cible['prenom'] . ' ' . $cible['nom'];
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/../includes/header.php';
?>
<section class="mx-auto max-w-2xl px-4 py-10 sm:px-6">
  <a href="<?= url('/dashboard/') ?>" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour au tableau de bord</a>
  <div class="flex items-center gap-4">
    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-gradient-to-br from-brand to-trust text-xl font-bold text-white"><?= strtoupper(substr($cible['prenom'],0,1)) ?></span>
    <div>
      <h1 class="text-2xl font-extrabold">Modifier l'utilisateur</h1>
      <p class="text-sm text-slate-500">Compte #<?= (int)$cible['id'] ?> · créé le <?= date('d/m/Y', strtotime($cible['cree_le'])) ?></p>
    </div>
  </div>

  <form method="post" class="mt-6 space-y-5">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$cible['id'] ?>">

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Informations</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-sm font-semibold">Prénom</label><input name="prenom" value="<?= e($cible['prenom']) ?>" required class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Nom</label><input name="nom" value="<?= e($cible['nom']) ?>" required class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Email</label><input type="email" name="email" value="<?= e($cible['email']) ?>" required class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Téléphone</label><input name="telephone" value="<?= e($cible['telephone']) ?>" class="<?= $champ ?>"></div>
        <div class="sm:col-span-2"><label class="mb-1.5 block text-sm font-semibold">Ville</label><input name="ville" value="<?= e($cible['ville']) ?>" class="<?= $champ ?>"></div>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Rôle & accès</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Rôle</label>
          <select name="role" class="<?= $champ ?>" <?= $estMoi?'disabled':'' ?>>
            <?php foreach (['acheteur'=>'Acheteur (client)','vendeur'=>'Vendeur','agent'=>'Agent de vérification','notaire'=>'Notaire','admin'=>'Administrateur'] as $k=>$v): ?>
              <option value="<?= $k ?>" <?= $cible['role']===$k?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($estMoi): ?><p class="mt-1 text-xs text-amber-500">Vous ne pouvez pas modifier votre propre rôle.</p><?php endif; ?>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Statut du compte</label>
          <label class="flex items-center gap-2 rounded-xl border border-slate-300 px-3 py-3 text-sm font-semibold dark:border-slate-700 <?= $estMoi?'opacity-60':'' ?>">
            <input type="checkbox" name="actif" value="1" <?= $cible['actif']?'checked':'' ?> <?= $estMoi?'disabled':'' ?> class="h-4 w-4 rounded accent-trust">
            Compte actif (peut se connecter)
          </label>
        </div>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="font-bold">Réinitialiser le mot de passe <span class="font-normal text-slate-400">(facultatif)</span></h2>
      <input name="mot_de_passe" placeholder="Laisser vide pour ne pas changer" class="<?= $champ ?> mt-4">
      <p class="mt-1 text-xs text-slate-400">Communiquez le nouveau mot de passe à l'utilisateur ; il pourra le changer dans son profil.</p>
    </div>

    <div class="flex gap-2">
      <button class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="save" class="h-5 w-5"></i>Enregistrer</button>
      <a href="<?= url('/dashboard/') ?>" class="rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Annuler</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
