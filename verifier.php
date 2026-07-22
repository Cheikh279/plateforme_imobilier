<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Faire vérifier mon terrain';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('erreur','Session expiree.'); redirect('/verifier.php'); }
    // Un compte est obligatoire : sans lui, impossible de suivre le dossier
    // ni de recevoir le rapport final (qui est reserve au titulaire du compte).
    if (!current_user()) {
        flash('alerte', "Créez d'abord votre compte : votre dossier de vérification y sera rattaché et c'est là que vous recevrez le rapport.");
        set_old($_POST);
        redirect('/inscription.php?next=' . urlencode(BASE_URL . '/verifier.php'));
    }

    $nom = trim($_POST['nom'] ?? '');
    $tel = trim($_POST['telephone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    if ($nom === '' || $tel === '') { flash('erreur','Nom et telephone obligatoires.'); set_old($_POST); redirect('/verifier.php'); }

    $ref = generer_reference('VER');
    // S'assurer de l'unicite
    while (db()->query("SELECT 1 FROM verifications WHERE reference='".$ref."'")->fetch()) { $ref = generer_reference('VER'); }

    // --- Analyse IA simulee (score selon la completude du dossier) ---
    $champs = ['num_titre_foncier','num_bail','num_lot','num_parcelle','latitude','longitude'];
    $remplis = 0; foreach ($champs as $c) if (trim($_POST[$c] ?? '') !== '') $remplis++;
    $nbDocs = 0;
    if (!empty($_FILES['documents']['name'][0])) $nbDocs = count(array_filter($_FILES['documents']['name']));
    $score = min(100, 40 + $remplis * 8 + $nbDocs * 6 + random_int(0, 10));

    if ($score >= 80)      { $resultat='en_cours'; $analyse='Dossier complet et coherent. Documents lisibles, aucun doublon evident detecte. Pret pour la mission terrain.'; }
    elseif ($score >= 60)  { $resultat='en_cours'; $analyse='Dossier globalement conforme. Quelques informations pourraient etre completees.'; }
    else                   { $resultat='en_cours'; $analyse='Documents incomplets ou de faible qualite. Des informations complementaires seront probablement demandees.'; }

    // Moyen de paiement des frais de vérification (Mobile Money vers la plateforme)
    $methode = in_array($_POST['methode'] ?? '', ['wave', 'orange_money'], true) ? $_POST['methode'] : 'wave';

    // Le dossier reste « nouveau » sans agent : il ne sera traité qu'après confirmation du paiement.
    $stmt = db()->prepare('INSERT INTO verifications
        (reference,user_id,nom,telephone,email,localisation,latitude,longitude,num_titre_foncier,num_bail,num_lot,num_parcelle,commentaires,etape,statut,resultat,score_ia,analyse_ia,agent_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $ref, current_user()['id'] ?? null, $nom, $tel, $email,
        trim($_POST['localisation'] ?? ''),
        ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null,
        ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null,
        trim($_POST['num_titre_foncier'] ?? ''), trim($_POST['num_bail'] ?? ''),
        trim($_POST['num_lot'] ?? ''), trim($_POST['num_parcelle'] ?? ''),
        trim($_POST['commentaires'] ?? ''),
        1, 'nouveau', $resultat, $score, $analyse, null,
    ]);
    $vid = (int) db()->lastInsertId();

    // Acompte (50 %) des frais de vérification, en attente de confirmation par l'administrateur
    db()->prepare('INSERT INTO paiements (reference,user_id,verification_id,montant,methode,statut,objet) VALUES (?,?,?,?,?,?,?)')
        ->execute([generer_reference('PAY'), current_user()['id'], $vid, VERIF_ACOMPTE, $methode, 'en_attente', 'Acompte 50% - vérification ' . $ref]);

    // Upload eventuel des documents/photos
    @mkdir(UPLOAD_DIR . '/verifications', 0777, true);
    if (!empty($_FILES['documents']['name'][0])) {
        foreach ($_FILES['documents']['tmp_name'] as $i => $tmp) {
            if (!is_uploaded_file($tmp)) continue;
            if (!upload_valide($_FILES['documents']['name'][$i], (int)$_FILES['documents']['size'][$i], ['pdf','jpg','jpeg','png','webp'], 10)) continue;
            $safe = $vid.'_'.nom_fichier_sur($_FILES['documents']['name'][$i]);
            if (@move_uploaded_file($tmp, UPLOAD_DIR.'/verifications/'.$safe)) {
                db()->prepare('INSERT INTO documents (verification_id,type,nom_fichier,url) VALUES (?,?,?,?)')
                   ->execute([$vid,'autre',$_FILES['documents']['name'][$i], UPLOAD_URL.'/verifications/'.$safe]);
            }
        }
    }

    notifier((int)current_user()['id'], 'Dossier créé', "Votre demande $ref est enregistrée. Réglez les frais de vérification pour lancer le traitement.", 'verification', '/suivi.php?ref='.$ref);
    // Prévenir les administrateurs qu'un paiement est à confirmer
    foreach (db()->query("SELECT id FROM utilisateurs WHERE role='admin' AND actif=1")->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
        notifier((int)$adminId, 'Vérification à encaisser', "Nouveau dossier $ref : acompte " . format_prix(VERIF_ACOMPTE) . " (50%) à confirmer (" . ($methode === 'wave' ? 'Wave' : 'Orange Money') . ").", 'paiement', '/dashboard/agent.php');
    }
    audit('demande_verification', $ref . ' (' . $methode . ')');

    flash('succes', "Dossier $ref créé. Réglez les frais de vérification pour lancer le traitement.");
    redirect('/verifier.php?paye=' . $ref . '&via=' . $methode);
}

$u = current_user();

/* ---------- Écran de paiement des frais de vérification (Mobile Money) ---------- */
$payeRef = trim($_GET['paye'] ?? '');
if ($payeRef !== '' && $u) {
    $q = db()->prepare("SELECT v.*, p.methode, p.montant, p.reference pay_ref, p.statut pay_statut, p.objet
                        FROM verifications v
                        LEFT JOIN paiements p ON p.id = (SELECT id FROM paiements WHERE verification_id=v.id ORDER BY id DESC LIMIT 1)
                        WHERE v.reference=? AND v.user_id=?");
    $q->execute([$payeRef, $u['id']]);
    $vp = $q->fetch();
    if ($vp) {
        // Le client peut choisir/changer sa méthode ici ; on prend le paramètre s'il est fourni.
        $via     = in_array($_GET['via'] ?? '', ['wave','orange_money'], true) ? $_GET['via'] : ($vp['methode'] ?: 'wave');
        $paye    = ($vp['pay_statut'] ?? '') === 'reussi';
        // On mémorise le choix sur le paiement en attente (l'admin verra le bon numéro attendu)
        if (!$paye && $via !== $vp['methode'] && !empty($vp['pay_ref'])) {
            db()->prepare("UPDATE paiements SET methode=? WHERE reference=? AND statut='en_attente'")->execute([$via, $vp['pay_ref']]);
        }
        $estWave = $via === 'wave';
        $mLabel  = $estWave ? 'Wave' : 'Orange Money';
        $mCol    = $estWave ? '#1DC8FF' : '#FF7900';
        // Le paiement va DIRECTEMENT à l'administrateur : c'est son propre numéro qui s'affiche
        $adminRecu = db()->query("SELECT prenom, nom, telephone FROM utilisateurs WHERE role='admin' AND actif=1 AND telephone<>'' ORDER BY id LIMIT 1")->fetch();
        $numero  = $adminRecu['telephone'] ?? ($estWave ? VERIF_WAVE_NUM : VERIF_OM_NUM);
        $nomAdmin = $adminRecu ? trim($adminRecu['prenom'] . ' ' . $adminRecu['nom']) : 'SECURSUUF';
        $estSolde0 = str_starts_with((string)($vp['objet'] ?? ''), 'Solde');
        require __DIR__ . '/includes/header.php';
        ?>
        <section class="mx-auto max-w-lg px-4 py-12 sm:px-6">
          <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-card dark:border-slate-800 dark:bg-slate-900">
            <?php if ($paye): ?>
              <div class="flex flex-col items-center text-center">
                <span class="grid h-16 w-16 place-items-center rounded-full bg-trust-100 text-trust-600"><i data-lucide="check-circle" class="h-8 w-8"></i></span>
                <h1 class="mt-4 text-2xl font-extrabold">Paiement confirmé</h1>
                <p class="mt-2 text-sm text-slate-500">Vos frais de vérification ont été reçus. Votre dossier <b><?= e($payeRef) ?></b> est en cours de traitement.</p>
              </div>
            <?php else: ?>
              <div class="flex flex-col items-center text-center">
                <span class="grid h-16 w-16 place-items-center rounded-full bg-amber-100 text-amber-600"><i data-lucide="smartphone" class="h-8 w-8"></i></span>
                <h1 class="mt-4 text-2xl font-extrabold"><?= $estSolde0 ? 'Réglez le solde (50 %)' : 'Réglez l\'acompte (50 %)' ?></h1>
                <p class="mt-2 text-sm text-slate-500">Choisissez votre opérateur, puis envoyez le montant <b>directement au numéro de l'administrateur</b>. Le <?= $estSolde0 ? 'dossier sera clôturé' : 'traitement démarre' ?> dès qu'il confirme la réception.</p>
              </div>

              <!-- Choix de l'opérateur : Wave ou Orange Money -->
              <div class="mt-5 grid grid-cols-2 gap-2">
                <?php foreach (['wave'=>['Wave','#1DC8FF','💙'],'orange_money'=>['Orange Money','#FF7900','🟠']] as $k=>[$lbl,$col,$emo]): $actif = $via === $k; ?>
                  <a href="<?= url('/verifier.php?paye='.urlencode($payeRef).'&via='.$k) ?>"
                     class="flex items-center justify-center gap-2 rounded-xl border-2 p-3 text-sm font-semibold transition <?= $actif ? 'text-white' : 'border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800' ?>"
                     style="<?= $actif ? 'background:'.$col.';border-color:'.$col : '' ?>">
                    <span class="text-lg"><?= $emo ?></span><?= $lbl ?>
                    <?php if ($actif): ?><i data-lucide="check" class="h-4 w-4"></i><?php endif; ?>
                  </a>
                <?php endforeach; ?>
              </div>

              <div class="mt-4 rounded-2xl border-2 border-dashed p-5 text-center" style="border-color:<?= $mCol ?>66;background:<?= $mCol ?>11">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Numéro <?= e($mLabel) ?> de l'administrateur</p>
                <p class="mt-1 text-2xl font-extrabold" style="color:<?= $mCol ?>"><?= e($numero) ?></p>
                <p class="mt-1 text-xs text-slate-500"><?= e($nomAdmin) ?> · SECURSUUF</p>
              </div>

              <?php $estSolde = $estSolde0; ?>
              <div class="mt-4 space-y-2 rounded-2xl bg-slate-50 p-4 text-sm dark:bg-slate-950">
                <div class="flex justify-between"><span class="text-slate-500"><?= $estSolde ? 'Solde à envoyer (50%)' : 'Acompte à envoyer (50%)' ?></span><span class="font-extrabold text-brand"><?= format_prix($vp['montant'] ?: VERIF_ACOMPTE) ?></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Dossier</span><span class="font-mono font-semibold"><?= e($payeRef) ?></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Terrain</span><span class="font-semibold"><?= e($vp['localisation'] ?: '—') ?></span></div>
                <?php if (!$estSolde): ?><div class="flex justify-between border-t border-slate-200 pt-2 text-xs dark:border-slate-800"><span class="text-slate-400">Solde restant (50%) après finalisation</span><span class="font-semibold text-slate-500"><?= format_prix(VERIF_SOLDE) ?></span></div><?php endif; ?>
              </div>

              <div class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-amber-700 dark:bg-amber-900/20">
                <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
                <span>Indiquez la référence <b><?= e($payeRef) ?></b> dans le motif du transfert. Statut : <b>en attente de confirmation</b> — vous serez notifié dès validation.</span>
              </div>
            <?php endif; ?>

            <div class="mt-6 flex flex-col gap-2 sm:flex-row">
              <a href="<?= url('/suivi.php?ref='.urlencode($payeRef)) ?>" class="flex flex-1 items-center justify-center gap-2 rounded-xl bg-brand py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="route" class="h-5 w-5"></i>Suivre mon dossier</a>
              <a href="<?= url('/dashboard/verifications.php') ?>" class="flex flex-1 items-center justify-center gap-2 rounded-xl border border-slate-300 py-3 font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Mes vérifications</a>
            </div>
          </div>
        </section>
        <?php
        require __DIR__ . '/includes/footer.php';
        return;
    }
}

require __DIR__ . '/includes/header.php';
?>
<!-- Hero -->
<section class="border-b border-slate-200 bg-gradient-to-br from-trust-50 to-white dark:border-slate-800 dark:from-trust-600/10 dark:to-slate-950">
  <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
    <div class="max-w-3xl">
      <span class="inline-flex items-center gap-2 rounded-full bg-trust px-3 py-1 text-sm font-semibold text-white"><i data-lucide="shield-check" class="h-4 w-4"></i>Vérification foncière</span>
      <h1 class="mt-4 text-4xl font-extrabold sm:text-5xl">Faire vérifier mon terrain</h1>
      <p class="mt-4 text-lg text-slate-600 dark:text-slate-300">Votre terrain a été acheté ici ou ailleurs ? Vérifiez sa conformité, détectez les ventes multiples et les faux documents grâce à notre processus mêlant <b>intelligence artificielle</b> et <b>agents de terrain</b>.</p>

      <!-- Repères rapides + accès direct au formulaire -->
      <div class="mt-6 flex flex-wrap items-center gap-3">
        <a href="#verifForm" class="flex items-center gap-2 rounded-xl bg-trust px-6 py-3 text-sm font-semibold text-white hover:bg-trust-700">
          <i data-lucide="<?= $u ? 'file-plus' : 'user-plus' ?>" class="h-4 w-4"></i><?= $u ? 'Démarrer ma demande' : 'Créer mon compte pour commencer' ?>
        </a>
        <a href="<?= url('/demo.php?scenario=verification') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900">
          <i data-lucide="play-circle" class="h-4 w-4 text-brand"></i>Voir l'animation du parcours
        </a>
      </div>
      <div class="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
        <span class="flex items-center gap-1.5"><i data-lucide="check-circle" class="h-4 w-4 text-trust-600"></i>3 étapes à remplir</span>
        <span class="flex items-center gap-1.5"><i data-lucide="lock" class="h-4 w-4 text-trust-600"></i>Documents confidentiels</span>
        <span class="flex items-center gap-1.5"><i data-lucide="file-check" class="h-4 w-4 text-trust-600"></i>Rapport PDF signé</span>
      </div>
    </div>
  </div>
</section>

<!-- Deux colonnes : le déroulé des 5 étapes à gauche, l'action à droite -->
<section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:grid lg:grid-cols-2 lg:items-stretch lg:gap-8">

  <!-- Colonne gauche : les 5 étapes, empilées verticalement -->
  <aside id="processus" class="mb-8 scroll-mt-24 lg:mb-0">
    <div class="flex h-full flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 sm:p-8">
    <h2 class="text-2xl font-extrabold">Comment ça marche ?</h2>
    <p class="mt-1 text-sm text-slate-500">Vous êtes notifié à chaque étape.</p>
    <ol class="relative mt-6 flex flex-1 flex-col justify-between gap-4 border-l-2 border-dashed border-slate-200 pl-6 dark:border-slate-700">
      <?php foreach (verif_etapes() as $n=>[$icon,$titre,$desc]): ?>
        <li class="relative rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
          <span class="absolute -left-[35px] top-4 grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-brand to-trust text-sm font-bold text-white ring-4 ring-white dark:ring-slate-950"><?= $n ?></span>
          <p class="flex items-center gap-2 font-bold"><i data-lucide="<?= $icon ?>" class="h-4 w-4 text-brand"></i><?= $titre ?></p>
          <p class="mt-1 text-sm text-slate-500"><?= $desc ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
    </div>
  </aside>

  <!-- Colonne droite : création de compte (visiteur) ou formulaire (client connecté) -->
  <div id="verifForm" class="flex h-full flex-col scroll-mt-24">
  <?php if (!$u): ?>
  <!-- Compte obligatoire : on explique clairement pourquoi, et on ne montre pas le formulaire -->
  <div class="flex h-full flex-col rounded-3xl border-2 border-brand/30 bg-brand-50 p-6 shadow-card dark:border-brand/40 dark:bg-brand-600/10 sm:p-8">
    <div class="flex flex-1 flex-col items-center justify-center text-center">
      <span class="grid h-14 w-14 place-items-center rounded-2xl bg-brand text-white"><i data-lucide="user-plus" class="h-7 w-7"></i></span>
      <h2 class="mt-4 text-xl font-extrabold sm:text-2xl">Créez d'abord votre compte</h2>
      <p class="mt-2 max-w-xl text-sm text-slate-600 dark:text-slate-300">
        Pour faire vérifier un terrain, <b>un compte est obligatoire</b>. C'est lui qui garantit que
        vos documents et votre rapport restent strictement confidentiels et accessibles à vous seul.
      </p>

      <ul class="mt-5 grid w-full max-w-xl gap-2 text-left text-sm sm:grid-cols-2">
        <?php foreach ([
            ['folder-lock', 'Vos documents sont rattachés à votre compte, protégés'],
            ['route', 'Vous suivez l\'avancement de votre dossier étape par étape'],
            ['bell', 'Vous êtes notifié à chaque avancée du vérificateur'],
            ['file-down', 'Vous téléchargez le rapport final signé'],
        ] as [$ic, $txt]): ?>
          <li class="flex items-start gap-2 rounded-xl bg-white p-3 dark:bg-slate-900">
            <i data-lucide="<?= $ic ?>" class="mt-0.5 h-4 w-4 shrink-0 text-trust-600"></i>
            <span class="text-slate-600 dark:text-slate-300"><?= $txt ?></span>
          </li>
        <?php endforeach; ?>
      </ul>

      <div class="mt-6 flex flex-wrap justify-center gap-3">
        <a href="<?= url('/inscription.php?next=' . urlencode(BASE_URL . '/verifier.php')) ?>" class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 text-sm font-semibold text-white hover:bg-brand-700">
          <i data-lucide="user-plus" class="h-4 w-4"></i>Créer mon compte
        </a>
        <a href="<?= url('/connexion.php?next=' . urlencode(BASE_URL . '/verifier.php')) ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-semibold hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-900">
          <i data-lucide="log-in" class="h-4 w-4"></i>J'ai déjà un compte
        </a>
      </div>
      <p class="mt-4 text-xs text-slate-500">La création de compte est gratuite et prend moins d'une minute.</p>
    </div>
  </div>
  </div><!-- /colonne droite -->
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
<?php return; ?>
  <?php endif; ?>
  <?php /* Passé ce point, l'utilisateur est forcément connecté (la branche visiteur s'arrête plus haut) */ ?>
  <div class="flex h-full flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 sm:p-8">
    <!-- Rappel de rattachement, intégré à la carte pour garder les deux colonnes alignées -->
    <div class="mb-6 flex items-center gap-3 rounded-2xl border border-trust/20 bg-trust-50 p-3 dark:border-trust/30 dark:bg-trust-600/10">
      <i data-lucide="check-circle" class="h-5 w-5 shrink-0 text-trust-600"></i>
      <p class="text-sm"><b><?= e($u['prenom']) ?></b>, ce dossier sera rattaché à votre compte. Suivez-le dans <a href="<?= url('/dashboard/') ?>" class="font-semibold text-brand hover:underline">votre tableau de bord</a>.</p>
    </div>
    <div class="mb-6 flex items-center justify-between">
      <?php $stepLabels = ['Coordonnées','Terrain','Documents','Paiement']; foreach ($stepLabels as $i=>$lbl): $n=$i+1; ?>
        <div class="flex flex-1 items-center gap-2">
          <span data-dot="<?= $n ?>" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold <?= $n===1?'bg-brand text-white':'bg-slate-200 text-slate-400 dark:bg-slate-800' ?>"><?= $n ?></span>
          <span class="hidden text-sm font-semibold sm:block"><?= $lbl ?></span>
          <?php if ($n < count($stepLabels)): ?><span class="h-0.5 flex-1 bg-slate-200 dark:bg-slate-700"></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>

      <!-- Etape 1 -->
      <div data-step="1">
        <h3 class="text-lg font-bold">1. Vos coordonnées</h3>
        <p class="mt-1 text-sm text-slate-500">Reprises de votre compte. Corrigez-les si l'agent doit vous joindre autrement.</p>
        <div class="mt-4 space-y-4">
          <div><label class="mb-1.5 block text-sm font-semibold">Nom complet *</label>
            <input name="nom" value="<?= old('nom', $u ? trim($u['prenom'].' '.$u['nom']) : '') ?>" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="mb-1.5 block text-sm font-semibold">Téléphone *</label>
              <input name="telephone" value="<?= old('telephone', $u['telephone']??'') ?>" required placeholder="+221 77 000 00 00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
            <div><label class="mb-1.5 block text-sm font-semibold">Email</label>
              <input type="email" name="email" value="<?= old('email', $u['email']??'') ?>" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
          </div>
        </div>
        <div class="mt-6 flex justify-end"><button type="button" onclick="goStep(2)" class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700">Continuer<i data-lucide="arrow-right" class="h-4 w-4"></i></button></div>
      </div>

      <!-- Etape 2 -->
      <div data-step="2" class="hidden">
        <h3 class="text-lg font-bold">2. Votre terrain</h3>
        <p class="mt-1 text-sm text-slate-500">Où se trouve-t-il, et quelles références possédez-vous ?</p>
        <div class="mt-4 space-y-4">
          <div><label class="mb-1.5 block text-sm font-semibold">Où se trouve le terrain ?</label>
            <input name="localisation" value="<?= old('localisation') ?>" placeholder="Quartier, commune, région" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
            <p class="mt-1 text-xs text-slate-400">Exemple : Keur Massar, Dakar</p></div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="mb-1.5 block text-sm font-semibold">Latitude GPS</label>
              <input name="latitude" value="<?= old('latitude') ?>" placeholder="14.7439" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
            <div><label class="mb-1.5 block text-sm font-semibold">Longitude GPS</label>
              <input name="longitude" value="<?= old('longitude') ?>" placeholder="-17.5170" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
          </div>
          <div class="flex items-start gap-2 rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-950 dark:text-slate-300">
            <i data-lucide="info" class="h-4 w-4 shrink-0 text-brand"></i>
            <span>Renseignez <b>uniquement les références que vous possédez</b> — une seule suffit pour démarrer. Plus vous en donnez, plus l'analyse est précise.</span>
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="mb-1.5 block text-sm font-semibold">N° Titre foncier</label>
              <input name="num_titre_foncier" value="<?= old('num_titre_foncier') ?>" placeholder="TF 12458/DK" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
            <div><label class="mb-1.5 block text-sm font-semibold">N° Bail</label>
              <input name="num_bail" value="<?= old('num_bail') ?>" placeholder="BAIL 2201" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
            <div><label class="mb-1.5 block text-sm font-semibold">N° Lot</label>
              <input name="num_lot" value="<?= old('num_lot') ?>" placeholder="LOT-45" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
            <div><label class="mb-1.5 block text-sm font-semibold">N° Parcelle</label>
              <input name="num_parcelle" value="<?= old('num_parcelle') ?>" placeholder="P-112" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"></div>
          </div>
        </div>
        <div class="mt-6 flex justify-between">
          <button type="button" onclick="goStep(1)" class="flex items-center gap-2 rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour</button>
          <button type="button" onclick="goStep(3)" class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700">Continuer<i data-lucide="arrow-right" class="h-4 w-4"></i></button>
        </div>
      </div>

      <!-- Etape 3 -->
      <div data-step="3" class="hidden">
        <h3 class="text-lg font-bold">3. Vos documents</h3>
        <p class="mt-1 text-sm text-slate-500">Ce sont eux que l'agent vérifiera. Ils restent confidentiels.</p>
        <div class="mt-4 space-y-4">
          <div>
            <label class="mb-1.5 block text-sm font-semibold">Vos documents (titre foncier, bail, plan, photos…)</label>
            <div class="grid grid-cols-2 gap-2">
              <!-- Importer un fichier depuis l'appareil -->
              <button type="button" onclick="docImport.click()" class="flex flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-6 text-center hover:border-brand dark:border-slate-700 dark:bg-slate-950">
                <i data-lucide="upload-cloud" class="h-7 w-7 text-brand"></i>
                <span class="text-sm font-semibold">Importer un fichier</span>
                <span class="text-[11px] text-slate-400">PDF, JPG, PNG</span>
              </button>
              <!-- Prendre une photo directement (appareil photo sur mobile) -->
              <button type="button" onclick="docCam.click()" class="flex flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 py-6 text-center hover:border-trust dark:border-slate-700 dark:bg-slate-950">
                <i data-lucide="camera" class="h-7 w-7 text-trust"></i>
                <span class="text-sm font-semibold">Prendre une photo</span>
                <span class="text-[11px] text-slate-400">Titre, plan, terrain…</span>
              </button>
            </div>
            <!-- Entrées réelles : import (multiple) + appareil photo. Tout est cumulé dans #docFiles -->
            <input id="docImport" type="file" accept=".pdf,image/*" multiple class="hidden" onchange="ajouterDocs(this)">
            <input id="docCam" type="file" accept="image/*" capture="environment" class="hidden" onchange="ajouterDocs(this)">
            <input id="docFiles" type="file" name="documents[]" multiple class="hidden">

            <!-- Aperçus des documents ajoutés -->
            <div id="docApercus" class="mt-3 hidden grid-cols-3 gap-2 sm:grid-cols-4"></div>
            <p id="docVide" class="mt-2 text-xs text-slate-400">Aucun document ajouté pour l'instant. Vous pouvez en ajouter plusieurs.</p>
          </div>
          <div><label class="mb-1.5 block text-sm font-semibold">Commentaires</label>
            <textarea name="commentaires" rows="4" placeholder="Précisez votre demande, vos doutes, l'historique du terrain..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950"><?= old('commentaires') ?></textarea></div>
          <div class="flex items-start gap-2 rounded-xl bg-brand-50 p-3 text-xs text-brand-700 dark:bg-brand-600/10 dark:text-brand-200">
            <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
            <span>Un dossier numéroté est créé. Le traitement (analyse + agent) démarre après le règlement des frais de vérification.</span>
          </div>
        </div>
        <div class="mt-6 flex justify-between">
          <button type="button" onclick="goStep(2)" class="flex items-center gap-2 rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour</button>
          <button type="button" onclick="goStep(4)" class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700">Continuer<i data-lucide="arrow-right" class="h-4 w-4"></i></button>
        </div>
      </div>

      <!-- Etape 4 : paiement des frais de vérification -->
      <div data-step="4" class="hidden">
        <h3 class="text-lg font-bold">4. Paiement des frais de vérification</h3>
        <p class="mt-1 text-sm text-slate-500">Le règlement se fait en <b>deux fois</b> : 50 % maintenant pour lancer le dossier, 50 % après la finalisation.</p>

        <div class="mt-4 space-y-2 rounded-2xl bg-slate-50 p-4 dark:bg-slate-950">
          <div class="flex items-center justify-between text-sm"><span class="text-slate-500">Frais total de vérification</span>
            <span class="font-bold"><?= format_prix(VERIF_FRAIS) ?></span></div>
          <div class="flex items-center justify-between border-t border-slate-200 pt-2 dark:border-slate-800">
            <span class="text-sm font-semibold text-brand">À payer maintenant — acompte 50 %</span>
            <span class="text-2xl font-extrabold text-brand"><?= format_prix(VERIF_ACOMPTE) ?></span></div>
          <div class="flex items-center justify-between text-xs text-slate-400"><span>Solde 50 % après la finalisation du dossier</span>
            <span class="font-semibold"><?= format_prix(VERIF_SOLDE) ?></span></div>
        </div>

        <div class="mt-4 space-y-2">
          <?php foreach (['wave'=>['Wave','#1DC8FF','💙'],'orange_money'=>['Orange Money','#FF7900','🟠']] as $k=>[$label,$color,$emo]): ?>
            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-300 p-3.5 transition has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
              <input type="radio" name="methode" value="<?= $k ?>" <?= $k==='wave'?'checked':'' ?> class="accent-brand">
              <span class="grid h-9 w-9 place-items-center rounded-lg text-lg" style="background:<?= $color ?>22"><?= $emo ?></span>
              <span class="font-semibold"><?= $label ?></span>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-amber-700 dark:bg-amber-900/20">
          <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
          <span>À l'étape suivante, vous obtiendrez le <b>numéro Mobile Money de SECURSUUF</b> pour envoyer l'acompte. Le traitement démarre <b>dès confirmation du paiement</b>. Le solde de <?= format_prix(VERIF_SOLDE) ?> sera à régler <b>après la finalisation</b>.</span>
        </div>

        <div class="mt-6 flex justify-between">
          <button type="button" onclick="goStep(3)" class="flex items-center gap-2 rounded-xl border border-slate-300 px-6 py-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour</button>
          <button type="submit" class="flex items-center gap-2 rounded-xl bg-trust px-6 py-3 font-semibold text-white hover:bg-trust-700"><i data-lucide="smartphone" class="h-5 w-5"></i>Payer l'acompte (50 %) et envoyer</button>
        </div>
      </div>
    </form>
  </div>
  </div><!-- /colonne droite -->
</section>

<script>
// Gestion des documents : import de fichiers OU photo directe, cumulés + aperçus.
(function () {
  var docs = [];                                  // File[] accumulés
  var imp = document.getElementById('docImport');
  var cam = document.getElementById('docCam');
  var champ = document.getElementById('docFiles'); // envoyé au serveur (documents[])
  var grille = document.getElementById('docApercus');
  var vide = document.getElementById('docVide');
  if (!champ) return;

  window.ajouterDocs = function (input) {
    Array.prototype.forEach.call(input.files, function (f) { docs.push(f); });
    input.value = '';                              // permet de re-sélectionner le même fichier / reprendre une photo
    sync();
  };

  function sync() {
    // Reconstruit le FileList réellement soumis
    var dt = new DataTransfer();
    docs.forEach(function (f) { dt.items.add(f); });
    champ.files = dt.files;
    render();
  }

  function render() {
    grille.innerHTML = '';
    vide.classList.toggle('hidden', docs.length > 0);
    grille.classList.toggle('hidden', docs.length === 0);
    grille.classList.toggle('grid', docs.length > 0);
    docs.forEach(function (f, idx) {
      var isImg = f.type.indexOf('image/') === 0;
      var cell = document.createElement('div');
      cell.className = 'relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-950';
      var inner = isImg
        ? '<img src="' + URL.createObjectURL(f) + '" class="h-20 w-full object-cover">'
        : '<div class="flex h-20 flex-col items-center justify-center gap-1 p-1 text-center"><i data-lucide="file-text" class="h-6 w-6 text-red-500"></i><span class="line-clamp-2 text-[10px] text-slate-500">' + f.name + '</span></div>';
      cell.innerHTML = inner +
        '<button type="button" data-rm="' + idx + '" class="absolute right-1 top-1 grid h-5 w-5 place-items-center rounded-full bg-black/60 text-white hover:bg-red-600"><i data-lucide="x" class="h-3 w-3"></i></button>' +
        '<span class="absolute bottom-0 left-0 right-0 truncate bg-black/50 px-1 py-0.5 text-[9px] text-white">' + f.name + '</span>';
      grille.appendChild(cell);
    });
    grille.querySelectorAll('[data-rm]').forEach(function (b) {
      b.addEventListener('click', function () { docs.splice(+b.getAttribute('data-rm'), 1); sync(); });
    });
    if (window.lucide) lucide.createIcons();
  }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
