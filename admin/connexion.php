<?php
/**
 * Espace professionnel / back-office SECURSUUF
 * Connexion dédiée : admin, agents, notaires, vendeurs.
 * Les clients (acheteurs) utilisent la connexion publique.
 */
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect(has_role('acheteur') ? '/' : '/dashboard/');
}

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bloc = login_bloque_restant();
    if (!verify_csrf()) {
        $err = 'Session expirée, réessayez.';
    } elseif ($bloc > 0) {
        $err = 'Trop de tentatives. Réessayez dans ' . ceil($bloc / 60) . ' min.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['mot_de_passe'] ?? '';
        $stmt = db()->prepare('SELECT * FROM utilisateurs WHERE email = ? AND actif = 1');
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if ($u && password_verify($pass, $u['mot_de_passe'])) {
            if ($u['role'] === 'acheteur') {
                $err = 'Cet espace est réservé au personnel. Les clients se connectent via la connexion publique.';
            } else {
                login_reset();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $u['id'];
                audit('connexion_backoffice', $email);
                flash('succes', 'Bienvenue, ' . $u['prenom'] . ' !');
                redirect('/dashboard/');
            }
        } else {
            login_echec();
            audit('connexion_echec', $email);
            $err = 'Identifiants incorrects.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr" class="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Espace professionnel · <?= APP_NAME ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config={theme:{extend:{colors:{brand:'#0C2340',accent:'#E11D2A',trust:'#0E7A3C',gold:'#C1913A'},fontFamily:{sans:['Plus Jakarta Sans','system-ui','sans-serif']}}}}</script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><path d='M50 5 L87 19 V49 C87 72 71 88 50 96 C29 88 13 72 13 49 V19 Z' fill='%230C2340'/><path d='M50 12 L82 24 V49 C82 69 68 83 50 90 Z' fill='%23E11D2A'/><path d='M33 55 L45 67 L70 40' stroke='white' stroke-width='9' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>">
<style>body{font-family:'Plus Jakarta Sans',sans-serif}
.bg-grid{background-image:linear-gradient(rgba(255,255,255,.04) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.04) 1px,transparent 1px);background-size:40px 40px}</style>
</head>
<body class="min-h-screen bg-[#081a30] text-slate-100">
<div class="bg-grid flex min-h-screen items-center justify-center px-4 py-10">
  <div class="w-full max-w-md">
    <div class="mb-6 flex flex-col items-center text-center">
      <svg viewBox="0 0 100 100" class="h-16 w-16">
        <path d="M50 5 L87 19 V49 C87 72 71 88 50 96 C29 88 13 72 13 49 V19 Z" fill="#0C2340" stroke="#1e456f" stroke-width="2"/>
        <path d="M50 12 L82 24 V49 C82 69 68 83 50 90 Z" fill="#E11D2A"/>
        <path d="M30 40 L50 24 L70 40" stroke="#fff" stroke-width="6" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M33 55 L45 67 L70 40" stroke="#fff" stroke-width="9" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M20 70 C34 62 66 62 80 70" stroke="#16A34A" stroke-width="7" fill="none" stroke-linecap="round"/>
      </svg>
      <h1 class="mt-4 text-2xl font-extrabold">SECUR<span class="text-accent">SUUF</span></h1>
      <p class="mt-1 flex items-center gap-1.5 text-sm font-semibold text-gold"><span class="inline-block h-1.5 w-1.5 rounded-full bg-gold"></span>Espace professionnel · Back-office</p>
    </div>

    <div class="rounded-2xl border border-white/10 bg-white/5 p-7 backdrop-blur">
      <?php if ($err): ?>
        <div class="mb-4 flex items-center gap-2 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?= e($err) ?>
        </div>
      <?php endif; ?>
      <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <div>
          <label class="mb-1.5 block text-sm font-semibold text-slate-300">Email professionnel</label>
          <input type="email" name="email" required autofocus placeholder="vous@secursuuf.sn"
                 class="w-full rounded-xl border border-white/10 bg-white/5 px-3 py-3 text-sm outline-none placeholder:text-slate-500 focus:border-accent">
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-semibold text-slate-300">Mot de passe</label>
          <input type="password" name="mot_de_passe" required placeholder="••••••••"
                 class="w-full rounded-xl border border-white/10 bg-white/5 px-3 py-3 text-sm outline-none placeholder:text-slate-500 focus:border-accent">
        </div>
        <button class="w-full rounded-xl bg-accent py-3 font-semibold text-white transition hover:bg-red-700">Accéder au back-office</button>
      </form>
      <p class="mt-4 text-center text-xs text-slate-400">Réservé au personnel : administrateurs, agents, notaires, vendeurs.</p>
    </div>

    <div class="mt-5 text-center text-sm text-slate-400">
      <p>Vous êtes un client ? <a href="<?= url('/connexion.php') ?>" class="font-semibold text-slate-200 hover:text-white">Connexion client →</a></p>
      <a href="<?= url('/') ?>" class="mt-2 inline-block text-xs text-slate-500 hover:text-slate-300">← Retour au site</a>
    </div>
  </div>
</div>
</body>
</html>
