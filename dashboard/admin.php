<?php
require_once __DIR__ . '/common.php';
require_role('admin');
$u = current_user();

// -- Actions admin --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $do = $_POST['do'] ?? '';
    if ($do === 'valider_terrain') {
        $tid = (int) $_POST['terrain_id'];
        db()->prepare("UPDATE terrains SET valide=1 WHERE id=?")->execute([$tid]);
        db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")->execute([$tid,'Validation administrateur','Annonce validée et publiée','check-circle']);
        $t = db()->prepare("SELECT titre,vendeur_id FROM terrains WHERE id=?"); $t->execute([$tid]); $t=$t->fetch();
        if ($t['vendeur_id']) notifier((int)$t['vendeur_id'],'Annonce validée','Votre terrain « '.$t['titre'].' » est en ligne.','succes');
        flash('succes','Annonce validée et publiée.');
    } elseif ($do === 'toggle_user') {
        $id = (int) $_POST['user_id'];
        db()->prepare("UPDATE utilisateurs SET actif = 1 - actif WHERE id=? AND role != 'admin'")->execute([$id]);
        flash('info','Statut de l\'utilisateur mis à jour.');
    } elseif ($do === 'assigner_agent') {
        $vid = (int) $_POST['verification_id']; $aid = (int) $_POST['agent_id'];
        // Vérifie que la cible est bien un agent OU un vendeur actif
        $chk = db()->prepare("SELECT prenom,nom,role FROM utilisateurs WHERE id=? AND role IN ('agent','vendeur') AND actif=1"); $chk->execute([$aid]); $cible = $chk->fetch();
        if ($cible) {
            $ref = db()->prepare('SELECT reference, user_id FROM verifications WHERE id=?'); $ref->execute([$vid]); $dossier = $ref->fetch();
            db()->prepare("UPDATE verifications SET agent_id=?, statut='assigne', etape=GREATEST(etape,3) WHERE id=?")->execute([$aid,$vid]);
            $nbDocs = db()->prepare('SELECT COUNT(*) FROM documents WHERE verification_id=?'); $nbDocs->execute([$vid]);
            $nbDocs = (int) $nbDocs->fetchColumn();
            notifier($aid, 'Nouveau dossier à vérifier : ' . ($dossier['reference'] ?? ''),
                'L\'administrateur vous a confié ce dossier' . ($nbDocs ? " ($nbDocs document" . ($nbDocs > 1 ? 's' : '') . ' à examiner)' : '') . '. Cliquez pour ouvrir les documents.',
                'verification', '/dashboard/documents.php');
            if (!empty($dossier['user_id'])) {
                notifier((int) $dossier['user_id'], 'Votre dossier est pris en charge',
                    'Le dossier ' . $dossier['reference'] . ' est suivi par ' . $cible['prenom'] . ' ' . $cible['nom'] . '.',
                    'verification', '/suivi.php?ref=' . $dossier['reference']);
            }
            flash('succes','Dossier orienté vers '.role_label($cible['role']).' « '.$cible['prenom'].' '.$cible['nom'].' ».');
        }
    } elseif ($do === 'creer_user') {
        $nom = trim($_POST['nom'] ?? ''); $prenom = trim($_POST['prenom'] ?? '');
        $email = trim($_POST['email'] ?? ''); $tel = trim($_POST['telephone'] ?? '');
        $role = in_array($_POST['role'] ?? '', ['vendeur','agent','notaire','admin'], true) ? $_POST['role'] : 'vendeur';
        $pass = $_POST['mot_de_passe'] ?: 'demo1234';
        $err = null;
        if (mb_strlen($nom) < 2 || mb_strlen($prenom) < 2) $err = 'Nom et prénom requis.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Email invalide.';
        else {
            $c = db()->prepare('SELECT 1 FROM utilisateurs WHERE email=?'); $c->execute([$email]);
            if ($c->fetch()) $err = 'Cet email est déjà utilisé.';
        }
        if ($err) { flash('erreur', $err); }
        else {
            db()->prepare('INSERT INTO utilisateurs (nom,prenom,email,telephone,mot_de_passe,role) VALUES (?,?,?,?,?,?)')
               ->execute([$nom,$prenom,$email,$tel,password_hash($pass, PASSWORD_DEFAULT),$role]);
            $nid = (int) db()->lastInsertId();
            notifier($nid, 'Compte créé', 'Votre compte '.role_label($role).' a été créé par l\'administrateur.', 'succes');
            audit('creer_user', $email.' ('.$role.')');
            flash('succes', role_label($role).' « '.$prenom.' '.$nom.' » créé. Mot de passe : '.$pass);
        }
    } elseif ($do === 'supprimer_user') {
        $id = (int) $_POST['user_id'];
        if ($id !== (int)$u['id']) {   // l'admin ne se supprime pas lui-meme
            db()->prepare("DELETE FROM utilisateurs WHERE id=? AND role!='admin'")->execute([$id]);
            audit('supprimer_user', 'user #'.$id);
            flash('info','Utilisateur supprimé.');
        }
    } elseif ($do === 'statut_terrain') {           // l'admin change le statut de N'IMPORTE quel terrain
        $tid = (int) $_POST['terrain_id'];
        $st  = in_array($_POST['statut'] ?? '', ['disponible','reserve','en_verification','vendu'], true) ? $_POST['statut'] : null;
        if ($st) {
            db()->prepare("UPDATE terrains SET statut=? WHERE id=?")->execute([$st, $tid]);
            db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")->execute([$tid,'Changement de statut','Statut mis à jour par l\'administrateur : '.$st,'refresh-cw']);
            audit('statut_terrain_admin', 'terrain #'.$tid.' -> '.$st);
            flash('succes','Statut du terrain mis à jour.');
        }
    } elseif ($do === 'supprimer_terrain') {        // l'admin supprime n'importe quel terrain
        $tid = (int) $_POST['terrain_id'];
        $ref = db()->prepare('SELECT reference FROM terrains WHERE id=?'); $ref->execute([$tid]); $ref = $ref->fetchColumn();
        db()->prepare('DELETE FROM terrains WHERE id=?')->execute([$tid]);
        audit('supprimer_terrain_admin', (string)$ref);
        flash('info','Terrain supprimé.');
    } elseif ($do === 'supprimer_site') {           // supprime un site ET tous ses terrains rattachés
        $sid = (int) $_POST['site_id'];
        $s = db()->prepare('SELECT nom FROM sites WHERE id=?'); $s->execute([$sid]); $nom = $s->fetchColumn();
        // nombre de terrains rattachés (pour le message + l'audit)
        $nb = db()->prepare('SELECT COUNT(*) FROM terrains WHERE site_id=?'); $nb->execute([$sid]); $nb = (int) $nb->fetchColumn();
        // Suppression en cascade : médias des parcelles, parcelles, demandes de plan, puis le site
        db()->prepare('DELETE m FROM medias m JOIN terrains t ON t.id=m.terrain_id WHERE t.site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM terrains WHERE site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM plan_demandes WHERE site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM sites WHERE id=?')->execute([$sid]);
        audit('supprimer_site_admin', ($nom ?: ('site #'.$sid)) . ' (' . $nb . ' terrain(s))');
        flash('info', 'Site « ' . ($nom ?: $sid) . ' » supprimé avec ses ' . $nb . ' terrain(s).');
    } elseif ($do === 'annuler_reservation') {      // l'admin annule une réservation / vente non finalisée
        $vteId = (int) $_POST['vente_id'];
        $vq = db()->prepare('SELECT v.*, t.titre FROM ventes v JOIN terrains t ON t.id=v.terrain_id WHERE v.id=?');
        $vq->execute([$vteId]); $vte = $vq->fetch();
        if ($vte && $vte['statut'] === 'finalisee') {
            flash('erreur', 'Une vente finalisée ne peut pas être annulée.');
        } elseif ($vte && $vte['statut'] !== 'annulee') {
            db()->prepare("UPDATE ventes SET statut='annulee' WHERE id=?")->execute([$vteId]);
            // Le terrain redevient disponible s'il était réservé
            db()->prepare("UPDATE terrains SET statut='disponible' WHERE id=? AND statut='reserve'")->execute([$vte['terrain_id']]);
            // Les paiements en attente de cette vente sont marqués échoués
            db()->prepare("UPDATE paiements SET statut='echoue' WHERE vente_id=? AND statut='en_attente'")->execute([$vteId]);
            db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")
                ->execute([$vte['terrain_id'], 'Réservation annulée', 'Réservation '.$vte['reference'].' annulée par l\'administrateur.', 'x-circle']);
            if (!empty($vte['acheteur_id'])) notifier((int)$vte['acheteur_id'], 'Réservation annulée', 'Votre réservation pour « '.$vte['titre'].' » ('.$vte['reference'].') a été annulée par l\'administration.', 'alerte');
            if (!empty($vte['vendeur_id'])) notifier((int)$vte['vendeur_id'], 'Réservation annulée', 'La réservation « '.$vte['titre'].' » ('.$vte['reference'].') a été annulée. Le terrain est de nouveau disponible.', 'alerte');
            audit('annuler_reservation_admin', (string)$vte['reference']);
            flash('info', 'Réservation '.$vte['reference'].' annulée. Le terrain est de nouveau disponible.');
        }
    }
    redirect('/dashboard/');
}

