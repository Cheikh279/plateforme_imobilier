<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Connexion';

if (is_logged_in()) redirect('/dashboard/');

// Annuler une 2FA en cours
if (isset($_GET['annuler'])) { unset($_SESSION['otp'], $_SESSION['otp_next']); redirect('/connexion.php'); }

$otpPending = isset($_SESSION['otp']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('erreur','Session expirée, réessayez.'); redirect('/connexion.php'); }

    /* ---- Étape 2 : vérification du code 2FA ---- */
    if (isset($_POST['otp_code'])) {
        $uid = otp_verifier(trim($_POST['otp_code']));
        if ($uid) {
            $usr = db()->prepare('SELECT prenom FROM utilisateurs WHERE id=?'); $usr->execute([$uid]); $usr = $usr->fetch();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $uid;
            $next = $_SESSION['otp_next'] ?? '/dashboard/';
            unset($_SESSION['otp_next']);
            audit('connexion_2fa');
            flash('succes', 'Bienvenue, ' . ($usr['prenom'] ?? '') . ' ! (2FA validée)');
            redirect($next);
        }
        flash('erreur', 'Code de vérification incorrect ou expiré.');
        redirect('/connexion.php');
    }

    /* ---- Étape 1 : email + mot de passe (avec anti force-brute) ---- */
    $bloc = login_bloque_restant();
    if ($bloc > 0) {
        flash('erreur', 'Trop de tentatives. Réessayez dans ' . ceil($bloc / 60) . ' min.');
        redirect('/connexion.php');
    }

    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['mot_de_passe'] ?? '';
    $stmt = db()->prepare('SELECT * FROM utilisateurs WHERE email = ? AND actif = 1');
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if ($u && password_verify($pass, $u['mot_de_passe'])) {
        login_reset();
        $next = $_GET['next'] ?? '/dashboard/';
        if (!empty($u['deux_fa'])) {
            // Double authentification : on génère un code à usage unique
            $code = otp_generer((int) $u['id']);
            $_SESSION['otp_next'] = $next;
            audit('2fa_demande', $email);
            // En production : envoi par SMS/email. En démo, le code est affiché.
            flash('info', 'Un code de vérification a été envoyé (SMS/email). Code de démonstration : ' . $code);
            redirect('/connexion.php');
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $u['id'];
        audit('connexion', $email);
        flash('succes', 'Bienvenue, ' . $u['prenom'] . ' !');
        redirect($next);
    }

    login_echec();
    audit('connexion_echec', $email);
    $restant = max(0, LOGIN_MAX_ESSAIS - ($_SESSION['login_fails']['count'] ?? 0));
    flash('erreur', 'Email ou mot de passe incorrect.' . ($restant > 0 && $restant <= 3 ? ' ' . $restant . ' tentative(s) restante(s).' : ''));
    set_old($_POST);
    redirect('/connexion.php');
}
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto flex max-w-6xl items-center gap-12 px-4 py-12 sm:px-6">
  <div class="hidden flex-1 lg:block">
    <div class="overflow-hidden rounded-3xl">
      <img src="<?= url('/assets/img/illustration-fonciere.svg') ?>" class="h-[560px] w-full object-cover" alt="Lotissement de terrains vérifiés">
    </div>
  </div>
  <div class="mx-auto w-full max-w-md">

    <?php if ($otpPending): ?>
      <!-- ÉTAPE 2FA : saisie du code -->
      <div class="mb-4 flex items-center gap-2 text-trust-600"><i data-lucide="shield-check" class="h-6 w-6"></i><span class="font-semibold">Double authentification</span></div>
      <h1 class="text-3xl font-extrabold">Vérification</h1>
      <p class="mt-2 text-slate-500">Saisissez le code à 6 chiffres qui vous a été envoyé.</p>
      <form method="post" class="mt-6 space-y-4">
        <?= csrf_field() ?>
        <input name="otp_code" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autofocus
               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-4 text-center text-2xl font-bold tracking-[0.4em] outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-900" placeholder="••••••">
        <button class="w-full rounded-xl bg-trust py-3 font-semibold text-white hover:bg-trust-700">Valider le code</button>
      </form>
      <p class="mt-4 text-center text-sm text-slate-500"><a href="<?= url('/connexion.php?annuler=1') ?>" class="font-semibold text-brand hover:underline">← Revenir à la connexion</a></p>

    <?php else: ?>
      <!-- ÉTAPE 1 : identifiants -->
      <h1 class="text-3xl font-extrabold">Connexion</h1>
      <p class="mt-2 text-slate-500">Accédez à votre espace SECURSUUF.</p>

      <form method="post" class="mt-6 space-y-4">
        <?= csrf_field() ?>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Email</label>
          <div class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 focus-within:border-brand dark:border-slate-700 dark:bg-slate-900">
            <i data-lucide="mail" class="h-5 w-5 text-slate-400"></i>
            <input type="email" name="email" value="<?= old('email') ?>" required class="w-full bg-transparent py-3 text-sm outline-none" placeholder="vous@exemple.sn">
          </div>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold">Mot de passe</label>
          <div class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 focus-within:border-brand dark:border-slate-700 dark:bg-slate-900">
            <i data-lucide="lock" class="h-5 w-5 text-slate-400"></i>
            <input type="password" name="mot_de_passe" required class="w-full bg-transparent py-3 text-sm outline-none" placeholder="••••••••">
          </div>
        </div>
        <button class="w-full rounded-xl bg-brand py-3 font-semibold text-white hover:bg-brand-700">Se connecter</button>
      </form>
      <p class="mt-4 text-center text-sm text-slate-500">Pas encore de compte ? <a href="<?= url('/inscription.php') ?>" class="font-semibold text-brand hover:underline">Créer un compte</a></p>
      <div class="mt-6 border-t border-slate-200 pt-4 text-center dark:border-slate-800">
        <a href="<?= url('/admin/connexion.php') ?>" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-brand"><i data-lucide="lock" class="h-3.5 w-3.5"></i>Espace professionnel (personnel)</a>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
