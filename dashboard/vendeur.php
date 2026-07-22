<?php
require_once __DIR__ . '/common.php';
require_role('vendeur');
$u = current_user();
$uid = (int) $u['id'];

// Confirmer / annuler une demande de visite
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'visite') {
    $vid = (int) $_POST['visite_id'];
    $st  = in_array($_POST['statut'] ?? '', ['confirmee','annulee'], true) ? $_POST['statut'] : 'confirmee';
    $chk = db()->prepare("SELECT vi.id, vi.user_id, t.titre FROM visites vi JOIN terrains t ON t.id=vi.terrain_id WHERE vi.id=? AND t.vendeur_id=?");
    $chk->execute([$vid, $uid]); $vrow = $chk->fetch();
    if ($vrow) {
        db()->prepare('UPDATE visites SET statut=? WHERE id=?')->execute([$st, $vid]);
        if ($vrow['user_id']) notifier((int)$vrow['user_id'], 'Visite '.($st==='confirmee'?'confirmée':'annulée'), "Votre visite pour « {$vrow['titre']} » a été ".($st==='confirmee'?'confirmée':'annulée').".", $st==='confirmee'?'succes':'alerte');
        flash('succes', 'Demande de visite mise à jour.');
    }
    redirect('/dashboard/');
}

// Confirmer / annuler une reservation (paiement mobile money recu du client)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'reservation') {
    $vid = (int) $_POST['vente_id'];
    $act = $_POST['action'] ?? 'confirmer';
    $chk = db()->prepare("SELECT v.*, t.titre FROM ventes v JOIN terrains t ON t.id=v.terrain_id WHERE v.id=? AND v.vendeur_id=? AND v.statut='reservation'");
    $chk->execute([$vid, $uid]); $vte = $chk->fetch();
    if ($vte) {
        if ($act === 'confirmer') {
            db()->prepare("UPDATE ventes SET statut='acompte_paye' WHERE id=?")->execute([$vid]);
            db()->prepare("UPDATE paiements SET statut='reussi' WHERE vente_id=? AND statut='en_attente'")->execute([$vid]);
            db()->prepare("UPDATE terrains SET statut='reserve' WHERE id=?")->execute([$vte['terrain_id']]);
            db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")
               ->execute([$vte['terrain_id'],'Réservation confirmée','Acompte reçu et confirmé par le vendeur','hand-coins']);
            if ($vte['acheteur_id']) notifier((int)$vte['acheteur_id'],'Réservation validée','Le vendeur a confirmé la réception de votre acompte pour « '.$vte['titre'].' ». Terrain réservé !','succes');
            flash('succes','Réception confirmée. Le terrain est réservé.');
        } else {
            db()->prepare("UPDATE ventes SET statut='annulee' WHERE id=?")->execute([$vid]);
            db()->prepare("UPDATE paiements SET statut='echoue' WHERE vente_id=? AND statut='en_attente'")->execute([$vid]);
            if ($vte['acheteur_id']) notifier((int)$vte['acheteur_id'],'Réservation annulée','Le vendeur n\'a pas confirmé le paiement pour « '.$vte['titre'].' ».','alerte');
            flash('info','Réservation annulée.');
        }
    }
    redirect('/dashboard/');
}

// Changement rapide du statut d'un terrain
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'statut_terrain') {
    $tid = (int) $_POST['terrain_id'];
    $st  = in_array($_POST['statut'] ?? '', ['disponible','reserve','en_verification','vendu'], true) ? $_POST['statut'] : null;
    $chk = db()->prepare("SELECT id, titre FROM terrains WHERE id=? AND vendeur_id=?"); $chk->execute([$tid, $uid]); $tr = $chk->fetch();
    if ($tr && $st) {
        db()->prepare("UPDATE terrains SET statut=? WHERE id=?")->execute([$st, $tid]);
        db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")
           ->execute([$tid,'Changement de statut','Statut mis à jour : '.$st,'refresh-cw']);
        flash('succes','Statut de « '.$tr['titre'].' » : '.ucfirst(str_replace('_',' ',$st)).'.');
    }
    redirect('/dashboard/');
}