$one = fn($q) => (int) db()->query($q)->fetchColumn();
$stats = [
    'users'    => $one("SELECT COUNT(*) FROM utilisateurs"),
    'terrains' => $one("SELECT COUNT(*) FROM terrains"),
    'verifs'   => $one("SELECT COUNT(*) FROM verifications"),
    'ventes'   => $one("SELECT COUNT(*) FROM ventes"),
    'agents'   => $one("SELECT COUNT(*) FROM utilisateurs WHERE role='agent' AND actif=1"),
    'notaires' => $one("SELECT COUNT(*) FROM utilisateurs WHERE role='notaire'"),
    'litiges'  => $one("SELECT COUNT(*) FROM verifications WHERE resultat='litige'"),
    'revenus'  => (int) db()->query("SELECT COALESCE(SUM(montant),0) FROM paiements WHERE statut='reussi'")->fetchColumn(),
];

$parRegion = db()->query("SELECT region, COUNT(*) n FROM terrains GROUP BY region ORDER BY n DESC")->fetchAll();
$parStatut = db()->query("SELECT statut, COUNT(*) n FROM terrains GROUP BY statut")->fetchAll(PDO::FETCH_KEY_PAIR);
$resultats = db()->query("SELECT resultat, COUNT(*) n FROM verifications GROUP BY resultat")->fetchAll(PDO::FETCH_KEY_PAIR);

