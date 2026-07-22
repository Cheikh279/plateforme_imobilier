<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pageTitle = 'Réservation & paiement';
$u = current_user();

$methodes = [
    'wave'=>['Wave','#1DC8FF','💙'],'orange_money'=>['Orange Money','#FF7900','🟠'],
    'free_money'=>['Free Money','#E4002B','🔴'],'visa'=>['Visa','#1A1F71','💳'],'mastercard'=>['Mastercard','#EB001B','💳'],
];
$mobileMoney = ['wave','orange_money','free_money'];

/* ---------- Ecran de confirmation (paiement mobile money au vendeur) ---------- */
$confirmeId = (int) ($_GET['confirme'] ?? 0);
if ($confirmeId) {
    $q = db()->prepare("SELECT v.*, t.titre, u.prenom v_prenom, u.nom v_nom, u.telephone v_tel,
                        (SELECT methode FROM paiements p WHERE p.vente_id=v.id ORDER BY p.id DESC LIMIT 1) methode
                        FROM ventes v JOIN terrains t ON t.id=v.terrain_id LEFT JOIN utilisateurs u ON u.id=v.vendeur_id
                        WHERE v.id=? AND v.acheteur_id=?");
    $q->execute([$confirmeId, $u['id']]);
    $v = $q->fetch();
    if (!$v) { redirect('/dashboard/'); }
    [$mLabel] = $methodes[$v['methode']] ?? ['Mobile Money'];
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="mx-auto max-w-lg px-4 py-12 sm:px-6">
      <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-card dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col items-center text-center">
          <span class="grid h-16 w-16 place-items-center rounded-full bg-amber-100 text-amber-600"><i data-lucide="clock" class="h-8 w-8"></i></span>
          <h1 class="mt-4 text-2xl font-extrabold">Réservation enregistrée</h1>
          <p class="mt-2 text-sm text-slate-500">Pour finaliser, envoyez l'acompte au vendeur via <b><?= e($mLabel) ?></b>. La réservation sera <b>validée par le vendeur</b> dès réception.</p>
        </div>

        <div class="mt-6 rounded-2xl border-2 border-dashed border-brand/40 bg-brand-50 p-5 text-center dark:bg-brand-600/10">
          <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Numéro <?= e($mLabel) ?> du vendeur</p>
          <p class="mt-1 text-2xl font-extrabold text-brand"><?= e($v['v_tel'] ?: 'Non renseigné') ?></p>
          <p class="mt-1 text-sm text-slate-500"><?= e(trim(($v['v_prenom']??'').' '.($v['v_nom']??''))) ?></p>
        </div>

        <div class="mt-4 space-y-2 rounded-2xl bg-slate-50 p-4 text-sm dark:bg-slate-950">
          <div class="flex justify-between"><span class="text-slate-500">Montant à envoyer</span><span class="font-bold text-brand"><?= format_prix($v['acompte']) ?></span></div>
          <div class="flex justify-between"><span class="text-slate-500">Terrain</span><span class="font-semibold"><?= e($v['titre']) ?></span></div>
          <div class="flex justify-between"><span class="text-slate-500">Référence</span><span class="font-mono font-semibold"><?= e($v['reference']) ?></span></div>
        </div>

        <div class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-amber-700 dark:bg-amber-900/20">
          <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
          <span>Statut : <b>en attente de confirmation du vendeur</b>. Vous serez notifié dès qu'il aura confirmé la réception. Indiquez la référence <?= e($v['reference']) ?> dans le motif du transfert.</span>
        </div>

        <a href="<?= url('/dashboard/') ?>" class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-brand py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="layout-dashboard" class="h-5 w-5"></i>Suivre dans mon tableau de bord</a>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ---------- Selection du terrain ---------- */
$terrainId = (int) ($_GET['terrain'] ?? 0);
$t = null;
if ($terrainId) {
    $s = db()->prepare("SELECT t.*, u.prenom v_prenom, u.nom v_nom, u.telephone v_tel FROM terrains t LEFT JOIN utilisateurs u ON u.id=t.vendeur_id WHERE t.id=? AND t.valide=1");
    $s->execute([$terrainId]); $t = $s->fetch();
}
$acompte = $t ? (int) round($t['prix'] * 0.20) : 25000;
$objet   = $t ? 'Acompte (20%) — ' . $t['titre'] : 'Frais de vérification foncière';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $methode = in_array($_POST['methode'] ?? '', array_keys($methodes), true) ? $_POST['methode'] : 'wave';
    $estMobile = in_array($methode, $mobileMoney, true);

    if ($t && $t['statut'] === 'disponible') {
        $refV = generer_reference('VTE');
        if ($estMobile) {
            // Paiement direct au vendeur : reservation EN ATTENTE de confirmation vendeur
            db()->prepare('INSERT INTO ventes (reference,terrain_id,acheteur_id,vendeur_id,prix,acompte,statut) VALUES (?,?,?,?,?,?,?)')
               ->execute([$refV,$terrainId,$u['id'],$t['vendeur_id'],$t['prix'],$acompte,'reservation']);
            $venteId = (int) db()->lastInsertId();
            db()->prepare('INSERT INTO paiements (reference,user_id,vente_id,montant,methode,statut,objet) VALUES (?,?,?,?,?,?,?)')
               ->execute([generer_reference('PAY'),$u['id'],$venteId,$acompte,$methode,'en_attente',$objet]);
            if ($t['vendeur_id']) {
                notifier((int)$t['vendeur_id'],'Nouvelle réservation',
                    trim($u['prenom'].' '.$u['nom']).' souhaite réserver « '.$t['titre'].' » et va vous envoyer '.format_prix($acompte).' via '.$methodes[$methode][0].'. Confirmez la réception dans votre tableau de bord.',
                    'paiement','/dashboard/');
            }
            notifier((int)$u['id'],'Réservation enregistrée','Envoyez l\'acompte au numéro du vendeur. La réservation sera validée après sa confirmation.','info');
            audit('reservation_mobile', $refV.' ('.$methode.')');
            redirect('/paiement.php?confirme=' . $venteId);
        } else {
            // Carte bancaire : paiement immediat (simule)
            db()->prepare('INSERT INTO ventes (reference,terrain_id,acheteur_id,vendeur_id,prix,acompte,statut) VALUES (?,?,?,?,?,?,?)')
               ->execute([$refV,$terrainId,$u['id'],$t['vendeur_id'],$t['prix'],$acompte,'acompte_paye']);
            $venteId = (int) db()->lastInsertId();
            db()->prepare("UPDATE terrains SET statut='reserve' WHERE id=?")->execute([$terrainId]);
            db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")
               ->execute([$terrainId,'Réservation','Acompte payé par carte, terrain réservé','hand-coins']);
            db()->prepare('INSERT INTO paiements (reference,user_id,vente_id,montant,methode,statut,objet) VALUES (?,?,?,?,?,?,?)')
               ->execute([generer_reference('PAY'),$u['id'],$venteId,$acompte,$methode,'reussi',$objet]);
            if ($t['vendeur_id']) notifier((int)$t['vendeur_id'],'Terrain réservé','« '.$t['titre'].' » a été réservé (paiement par carte).','succes');
            notifier((int)$u['id'],'Paiement réussi',format_prix($acompte).' payé par carte.','paiement');
            audit('paiement_carte', $refV);
            flash('succes','Paiement de '.format_prix($acompte).' effectué. Terrain réservé !');
            redirect('/dashboard/');
        }
    }
    flash('erreur','Ce terrain n\'est plus disponible.');
    redirect('/annonce.php?id='.$terrainId);
}
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-lg px-4 py-12 sm:px-6">
  <a href="<?= $t?url('/annonce.php?id='.$terrainId):url('/') ?>" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"><i data-lucide="arrow-left" class="h-4 w-4"></i>Retour</a>
  <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-card dark:border-slate-800 dark:bg-slate-900">
    <div class="flex items-center gap-2 text-trust-600"><i data-lucide="shield-check" class="h-5 w-5"></i><span class="text-sm font-semibold">Réservation sécurisée</span></div>
    <h1 class="mt-3 text-2xl font-extrabold">Réserver ce terrain</h1>

    <div class="mt-5 rounded-2xl bg-slate-50 p-4 dark:bg-slate-950">
      <div class="flex items-center justify-between text-sm"><span class="text-slate-500"><?= e($objet) ?></span></div>
      <p class="mt-1 text-3xl font-extrabold text-brand"><?= format_prix($acompte) ?></p>
      <?php if ($t): ?><p class="text-xs text-slate-400">Prix total du terrain : <?= format_prix($t['prix']) ?></p><?php endif; ?>
    </div>

    <form method="post" class="mt-6">
      <?= csrf_field() ?>
      <p class="mb-2 text-sm font-semibold">Choisissez un moyen de paiement</p>
      <div class="space-y-2">
        <?php foreach ($methodes as $k=>[$label,$color,$emo]): ?>
          <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-300 p-3.5 transition has-[:checked]:border-brand has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-600/15">
            <input type="radio" name="methode" value="<?= $k ?>" <?= $k==='wave'?'checked':'' ?> class="accent-brand">
            <span class="grid h-9 w-9 place-items-center rounded-lg text-lg" style="background:<?= $color ?>22"><?= $emo ?></span>
            <span class="font-semibold"><?= $label ?></span>
            <?php if (in_array($k,$mobileMoney,true)): ?><span class="ml-auto rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-500 dark:bg-slate-800">paiement au vendeur</span><?php endif; ?>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="mt-4 flex items-start gap-2 rounded-xl bg-brand-50 p-3 text-xs text-brand-700 dark:bg-brand-600/10 dark:text-brand-200">
        <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
        <span><b>Wave / Orange Money / Free Money :</b> vous obtiendrez le <b>numéro du vendeur</b> pour lui envoyer l'acompte. La réservation devient valide <b>après confirmation du vendeur</b>. Par carte, le paiement est immédiat.</span>
      </div>

      <button class="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-trust py-3.5 font-semibold text-white hover:bg-trust-700"><i data-lucide="hand-coins" class="h-5 w-5"></i>Réserver ce terrain</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