// Suppression d'un site du vendeur (cascade sur ses parcelles) — uniquement ses propres sites
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'supprimer_site') {
    $sid = (int) $_POST['site_id'];
    $chk = db()->prepare("SELECT nom FROM sites WHERE id=? AND vendeur_id=?"); $chk->execute([$sid, $uid]); $nom = $chk->fetchColumn();
    if ($nom !== false) {
        $nb = db()->prepare('SELECT COUNT(*) FROM terrains WHERE site_id=?'); $nb->execute([$sid]); $nb = (int) $nb->fetchColumn();
        db()->prepare('DELETE m FROM medias m JOIN terrains t ON t.id=m.terrain_id WHERE t.site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM terrains WHERE site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM plan_demandes WHERE site_id=?')->execute([$sid]);
        db()->prepare('DELETE FROM sites WHERE id=?')->execute([$sid]);
        audit('supprimer_site', ($nom ?: ('site #'.$sid)).' ('.$nb.' terrain(s))');
        flash('info', 'Site « '.($nom ?: $sid).' » supprimé avec ses '.$nb.' terrain(s).');
    } else {
        flash('erreur', "Vous ne pouvez supprimer que vos propres sites.");
    }
    redirect('/dashboard/');
}

$reservations = db()->prepare("SELECT v.*, t.titre, a.prenom a_prenom, a.nom a_nom, a.telephone a_tel,
    (SELECT methode FROM paiements p WHERE p.vente_id=v.id ORDER BY p.id DESC LIMIT 1) methode
    FROM ventes v JOIN terrains t ON t.id=v.terrain_id LEFT JOIN utilisateurs a ON a.id=v.acheteur_id
    WHERE v.vendeur_id=? AND v.statut='reservation' ORDER BY v.cree_le DESC");
$reservations->execute([$uid]); $reservations = $reservations->fetchAll();

$visites = db()->prepare("SELECT vi.*, t.titre FROM visites vi JOIN terrains t ON t.id=vi.terrain_id WHERE t.vendeur_id=? ORDER BY vi.cree_le DESC LIMIT 10");
$visites->execute([$uid]); $visites = $visites->fetchAll();

$terrains = db()->prepare("SELECT t.*, (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) photo,
    (SELECT COUNT(*) FROM messages msg WHERE msg.terrain_id=t.id) nb_msg
    FROM terrains t WHERE t.vendeur_id=? ORDER BY t.cree_le DESC");
$terrains->execute([$uid]); $terrains = $terrains->fetchAll();

$messages = db()->prepare("SELECT m.*, t.titre FROM messages m JOIN terrains t ON t.id=m.terrain_id WHERE t.vendeur_id=? ORDER BY m.cree_le DESC LIMIT 8");
$messages->execute([$uid]); $messages = $messages->fetchAll();

$sites = db()->prepare("SELECT s.*,
    (SELECT COUNT(*) FROM terrains t WHERE t.site_id=s.id) nb_total,
    (SELECT COUNT(*) FROM terrains t WHERE t.site_id=s.id AND t.statut='disponible') nb_dispo
    FROM sites s WHERE s.vendeur_id=? ORDER BY s.cree_le DESC");
$sites->execute([$uid]); $sites = $sites->fetchAll();

$totalVues = array_sum(array_column($terrains,'vues'));
$enLigne = count(array_filter($terrains, fn($t)=>$t['valide']==1));
$vendus  = count(array_filter($terrains, fn($t)=>$t['statut']==='vendu'));

dash_start($u, 'accueil');
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div><h1 class="text-2xl font-extrabold">Espace vendeur</h1><p class="text-slate-500">Gérez vos annonces et vos contacts.</p></div>
  <div class="flex gap-2">
    <a href="<?= url('/publier-site.php') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="layout-grid" class="h-4 w-4"></i>Créer un site</a>
    <a href="<?= url('/publier.php') ?>" class="flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="plus-circle" class="h-4 w-4"></i>Publier un terrain</a>
  </div>
</div>

<?php if ($sites): ?>
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 class="flex items-center gap-2 font-bold"><i data-lucide="layout-grid" class="h-5 w-5 text-brand"></i>Mes sites (lotissements)</h3>
  <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($sites as $st): ?>
      <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
        <img src="<?= e($st['image'] ?: (BASE_URL . '/assets/img/illustration-fonciere.svg')) ?>" class="h-14 w-16 rounded-lg object-cover" alt="">
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-bold"><?= e($st['nom']) ?></p>
          <p class="text-xs text-slate-500"><?= (int)$st['nb_total'] ?> parcelles · <?= (int)$st['nb_dispo'] ?> dispo</p>
          <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
            <a href="<?= url('/site.php?id='.$st['id']) ?>" title="Voir" class="grid h-7 w-7 place-items-center rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><i data-lucide="eye" class="h-3.5 w-3.5"></i></a>
            <a href="<?= url('/modifier-site.php?id='.$st['id']) ?>" title="Modifier" class="grid h-7 w-7 place-items-center rounded-lg border border-brand/30 bg-brand-50 text-brand hover:bg-brand-100 dark:bg-brand-600/15"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
            <a href="<?= url('/publier.php?site='.$st['id']) ?>" title="Ajouter une parcelle" class="grid h-7 w-7 place-items-center rounded-lg border border-trust/30 bg-trust-50 text-trust-700 hover:bg-trust-100 dark:bg-trust-600/15"><i data-lucide="plus" class="h-3.5 w-3.5"></i></a>
            <form method="post" class="inline" onsubmit="return confirm('⚠️ Supprimer le site « <?= e(addslashes($st['nom'])) ?> » ?\n\nCela supprimera AUSSI ses <?= (int)$st['nb_total'] ?> parcelle(s). Action irréversible.')">
              <?= csrf_field() ?><input type="hidden" name="do" value="supprimer_site"><input type="hidden" name="site_id" value="<?= $st['id'] ?>">
              <button title="Supprimer le site et ses parcelles" class="grid h-7 w-7 place-items-center rounded-lg border border-red-300 bg-red-50 text-red-600 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('home', count($terrains), 'Annonces', 'brand', '#terrainsSection');
  stat_card('badge-check', $enLigne, 'En ligne', 'trust', '#terrainsSection');
  stat_card('eye', $totalVues, 'Vues totales', 'brand', '#terrainsSection');
  stat_card('handshake', $vendus, 'Vendus', 'trust', '#terrainsSection');
  ?>
</div>

<?php if ($reservations): $mlabels=['wave'=>'Wave','orange_money'=>'Orange Money','free_money'=>'Free Money','visa'=>'Visa','mastercard'=>'Mastercard']; ?>
<div class="mt-6 rounded-2xl border border-amber-300 bg-amber-50 p-5 shadow-soft dark:border-amber-500/30 dark:bg-amber-900/15">
  <h3 class="flex items-center gap-2 font-bold text-amber-800 dark:text-amber-300"><i data-lucide="hand-coins" class="h-5 w-5"></i>Réservations en attente de votre confirmation <span class="rounded-full bg-amber-200 px-2 py-0.5 text-xs font-bold text-amber-800"><?= count($reservations) ?></span></h3>
  <p class="mt-1 text-xs text-amber-700 dark:text-amber-400">Confirmez uniquement après avoir <b>réellement reçu</b> l'acompte sur votre compte mobile money.</p>
  <div class="mt-3 space-y-2">
    <?php foreach ($reservations as $r): ?>
      <div class="rounded-xl border border-amber-200 bg-white p-3 dark:border-amber-500/20 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="font-semibold"><?= e($r['titre']) ?></p>
            <p class="text-xs text-slate-500">
              <?= e(trim(($r['a_prenom']??'').' '.($r['a_nom']??''))) ?><?= $r['a_tel']?' · '.e($r['a_tel']):'' ?>
              · <?= e($mlabels[$r['methode']] ?? 'Mobile Money') ?> · Réf. <?= e($r['reference']) ?>
            </p>
          </div>
          <p class="text-lg font-extrabold text-brand"><?= format_prix($r['acompte']) ?></p>
        </div>
        <div class="mt-2 flex gap-2">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reservation"><input type="hidden" name="vente_id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="confirmer">
            <button class="flex items-center gap-1.5 rounded-lg bg-trust px-3 py-1.5 text-xs font-semibold text-white hover:bg-trust-700"><i data-lucide="check" class="h-4 w-4"></i>J'ai reçu le paiement</button></form>
          <form method="post" onsubmit="return confirm('Annuler cette réservation ?')"><?= csrf_field() ?><input type="hidden" name="do" value="reservation"><input type="hidden" name="vente_id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="annuler">
            <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Annuler</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div id="terrainsSection" class="mt-6 grid scroll-mt-24 gap-6 lg:grid-cols-[1fr_320px]">
  <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
    <div class="flex items-center justify-between">
      <h3 class="font-bold">Mes terrains <span class="text-slate-400 font-normal">(<?= count($terrains) ?>)</span></h3>
      <a href="<?= url('/publier.php') ?>" class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="plus" class="h-4 w-4"></i>Ajouter</a>
    </div>
    <div class="mt-3 space-y-2">
      <?php foreach ($terrains as $t): ?>
        <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
          <img src="<?= e(image_terrain($t['photo'])) ?>" class="h-14 w-16 rounded-lg object-cover" alt="">
          <div class="min-w-0 flex-1">
            <p class="truncate font-semibold"><?= e($t['titre']) ?></p>
            <p class="text-xs text-slate-500"><?= format_prix($t['prix']) ?> · <?= (int)$t['vues'] ?> vues · <?= (int)$t['nb_msg'] ?> msg</p>
          </div>
          <form method="post" class="shrink-0">
            <?= csrf_field() ?><input type="hidden" name="do" value="statut_terrain"><input type="hidden" name="terrain_id" value="<?= $t['id'] ?>">
            <select name="statut" onchange="this.form.submit()" title="Changer le statut" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
              <?php foreach (['disponible'=>'🟢 Disponible','reserve'=>'🟡 Réservé','en_verification'=>'🔵 En vérif.','vendu'=>'🔴 Vendu'] as $k=>$v): ?>
                <option value="<?= $k ?>" <?= $t['statut']===$k?'selected':'' ?>><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <div class="flex shrink-0 items-center gap-1.5">
            <a href="<?= url('/annonce.php?id='.$t['id']) ?>" title="Voir" class="grid h-8 w-8 place-items-center rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><i data-lucide="eye" class="h-4 w-4"></i></a>
            <a href="<?= url('/modifier-annonce.php?id='.$t['id']) ?>" title="Modifier" class="grid h-8 w-8 place-items-center rounded-lg border border-brand/30 bg-brand-50 text-brand hover:bg-brand-100 dark:bg-brand-600/15"><i data-lucide="pencil" class="h-4 w-4"></i></a>
            <form method="post" action="<?= url('/actions/supprimer-terrain.php') ?>" onsubmit="return confirm('Supprimer définitivement « <?= e(addslashes($t['titre'])) ?> » ?')">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
              <button title="Supprimer" class="grid h-8 w-8 place-items-center rounded-lg border border-red-300 bg-red-50 text-red-600 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30"><i data-lucide="trash-2" class="h-4 w-4"></i></button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if(!$terrains): ?>
        <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center dark:border-slate-700">
          <p class="text-sm text-slate-500">Vous n'avez pas encore de terrain.</p>
          <a href="<?= url('/publier-choix.php') ?>" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="plus" class="h-4 w-4"></i>Publier mon premier terrain</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="space-y-6">
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="flex items-center gap-2 font-bold"><i data-lucide="mail" class="h-5 w-5 text-brand"></i>Messages reçus</h3>
      <div class="mt-3 space-y-2">
        <?php foreach ($messages as $m):
          $lien = $m['expediteur_id'] ? url('/messagerie.php?terrain='.$m['terrain_id'].'&with='.$m['expediteur_id']) : null; ?>
          <<?= $lien?'a href="'.$lien.'"':'div' ?> class="block rounded-xl bg-slate-50 p-3 dark:bg-slate-950 <?= $lien?'hover:bg-slate-100 dark:hover:bg-slate-800':'' ?>">
            <p class="text-xs font-semibold text-brand"><?= e($m['titre']) ?></p>
            <p class="text-sm"><?= e($m['contenu']) ?></p>
            <p class="mt-1 text-[11px] text-slate-400"><?= e($m['nom']) ?> · <?= time_ago($m['cree_le']) ?><?= $lien?' · Répondre →':'' ?></p>
          </<?= $lien?'a':'div' ?>>
        <?php endforeach; ?>
        <?php if(!$messages): ?><p class="text-sm text-slate-400">Aucun message.</p><?php endif; ?>
      </div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="flex items-center gap-2 font-bold"><i data-lucide="calendar-check" class="h-5 w-5 text-brand"></i>Demandes de visite</h3>
      <div class="mt-3 space-y-2">
        <?php foreach ($visites as $vi): ?>
          <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-950">
            <div class="flex items-center justify-between">
              <p class="text-xs font-semibold text-brand"><?= e($vi['titre']) ?></p>
              <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $vi['statut']==='confirmee'?'bg-trust-50 text-trust-700':($vi['statut']==='annulee'?'bg-red-50 text-red-600':'bg-amber-50 text-amber-700') ?>"><?= ucfirst($vi['statut']) ?></span>
            </div>
            <p class="mt-1 text-sm"><?= e($vi['nom']) ?> · <?= e($vi['telephone'] ?: '—') ?><?= $vi['date_souhaitee']?' · '.date('d/m/Y',strtotime($vi['date_souhaitee'])):'' ?></p>
            <?php if ($vi['message']): ?><p class="text-xs text-slate-500"><?= e($vi['message']) ?></p><?php endif; ?>
            <?php if ($vi['statut']==='demandee'): ?>
              <div class="mt-2 flex gap-2">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="visite"><input type="hidden" name="visite_id" value="<?= $vi['id'] ?>"><input type="hidden" name="statut" value="confirmee"><button class="rounded-lg bg-trust px-3 py-1 text-xs font-semibold text-white hover:bg-trust-700">Confirmer</button></form>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="visite"><input type="hidden" name="visite_id" value="<?= $vi['id'] ?>"><input type="hidden" name="statut" value="annulee"><button class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Refuser</button></form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if(!$visites): ?><p class="text-sm text-slate-400">Aucune demande de visite.</p><?php endif; ?>
      </div>
    </div>
    <?php dash_notifications($uid); ?>
  </div>
</div>
<?php dash_end(); ?>