$aValider = db()->query("SELECT t.*, u.prenom,u.nom FROM terrains t LEFT JOIN utilisateurs u ON u.id=t.vendeur_id WHERE t.valide=0 ORDER BY t.cree_le DESC")->fetchAll();
$verifsNonAssignees = db()->query("SELECT * FROM verifications WHERE agent_id IS NULL AND statut!='termine' ORDER BY cree_le DESC")->fetchAll();
$agentsList = db()->query("SELECT id,prenom,nom,role FROM utilisateurs WHERE role IN ('agent','vendeur') AND actif=1 ORDER BY role, prenom")->fetchAll();
$users = db()->query("SELECT * FROM utilisateurs ORDER BY cree_le DESC LIMIT 50")->fetchAll();
$ventes = db()->query("SELECT v.*, t.titre, a.prenom a_prenom, a.nom a_nom FROM ventes v JOIN terrains t ON t.id=v.terrain_id LEFT JOIN utilisateurs a ON a.id=v.acheteur_id ORDER BY v.cree_le DESC LIMIT 20")->fetchAll();

// Tous les terrains (gestion admin, paginé)
$terrTotal = (int) db()->query("SELECT COUNT(*) FROM terrains")->fetchColumn();
$terrPer = 15; $terrPage = max(1, (int)($_GET['page'] ?? 1)); $terrOffset = ($terrPage-1)*$terrPer;
$allTerrains = db()->query("SELECT t.*, u.prenom v_prenom, u.nom v_nom, s.nom site_nom,
    (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) photo
    FROM terrains t LEFT JOIN utilisateurs u ON u.id=t.vendeur_id LEFT JOIN sites s ON s.id=t.site_id
    ORDER BY t.cree_le DESC LIMIT $terrPer OFFSET $terrOffset")->fetchAll();

// Tous les sites (lotissements) + nombre de parcelles
$allSites = db()->query("SELECT s.*, u.prenom v_prenom, u.nom v_nom,
    (SELECT COUNT(*) FROM terrains t WHERE t.site_id=s.id) nb_terrains
    FROM sites s LEFT JOIN utilisateurs u ON u.id=s.vendeur_id
    ORDER BY s.cree_le DESC")->fetchAll();

dash_start($u, 'accueil', true);
?>
<h1 class="text-2xl font-extrabold">Administration</h1>
<p class="text-slate-500">Pilotage global de la plateforme en temps réel.</p>

<!-- Stats (cliquables → détails) -->
<div class="mt-6 grid grid-cols-2 gap-4 md:grid-cols-4">
  <?php
  stat_card('users', $stats['users'], 'Utilisateurs', 'brand', '#usersSection');
  stat_card('home', $stats['terrains'], 'Terrains', 'trust', '#terrainsSection');
  stat_card('shield-check', $stats['verifs'], 'Vérifications', 'brand', url('/dashboard/agent.php'));
  stat_card('handshake', $stats['ventes'], 'Ventes', 'trust', '#ventesSection');
  ?>
</div>
<div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">
  <a href="#ventesSection" class="block rounded-2xl bg-gradient-to-br from-brand to-brand-700 p-5 text-white shadow-card transition hover:-translate-y-0.5">
    <i data-lucide="wallet" class="h-5 w-5"></i>
    <p class="mt-3 text-2xl font-extrabold"><?= number_format($stats['revenus'],0,',',' ') ?></p>
    <p class="text-sm text-white/80">Revenus (FCFA) <span class="text-[10px] font-semibold">▸ détails</span></p>
  </a>
  <?php
  stat_card('user-check', $stats['agents'], 'Agents actifs', 'brand', '#usersSection');
  stat_card('scale', $stats['notaires'], 'Notaires', 'trust', '#usersSection');
  stat_card('alert-triangle', $stats['litiges'], 'Litiges', 'red', url('/dashboard/agent.php'));
  ?>
</div>

<!-- Graphiques -->
<div class="mt-6 grid gap-6 lg:grid-cols-2">
  <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
    <h3 class="font-bold">Répartition par région</h3>
    <canvas id="chartRegion" height="200"></canvas>
  </div>
  <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
    <h3 class="font-bold">Résultats des vérifications</h3>
    <canvas id="chartVerif" height="200"></canvas>
  </div>
</div>

<!-- Annonces a valider -->
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 class="flex items-center gap-2 font-bold"><i data-lucide="clipboard-check" class="h-5 w-5 text-amber-500"></i>Annonces à valider <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-700"><?= count($aValider) ?></span></h3>
  <div class="mt-3 space-y-2">
    <?php foreach ($aValider as $t): ?>
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
        <div><p class="font-semibold"><?= e($t['titre']) ?></p><p class="text-xs text-slate-500"><?= format_prix($t['prix']) ?> · <?= e($t['commune'].', '.$t['region']) ?> · par <?= e(($t['prenom']??'').' '.($t['nom']??'')) ?></p></div>
        <div class="flex gap-2">
          <a href="<?= url('/annonce.php?id='.$t['id']) ?>" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Voir</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="valider_terrain"><input type="hidden" name="terrain_id" value="<?= $t['id'] ?>">
            <button class="rounded-lg bg-trust px-3 py-1.5 text-xs font-semibold text-white hover:bg-trust-700">Valider</button></form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if(!$aValider): ?><p class="text-sm text-slate-400">Aucune annonce en attente. ✅</p><?php endif; ?>
  </div>
</div>

<!-- Verifications a assigner -->
<?php if ($verifsNonAssignees): ?>
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 id="verifsSection" class="flex items-center gap-2 font-bold scroll-mt-24"><i data-lucide="user-plus" class="h-5 w-5 text-brand"></i>Demandes de vérification à orienter <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-700"><?= count($verifsNonAssignees) ?></span></h3>
  <p class="mt-1 text-xs text-slate-500">Orientez chaque dossier vers un <b>agent</b> ou un <b>vendeur compétent</b> — ou traitez-le vous-même via <a href="<?= url('/dashboard/agent.php') ?>" class="text-brand hover:underline">Vérifications</a>.</p>
  <div class="mt-3 space-y-2">
    <?php foreach ($verifsNonAssignees as $v): ?>
      <form method="post" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
        <?= csrf_field() ?><input type="hidden" name="do" value="assigner_agent"><input type="hidden" name="verification_id" value="<?= $v['id'] ?>">
        <div><p class="font-semibold"><?= e($v['reference']) ?> · <span class="text-xs font-normal text-slate-400"><?= verif_statut_label($v['statut']) ?></span></p><p class="text-xs text-slate-500"><?= e($v['nom'].' · '.($v['localisation']?:'—')) ?> · <a href="<?= url('/suivi.php?ref='.urlencode($v['reference'])) ?>" target="_blank" class="text-brand hover:underline">détails</a></p></div>
        <div class="flex gap-2">
          <select name="agent_id" required class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Orienter vers…</option>
            <?php $roleCourant=''; foreach ($agentsList as $a): if ($a['role']!==$roleCourant): if($roleCourant!=='') echo '</optgroup>'; $roleCourant=$a['role']; echo '<optgroup label="'.e(role_label($a['role']).'s').'">'; endif; ?>
              <option value="<?= $a['id'] ?>"><?= e($a['prenom'].' '.$a['nom']) ?></option>
            <?php endforeach; if($roleCourant!=='') echo '</optgroup>'; ?>
          </select>
          <button class="rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">Orienter</button>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- Gestion de TOUS les terrains -->
<div id="terrainsSection" class="mt-6 scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <h3 class="flex items-center gap-2 font-bold"><i data-lucide="home" class="h-5 w-5 text-brand"></i>Tous les terrains <span class="text-slate-400 font-normal">(<?= $terrTotal ?>)</span></h3>
    <a href="<?= url('/publier-choix.php') ?>" class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="plus" class="h-4 w-4"></i>Ajouter</a>
  </div>
  <div class="mt-3 space-y-2">
    <?php foreach ($allTerrains as $t): ?>
      <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
        <img src="<?= e(image_terrain($t['photo'])) ?>" class="h-12 w-14 rounded-lg object-cover" alt="">
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-semibold"><?= e($t['titre']) ?></p>
          <p class="text-xs text-slate-500"><?= format_prix($t['prix']) ?> · <?= e(trim(($t['v_prenom']??'').' '.($t['v_nom']??'—'))) ?><?= $t['site_nom']?' · site : '.e($t['site_nom']):'' ?><?= !$t['valide']?' · <span class="text-amber-500 font-semibold">à valider</span>':'' ?></p>
        </div>
        <form method="post" class="shrink-0">
          <?= csrf_field() ?><input type="hidden" name="do" value="statut_terrain"><input type="hidden" name="terrain_id" value="<?= $t['id'] ?>">
          <select name="statut" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold dark:border-slate-700 dark:bg-slate-950">
            <?php foreach (['disponible'=>'🟢 Disponible','reserve'=>'🟡 Réservé','en_verification'=>'🔵 En vérif.','vendu'=>'🔴 Vendu'] as $k=>$vv): ?><option value="<?= $k ?>" <?= $t['statut']===$k?'selected':'' ?>><?= $vv ?></option><?php endforeach; ?>
          </select>
        </form>
        <div class="flex shrink-0 items-center gap-1.5">
          <a href="<?= url('/annonce.php?id='.$t['id']) ?>" title="Voir" class="grid h-8 w-8 place-items-center rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><i data-lucide="eye" class="h-4 w-4"></i></a>
          <a href="<?= url('/modifier-annonce.php?id='.$t['id']) ?>" title="Modifier" class="grid h-8 w-8 place-items-center rounded-lg border border-brand/30 bg-brand-50 text-brand hover:bg-brand-100 dark:bg-brand-600/15"><i data-lucide="pencil" class="h-4 w-4"></i></a>
          <form method="post" onsubmit="return confirm('Supprimer définitivement « <?= e(addslashes($t['titre'])) ?> » ?')"><?= csrf_field() ?><input type="hidden" name="do" value="supprimer_terrain"><input type="hidden" name="terrain_id" value="<?= $t['id'] ?>"><button title="Supprimer" class="grid h-8 w-8 place-items-center rounded-lg border border-red-300 bg-red-50 text-red-600 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if(!$allTerrains): ?><p class="text-sm text-slate-400">Aucun terrain.</p><?php endif; ?>
  </div>
  <?= pagination($terrPage, $terrTotal, $terrPer, $_GET) ?>
</div>

<!-- Tous les sites (lotissements) -->
<div id="sitesSection" class="mt-6 scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <h3 class="flex items-center gap-2 font-bold"><i data-lucide="layout-grid" class="h-5 w-5 text-brand"></i>Tous les sites <span class="text-slate-400 font-normal">(<?= count($allSites) ?>)</span></h3>
    <a href="<?= url('/publier-site.php') ?>" class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="plus" class="h-4 w-4"></i>Ajouter un site</a>
  </div>
  <div class="mt-3 space-y-2">
    <?php foreach ($allSites as $s): ?>
      <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
        <img src="<?= e($s['image'] ?: image_terrain(null)) ?>" class="h-12 w-14 rounded-lg object-cover" alt="">
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-semibold"><?= e($s['nom']) ?> <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500 dark:bg-slate-800"><?= (int)$s['nb_terrains'] ?> parcelle(s)</span></p>
          <p class="text-xs text-slate-500"><?= e(trim(($s['commune']??'').', '.($s['region']??''),' ,')) ?> · par <?= e(trim(($s['v_prenom']??'').' '.($s['v_nom']??'—'))) ?> · <?= $s['mode']==='plan'?'plan interactif':'parcelles' ?></p>
        </div>
        <div class="flex shrink-0 items-center gap-1.5">
          <a href="<?= url('/site.php?id='.$s['id']) ?>" title="Voir" class="grid h-8 w-8 place-items-center rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><i data-lucide="eye" class="h-4 w-4"></i></a>
          <a href="<?= url('/modifier-site.php?id='.$s['id']) ?>" title="Modifier" class="grid h-8 w-8 place-items-center rounded-lg border border-brand/30 bg-brand-50 text-brand hover:bg-brand-100 dark:bg-brand-600/15"><i data-lucide="pencil" class="h-4 w-4"></i></a>
          <form method="post" onsubmit="return confirm('⚠️ Supprimer le site « <?= e(addslashes($s['nom'])) ?> » ?\n\nCela supprimera AUSSI ses <?= (int)$s['nb_terrains'] ?> terrain(s) rattaché(s). Action irréversible.')">
            <?= csrf_field() ?><input type="hidden" name="do" value="supprimer_site"><input type="hidden" name="site_id" value="<?= $s['id'] ?>">
            <button title="Supprimer le site et ses terrains" class="grid h-8 w-8 place-items-center rounded-lg border border-red-300 bg-red-50 text-red-600 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30"><i data-lucide="trash-2" class="h-4 w-4"></i></button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if(!$allSites): ?><p class="text-sm text-slate-400">Aucun site.</p><?php endif; ?>
  </div>
</div>

<!-- Ventes & revenus (détails) -->
<div id="ventesSection" class="mt-6 scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 class="flex items-center gap-2 font-bold"><i data-lucide="handshake" class="h-5 w-5 text-brand"></i>Ventes & revenus</h3>
  <div class="mt-3 overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="text-left text-slate-400"><tr><th class="py-2">Réf.</th><th>Terrain</th><th>Acheteur</th><th>Montant</th><th>Acompte</th><th>Statut</th><th>Suivi</th></tr></thead>
      <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
        <?php foreach ($ventes as $vt): ?>
          <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
            <td class="py-2 font-mono text-xs"><?= e($vt['reference']) ?></td>
            <td class="max-w-[180px] truncate"><a href="<?= url('/annonce.php?id='.(int)$vt['terrain_id']) ?>" class="font-semibold text-brand hover:underline"><?= e($vt['titre']) ?></a></td>
            <td class="text-slate-500"><?= e(trim(($vt['a_prenom']??'').' '.($vt['a_nom']??''))) ?: '—' ?></td>
            <td class="font-semibold"><?= format_prix($vt['prix']) ?></td>
            <td class="text-slate-500"><?= format_prix($vt['acompte']) ?></td>
            <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold <?= $vt['statut']==='finalisee'?'bg-trust-50 text-trust-700':'bg-amber-50 text-amber-700' ?>"><?= ucfirst(str_replace('_',' ',$vt['statut'])) ?></span></td>
            <td class="whitespace-nowrap">
              <a href="<?= url('/annonce.php?id='.(int)$vt['terrain_id']) ?>" title="Ouvrir le terrain pour suivre le dossier" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-semibold text-brand hover:bg-brand-50 dark:border-slate-700"><i data-lucide="external-link" class="h-3.5 w-3.5"></i>Ouvrir</a>
              <?php if (!in_array($vt['statut'], ['finalisee','annulee'], true)): ?>
                <form method="post" class="ml-1 inline" onsubmit="return confirm('Annuler la réservation <?= e($vt['reference']) ?> ?\nLe terrain redeviendra disponible et le client sera notifié.')">
                  <?= csrf_field() ?><input type="hidden" name="do" value="annuler_reservation"><input type="hidden" name="vente_id" value="<?= $vt['id'] ?>">
                  <button title="Annuler la réservation" class="inline-flex items-center gap-1 rounded-lg border border-red-300 bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-600 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30"><i data-lucide="x-circle" class="h-3.5 w-3.5"></i>Annuler</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if(!$ventes): ?><tr><td colspan="7" class="py-4 text-slate-400">Aucune vente.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Creer un utilisateur -->
<div class="mt-6 rounded-2xl border border-brand/20 bg-brand-50/50 p-5 shadow-soft dark:border-brand/30 dark:bg-brand-600/10">
  <h3 class="flex items-center gap-2 font-bold"><i data-lucide="user-plus" class="h-5 w-5 text-brand"></i>Créer un compte (vendeur, agent, notaire…)</h3>
  <p class="mt-1 text-xs text-slate-500">Les clients s'inscrivent seuls ; les autres comptes sont créés ici par l'administrateur.</p>
  <form method="post" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <?= csrf_field() ?><input type="hidden" name="do" value="creer_user">
    <input name="prenom" required placeholder="Prénom" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
    <input name="nom" required placeholder="Nom" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
    <select name="role" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
      <option value="vendeur">Vendeur</option><option value="agent">Agent de vérification</option>
      <option value="notaire">Notaire</option><option value="admin">Administrateur</option>
    </select>
    <input type="email" name="email" required placeholder="Email" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
    <input name="telephone" placeholder="Téléphone" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
    <input name="mot_de_passe" placeholder="Mot de passe (défaut : demo1234)" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
    <button class="flex items-center justify-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 sm:col-span-2 lg:col-span-1"><i data-lucide="user-plus" class="h-4 w-4"></i>Créer le compte</button>
  </form>
</div>

<!-- Utilisateurs -->
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 id="usersSection" class="flex scroll-mt-24 items-center gap-2 font-bold"><i data-lucide="users" class="h-5 w-5 text-brand"></i>Gestion des utilisateurs</h3>
  <div class="mt-3 overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="text-left text-slate-400"><tr><th class="py-2">Nom</th><th>Email</th><th>Rôle</th><th>Statut</th><th></th></tr></thead>
      <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
        <?php foreach ($users as $usr): ?>
          <tr>
            <td class="py-2.5 font-semibold"><?= e($usr['prenom'].' '.$usr['nom']) ?></td>
            <td class="text-slate-500"><?= e($usr['email']) ?></td>
            <td><span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand dark:bg-brand-600/15"><?= role_label($usr['role']) ?></span></td>
            <td><?= $usr['actif'] ? '<span class="text-trust-600 text-xs font-semibold">Actif</span>' : '<span class="text-red-500 text-xs font-semibold">Suspendu</span>' ?></td>
            <td>
              <div class="flex items-center justify-end gap-3">
                <a href="<?= url('/dashboard/modifier-utilisateur.php?id='.$usr['id']) ?>" class="text-xs font-semibold text-brand hover:underline">Modifier</a>
                <?php if ($usr['role'] !== 'admin'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="toggle_user"><input type="hidden" name="user_id" value="<?= $usr['id'] ?>">
                  <button class="text-xs font-semibold text-slate-500 hover:text-brand"><?= $usr['actif']?'Suspendre':'Activer' ?></button></form>
                <form method="post" onsubmit="return confirm('Supprimer définitivement cet utilisateur ?')"><?= csrf_field() ?><input type="hidden" name="do" value="supprimer_user"><input type="hidden" name="user_id" value="<?= $usr['id'] ?>">
                  <button class="text-xs font-semibold text-red-500 hover:text-red-700">Supprimer</button></form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
  const dark = document.documentElement.classList.contains('dark');
  const grid = dark ? 'rgba(148,163,184,.15)' : 'rgba(148,163,184,.25)';
  Chart.defaults.color = dark ? '#94a3b8' : '#475569';
  new Chart(document.getElementById('chartRegion'), {
    type:'bar',
    data:{ labels:<?= json_encode(array_column($parRegion,'region'), JSON_UNESCAPED_UNICODE) ?>,
      datasets:[{ label:'Terrains', data:<?= json_encode(array_map('intval',array_column($parRegion,'n'))) ?>,
        backgroundColor:'#0C2340', borderRadius:8 }] },
    options:{ plugins:{legend:{display:false}}, scales:{ y:{beginAtZero:true, grid:{color:grid}}, x:{grid:{display:false}} } }
  });
  new Chart(document.getElementById('chartVerif'), {
    type:'doughnut',
    data:{ labels:['Conforme','En cours','Complément','Incohérences','Litige'],
      datasets:[{ data:[
        <?= (int)($resultats['conforme']??0) ?>,<?= (int)($resultats['en_cours']??0) ?>,
        <?= (int)($resultats['complement']??0) ?>,<?= (int)($resultats['incoherence']??0) ?>,<?= (int)($resultats['litige']??0) ?>],
        backgroundColor:['#0E7A3C','#0C2340','#F59E0B','#F97316','#EF4444'], borderWidth:0 }] },
    options:{ plugins:{legend:{position:'bottom'}}, cutout:'62%' }
  });
});
</script>
<?php dash_end(); ?>
