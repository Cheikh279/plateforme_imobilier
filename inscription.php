<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Créer un compte';

// Page d'arrivee apres inscription (ex : revenir a la demande de verification)
$next = trim($_REQUEST['next'] ?? '');
if ($next === '' || !str_starts_with($next, BASE_URL . '/')) { $next = '/dashboard/'; }
$suffixe = $next !== '/dashboard/' ? '?next=' . urlencode($next) : '';

if (is_logged_in()) redirect($next);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('erreur','Session expiree.'); redirect('/inscription.php' . $suffixe); }
    $nom    = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $tel    = trim($_POST['telephone'] ?? '');
    $role   = 'acheteur';   // seuls les clients s'inscrivent ; vendeurs/agents/notaires sont crees par l'admin
    $pass   = $_POST['mot_de_passe'] ?? '';
    $errors = [];

    if (mb_strlen($nom) < 2 || mb_strlen($prenom) < 2) $errors[] = 'Nom et prenom requis.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))     $errors[] = 'Email invalide.';
    if (strlen($pass) < 6)                              $errors[] = 'Mot de passe : 6 caracteres minimum.';

    $chk = db()->prepare('SELECT 1 FROM utilisateurs WHERE email = ?');
    $chk->execute([$email]);
    if ($chk->fetch()) $errors[] = 'Cet email est deja utilise.';

    if ($errors) {
        foreach ($errors as $er) flash('erreur', $er);
        set_old($_POST);
        redirect('/inscription.php' . $suffixe);
    }
    $stmt = db()->prepare('INSERT INTO utilisateurs (nom,prenom,email,telephone,mot_de_passe,role) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$nom,$prenom,$email,$tel,password_hash($pass, PASSWORD_DEFAULT),$role]);
    $_SESSION['user_id'] = (int) db()->lastInsertId();
    notifier((int)$_SESSION['user_id'], 'Bienvenue sur SECURSUUF', 'Votre compte a bien ete cree. Bonne visite !', 'succes');
    flash('succes', 'Compte cree avec succes !');
    redirect($next);
}
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto flex max-w-6xl items-center gap-12 px-4 py-12 sm:px-6">
  <div class="mx-auto w-full max-w-md">
    <h1 class="text-3xl font-extrabold">Créer un compte client</h1>
    <p class="mt-2 text-slate-500">Rejoignez SECURSUUF pour acheter et faire vérifier un terrain.</p>
    <form method="post" class="mt-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="grid grid-cols-2 gap-3">
        <div><label class="mb-1.5 block text-sm font-semibold">Prénom</label>
          <input name="prenom" value="<?= old('prenom') ?>" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Nom</label>
          <input name="nom" value="<?= old('nom') ?>" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900"></div>
      </div>
      <div><label class="mb-1.5 block text-sm font-semibold">Email</label>
        <input type="email" name="email" value="<?= old('email') ?>" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900"></div>
      <div><label class="mb-1.5 block text-sm font-semibold">Téléphone</label>
        <input name="telephone" value="<?= old('telephone') ?>" placeholder="+221 77 000 00 00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900"></div>
      <div class="flex items-start gap-2 rounded-xl bg-brand-50 p-3 text-xs text-brand-700 dark:bg-brand-600/10 dark:text-brand-200">
        <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
        <span>Vous créez un <b>compte client</b> (achat et vérification de terrains). Pour devenir <b>vendeur</b>, contactez SECURSUUF : le compte vendeur est créé par l'administrateur.</span>
      </div>
      <div><label class="mb-1.5 block text-sm font-semibold">Mot de passe</label>
        <input type="password" name="mot_de_passe" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900" placeholder="6 caracteres minimum"></div>
      <button class="w-full rounded-xl bg-brand py-3 font-semibold text-white hover:bg-brand-700">Créer mon compte</button>
    </form>
    <p class="mt-4 text-center text-sm text-slate-500">Déjà inscrit ? <a href="<?= url('/connexion.php') ?>" class="font-semibold text-brand hover:underline">Se connecter</a></p>
  </div>
  <div class="hidden flex-1 lg:block">
    <div class="overflow-hidden rounded-3xl"><img src="<?= url('/assets/img/illustration-fonciere.svg') ?>" class="h-[620px] w-full object-cover" alt="Lotissement de terrains vérifiés"></div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
