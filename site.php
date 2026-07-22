<?php
require_once __DIR__ . '/includes/functions.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare("SELECT s.*, u.prenom v_prenom, u.nom v_nom, u.telephone v_tel FROM sites s LEFT JOIN utilisateurs u ON u.id=s.vendeur_id WHERE s.id=?");
$stmt->execute([$id]); $s = $stmt->fetch();
if (!$s) { http_response_code(404); require __DIR__.'/includes/header.php'; echo '<div class="mx-auto max-w-3xl px-4 py-24 text-center"><h1 class="text-2xl font-bold">Site introuvable</h1><a href="'.url('/sites.php').'" class="mt-4 inline-block text-brand">← Retour aux sites</a></div>'; require __DIR__.'/includes/footer.php'; exit; }

$u = current_user();
$estProprio = $u && ((int)$s['vendeur_id'] === (int)$u['id'] || $u['role'] === 'admin');
$mode = $s['mode'] ?? 'parcelles';

// -- Gestionnaire : mise à jour rapide du statut (boutons de la carte) --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'statut_demande' && $estProprio) {
    $did = (int) $_POST['demande_id'];
    $st  = in_array($_POST['nouveau_statut'] ?? '', ['demande','reserve','vendu','refuse'], true) ? $_POST['nouveau_statut'] : 'demande';
    $chk = db()->prepare("SELECT id, user_id FROM plan_demandes WHERE id=? AND site_id=?"); $chk->execute([$did, $id]); $dr = $chk->fetch();
    if ($dr) {
        db()->prepare("UPDATE plan_demandes SET statut=? WHERE id=?")->execute([$st, $did]);
        if ($dr['user_id']) {
            $lbl = ['reserve'=>'réservée','vendu'=>'vendue','refuse'=>'libérée','demande'=>'remise en demande'][$st] ?? $st;
            notifier((int)$dr['user_id'], 'Mise à jour de votre parcelle', "Votre parcelle sur « {$s['nom']} » a été $lbl par le vendeur.", 'info', '/site.php?id='.$id);
        }
        flash('succes', 'Statut de la parcelle mis à jour.');
    }
    redirect('/site.php?id=' . $id);
}

// -- Gestionnaire : réponse détaillée du vendeur (n° parcelle + infos) --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf() && ($_POST['do'] ?? '') === 'repondre_demande' && $estProprio) {
    $did  = (int) $_POST['demande_id'];
    $num  = trim($_POST['numero_parcelle'] ?? '');
    $prix = (int) ($_POST['prix'] ?? 0);
    $surf = (int) ($_POST['superficie'] ?? 0);
    $rep  = trim($_POST['reponse'] ?? '');
    $st   = in_array($_POST['statut'] ?? '', ['demande','reserve','vendu','refuse'], true) ? $_POST['statut'] : 'demande';
    $chk  = db()->prepare("SELECT id, user_id FROM plan_demandes WHERE id=? AND site_id=?"); $chk->execute([$did, $id]); $dr = $chk->fetch();
    if ($dr) {
        db()->prepare("UPDATE plan_demandes SET numero_parcelle=?, prix=?, superficie=?, reponse=?, statut=? WHERE id=?")
           ->execute([$num, $prix ?: null, $surf ?: null, $rep, $st, $did]);
        if ($dr['user_id']) {
            $info = 'Parcelle' . ($num !== '' ? ' N° ' . $num : '') . ' sur « ' . $s['nom'] . ' »'
                  . ($prix ? ' — ' . format_prix($prix) : '') . ($surf ? ' — ' . format_superficie($surf) : '') . '.';
            notifier((int)$dr['user_id'], 'Réponse du vendeur', $info . ($rep !== '' ? ' ' . $rep : ''), 'succes', '/site.php?id='.$id);
        }
        audit('reponse_parcelle', 'demande #'.$did);
        flash('succes', 'Réponse envoyée au client (n° de parcelle et infos).');
    }
    redirect('/site.php?id=' . $id);
}

$cover = $s['image'] ?: (BASE_URL . '/assets/img/illustration-fonciere.svg');
$pageTitle = $s['nom'];

/* ---------- Données selon le mode ---------- */
if ($mode === 'plan') {
    $dq = db()->prepare("SELECT d.*, us.prenom, us.nom FROM plan_demandes d LEFT JOIN utilisateurs us ON us.id=d.user_id WHERE d.site_id=? ORDER BY d.cree_le DESC");
    $dq->execute([$id]); $demandes = $dq->fetchAll();
    $nbDem = count($demandes);
    $nbReserve = count(array_filter($demandes, fn($d)=>$d['statut']==='reserve'));
    $nbVendu   = count(array_filter($demandes, fn($d)=>$d['statut']==='vendu'));
    // points pour le JS (infos nominatives seulement pour le propriétaire)
    $planPoints = array_map(function($d) use ($estProprio, $u) {
        $mine = $u && (int)$d['user_id'] === (int)($u['id'] ?? 0);
        $pt = ['id'=>(int)$d['id'],'x'=>(float)$d['x'],'y'=>(float)$d['y'],'statut'=>$d['statut'],'mine'=>$mine];
        if ($estProprio) { $pt['nom']=trim(($d['prenom']??'').' '.($d['nom']??'')) ?: $d['nom']; $pt['tel']=$d['telephone']; $pt['message']=$d['message']; }
        if ($mine || $estProprio) {
            $pt['numero']  = $d['numero_parcelle'] ?? '';
            $pt['prixF']   = !empty($d['prix']) ? format_prix($d['prix']) : '';
            $pt['surfF']   = !empty($d['superficie']) ? format_superficie($d['superficie']) : '';
            $pt['reponse'] = $d['reponse'] ?? '';
        }
        return $pt;
    }, $demandes);
} else {
    // Comptes agrégés (exacts, indépendants de la pagination)
    $ag = db()->prepare("SELECT COUNT(*) nb, SUM(statut='disponible') dispo, SUM(statut='vendu') vendu, MIN(CASE WHEN statut='disponible' THEN prix END) prixmin FROM terrains WHERE site_id=?");
    $ag->execute([$id]); $ag = $ag->fetch();
    $nb = (int)$ag['nb']; $dispo = (int)$ag['dispo']; $vendu = (int)$ag['vendu']; $prixMin = $ag['prixmin'] ?: null;

    // Parcelles paginées (montée en charge)
    $perPage = 24; $page = max(1, (int)($_GET['page'] ?? 1)); $offset = ($page-1)*$perPage;
    $parc = db()->prepare("SELECT t.*, (SELECT url FROM medias m WHERE m.terrain_id=t.id AND m.principale=1 LIMIT 1) AS photo
                           FROM terrains t WHERE t.site_id=? ORDER BY t.statut, t.prix
                           /* l'ENUM statut est declare dans l'ordre disponible,reserve,en_verification,vendu :
                              trier sur la colonne donne le meme resultat que FIELD() mais utilise l'index
                              idx_site_statut_prix (pas de filesort sur 10 000 parcelles) */
                           LIMIT $perPage OFFSET $offset");
    $parc->execute([$id]); $parcelles = $parc->fetchAll();

    // Points de la carte : limités pour ne pas surcharger le navigateur
    $statutLbl = ['disponible'=>'🟢 Disponible','reserve'=>'🟡 Réservé','en_verification'=>'🔵 En vérification','vendu'=>'🔴 Vendu — indisponible'];
    $ptq = db()->prepare("SELECT id,titre,prix,superficie,statut,latitude,longitude FROM terrains WHERE site_id=? AND latitude IS NOT NULL LIMIT 500");
    $ptq->execute([$id]);
    $points = array_map(fn($p) => [
        'id'=>(int)$p['id'],'titre'=>$p['titre'],'prix'=>format_prix($p['prix']),'superficie'=>format_superficie($p['superficie']),
        'statut'=>$p['statut'],'statutLabel'=>$statutLbl[$p['statut']] ?? $p['statut'],'dispo'=>$p['statut']==='disponible',
        'lat'=>(float)$p['latitude'],'lng'=>(float)$p['longitude'],'url'=>url('/annonce.php?id='.$p['id']),
    ], $ptq->fetchAll());
}

require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
  <nav class="mb-4 flex items-center gap-1.5 text-sm text-slate-500">
    <a href="<?= url('/') ?>" class="hover:text-brand">Accueil</a><i data-lucide="chevron-right" class="h-4 w-4"></i>
    <a href="<?= url('/sites.php') ?>" class="hover:text-brand">Sites</a><i data-lucide="chevron-right" class="h-4 w-4"></i>
    <span class="text-slate-700 dark:text-slate-300"><?= e($s['nom']) ?></span>
  </nav>

  <!-- En-tete compact -->
  <div class="mb-4">
    <span class="inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white"><i data-lucide="layout-grid" class="h-3.5 w-3.5"></i>Lotissement · Réf. <?= e($s['reference']) ?><?= $mode==='plan'?' · Plan interactif':'' ?></span>
    <h1 class="mt-2 text-3xl font-extrabold"><?= e($s['nom']) ?></h1>
    <p class="mt-1 flex items-center gap-1.5 text-slate-500"><i data-lucide="map-pin" class="h-4 w-4"></i><?= e("{$s['quartier']}, {$s['commune']}, {$s['region']}") ?></p>
  </div>

  <!-- ===== MÉDIA (image + vidéo) + CARTE, côte à côte, même hauteur ===== -->
  <?php $sYt = !empty($s['video']) ? youtube_id($s['video']) : null; ?>
  <div class="grid gap-4 lg:grid-cols-2 lg:items-stretch">
    <!-- Média du site -->
    <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-3 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <?php if ($mode === 'plan'): ?>
        <div class="relative min-h-[240px] flex-1 overflow-hidden rounded-xl bg-black">
          <?php if (!empty($s['video'])): ?>
            <?php if ($sYt): ?><iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/<?= e($sYt) ?>?rel=0" title="Vidéo" frameborder="0" allow="encrypted-media; picture-in-picture" allowfullscreen></iframe>
            <?php else: ?><video class="absolute inset-0 h-full w-full object-cover" src="<?= e($s['video']) ?>" controls preload="metadata"></video><?php endif; ?>
          <?php else: ?>
            <img src="<?= e($cover) ?>" alt="<?= e($s['nom']) ?>" class="absolute inset-0 h-full w-full object-cover">
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="grid min-h-[240px] flex-1 gap-2 <?= !empty($s['video']) ? 'grid-cols-2' : '' ?>">
          <div class="relative overflow-hidden rounded-xl bg-black">
            <img src="<?= e($cover) ?>" alt="<?= e($s['nom']) ?>" class="absolute inset-0 h-full w-full object-cover">
          </div>
          <?php if (!empty($s['video'])): ?>
          <div class="relative overflow-hidden rounded-xl bg-black">
            <?php if ($sYt): ?><iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/<?= e($sYt) ?>?rel=0" title="Vidéo" frameborder="0" allow="encrypted-media; picture-in-picture" allowfullscreen></iframe>
            <?php else: ?><video class="absolute inset-0 h-full w-full object-cover" src="<?= e($s['video']) ?>" controls preload="metadata"></video><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Carte / Plan interactif -->
    <div class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-center justify-between gap-2 px-3 pt-3">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-400"><?= $mode==='plan'?'Plan interactif — cliquez sur une parcelle':'Localisation' ?></p>
        <?php if ($mode==='plan'): ?>
        <div class="flex gap-2 text-[11px]"><span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-trust"></span>Libre</span><span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Réservée</span><span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-red-500"></span>Vendue</span></div>
        <?php endif; ?>
      </div>
      <div id="<?= $mode==='plan'?'plan':'map' ?>" class="mt-2 min-h-[280px] w-full flex-1 <?= $mode==='plan'?'bg-slate-100 dark:bg-slate-950':'' ?>"></div>
    </div>
  </div>

  <!-- Stats (cliquables pour filtrer les parcelles) -->
  <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <?php
    $cards = $mode==='plan'
      ? [['map','Mode','Plan interactif','brand',null],['mouse-pointer-click','Demandes',$nbDem,'trust',null],['bookmark','Réservées',$nbReserve,'brand',null],['handshake','Vendues',$nbVendu,'trust',null]]
      : [['layers','Parcelles',$nb,'brand','all'],['check-circle','Disponibles',$dispo,'trust','disponible'],['handshake','Vendues',$vendu,'brand','vendu'],['coins','À partir de',$prixMin?format_prix($prixMin):'—','trust','all']];
    foreach ($cards as [$ic,$lb,$vl,$c,$filtre]):
      $clic = $filtre !== null; ?>
      <?php if ($clic): ?>
      <button type="button" data-statcard onclick="filtrerParcelles('<?= $filtre ?>', this)" class="rounded-2xl border border-slate-200 bg-white p-4 text-left transition hover:-translate-y-0.5 hover:border-brand hover:shadow-card dark:border-slate-800 dark:bg-slate-900">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-<?= $c ?>-50 text-<?= $c ?>-600 dark:bg-<?= $c ?>-600/15"><i data-lucide="<?= $ic ?>" class="h-5 w-5"></i></span>
        <p class="mt-2 text-lg font-extrabold"><?= is_string($vl)?e($vl):$vl ?></p>
        <p class="text-xs text-slate-500"><?= $lb ?> <span class="text-[10px] text-brand">▸ filtrer</span></p>
      </button>
      <?php else: ?>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-<?= $c ?>-50 text-<?= $c ?>-600 dark:bg-<?= $c ?>-600/15"><i data-lucide="<?= $ic ?>" class="h-5 w-5"></i></span>
        <p class="mt-2 text-lg font-extrabold"><?= is_string($vl)?e($vl):$vl ?></p>
        <p class="text-xs text-slate-500"><?= $lb ?></p>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_360px]">
    <div>
      <h2 class="text-xl font-bold">À propos du site</h2>
      <p class="mt-2 leading-relaxed text-slate-600 dark:text-slate-300"><?= nl2br(e($s['description'])) ?></p>

      <?php if ($mode === 'plan'): ?>
        <?php if (!$estProprio): ?>
        <p class="mt-4 flex items-start gap-2 rounded-xl bg-brand-50 p-3 text-xs text-brand-700 dark:bg-brand-600/10 dark:text-brand-200"><i data-lucide="hand" class="h-4 w-4 shrink-0"></i><span>Zoomez sur le plan ci-dessus, puis <b>cliquez sur une parcelle libre</b> pour la commander. Le vendeur vous répondra.</span></p>
        <?php endif; ?>
        <?php if ($estProprio && $demandes): ?>
        <h3 class="mt-6 font-bold">Demandes reçues (<?= $nbDem ?>)</h3>
        <div class="mt-3 space-y-2">
          <?php $ch2='w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950'; ?>
          <?php foreach ($demandes as $d): $col=['demande'=>'trust','reserve'=>'amber','vendu'=>'red','refuse'=>'slate'][$d['statut']]??'slate'; ?>
            <div class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="font-semibold"><?= e(trim(($d['prenom']??'').' '.($d['nom']??''))) ?: 'Client' ?> <span class="text-xs font-normal text-slate-400">· <?= e($d['telephone']?:'—') ?></span></p>
                  <?php if ($d['message']): ?><p class="text-xs text-slate-500">« <?= e($d['message']) ?> »</p><?php endif; ?>
                  <p class="text-[11px] text-slate-400">Position : <?= round($d['x'],1) ?>% / <?= round($d['y'],1) ?>%<?= $d['numero_parcelle']?' · Parcelle N° '.e($d['numero_parcelle']):'' ?> · <?= time_ago($d['cree_le']) ?></p>
                </div>
                <div class="flex items-center gap-2">
                  <span class="rounded-full bg-<?= $col ?>-100 px-2 py-0.5 text-xs font-semibold text-<?= $col ?>-700"><?= ucfirst($d['statut']) ?></span>
                  <button type="button" onclick="document.getElementById('rep<?= $d['id'] ?>').classList.toggle('hidden')" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Répondre</button>
                </div>
              </div>
              <form method="post" id="rep<?= $d['id'] ?>" class="mt-3 hidden border-t border-slate-100 pt-3 dark:border-slate-800">
                <?= csrf_field() ?><input type="hidden" name="do" value="repondre_demande"><input type="hidden" name="demande_id" value="<?= $d['id'] ?>">
                <div class="grid gap-2 sm:grid-cols-3">
                  <div><label class="mb-1 block text-xs font-semibold">N° de parcelle</label><input name="numero_parcelle" value="<?= e($d['numero_parcelle']) ?>" placeholder="Ex : B-142" class="<?= $ch2 ?>"></div>
                  <div><label class="mb-1 block text-xs font-semibold">Prix (FCFA)</label><input type="number" name="prix" value="<?= (int)$d['prix']?:'' ?>" class="<?= $ch2 ?>"></div>
                  <div><label class="mb-1 block text-xs font-semibold">Superficie (m²)</label><input type="number" name="superficie" value="<?= (int)$d['superficie']?:'' ?>" class="<?= $ch2 ?>"></div>
                </div>
                <div class="mt-2"><label class="mb-1 block text-xs font-semibold">Réponse / informations</label><textarea name="reponse" rows="2" class="<?= $ch2 ?>" placeholder="Ex : Parcelle d'angle viabilisée, titre foncier disponible…"><?= e($d['reponse']) ?></textarea></div>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                  <label class="text-xs font-semibold">Statut :</label>
                  <select name="statut" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-950">
                    <?php foreach (['demande'=>'Demande','reserve'=>'Réservée','vendu'=>'Vendue','refuse'=>'Libérée'] as $k=>$v): ?><option value="<?= $k ?>" <?= $d['statut']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
                  </select>
                  <button class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="send" class="h-3.5 w-3.5"></i>Envoyer la réponse au client</button>
                </div>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

      <?php else: ?>
        <!-- ===== PARCELLES INDIVIDUELLES ===== -->
        <div id="parcellesSection" class="mt-6 flex flex-wrap items-center justify-between gap-2 scroll-mt-24">
          <h2 class="text-xl font-bold">Parcelles <span class="text-slate-400 font-normal">(<span id="parcVisibles"><?= $nb ?></span>/<?= $nb ?>)</span></h2>
          <button type="button" onclick="filtrerParcelles('all', null)" class="hidden rounded-lg border border-slate-300 px-3 py-1 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" id="btnResetFiltre"><i data-lucide="rotate-ccw" class="inline h-3.5 w-3.5"></i> Tout afficher</button>
        </div>
        <div class="mt-4 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
          <?php foreach ($parcelles as $t): ?>
            <div data-parcelle data-statut="<?= e($t['statut']) ?>"><?php require __DIR__ . '/includes/land_card.php'; ?></div>
          <?php endforeach; ?>
          <?php if (!$parcelles): ?><p class="text-sm text-slate-400">Aucune parcelle pour l'instant.</p><?php endif; ?>
        </div>
        <p id="aucuneParcelle" class="mt-4 hidden text-sm text-slate-400">Aucune parcelle ne correspond à ce filtre.</p>
        <?= pagination($page, $nb, $perPage, ['id'=>$id]) ?>
      <?php endif; ?>
    </div>

    <!-- Sidebar contact -->
    <aside class="h-fit lg:sticky lg:top-24">
      <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500">Contact du site</p>
        <div class="mt-3 flex items-center gap-3">
          <span class="grid h-12 w-12 place-items-center rounded-full bg-gradient-to-br from-brand to-trust text-lg font-bold text-white"><?= strtoupper(substr($s['v_prenom']??'S',0,1)) ?></span>
          <div><p class="font-bold"><?= e(trim(($s['v_prenom']??'').' '.($s['v_nom']??'Vendeur'))) ?></p><p class="text-xs text-slate-400">Gestionnaire du site</p></div>
        </div>
        <?php if (!empty($s['v_tel'])): $msgWa = "Bonjour, je suis intéressé par une parcelle du site « {$s['nom']} » ({$s['reference']}) sur SECURSUUF."; ?>
        <div class="mt-4 grid grid-cols-3 gap-2">
          <a href="tel:<?= e(tel_appel($s['v_tel'])) ?>" class="flex flex-col items-center gap-1 rounded-xl border border-slate-200 py-2.5 text-xs font-semibold hover:border-brand hover:bg-brand-50 dark:border-slate-700"><i data-lucide="phone" class="h-5 w-5 text-brand"></i>Appeler</a>
          <a href="sms:<?= e(tel_appel($s['v_tel'])) ?>?body=<?= rawurlencode($msgWa) ?>" class="flex flex-col items-center gap-1 rounded-xl border border-slate-200 py-2.5 text-xs font-semibold hover:border-brand hover:bg-brand-50 dark:border-slate-700"><i data-lucide="message-square" class="h-5 w-5 text-brand"></i>SMS</a>
          <a href="<?= e(lien_whatsapp($s['v_tel'], $msgWa)) ?>" target="_blank" rel="noopener" class="flex flex-col items-center gap-1 rounded-xl border border-trust/30 bg-trust-50 py-2.5 text-xs font-semibold text-trust-700 dark:bg-trust-600/15"><i data-lucide="message-circle" class="h-5 w-5"></i>WhatsApp</a>
        </div>
        <p class="mt-2 text-center text-xs text-slate-400"><i data-lucide="phone" class="inline h-3.5 w-3.5"></i> <?= e($s['v_tel']) ?></p>
        <?php endif; ?>
        <?php if ($estProprio): ?>
        <a href="<?= url('/publier.php?site='.$id) ?>" class="mt-4 flex items-center justify-center gap-2 rounded-xl border border-slate-300 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="plus" class="h-4 w-4"></i>Ajouter une parcelle</a>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</section>

<?php if ($estProprio): ?>
<form method="post" id="formStatut" class="hidden"><?= csrf_field() ?><input type="hidden" name="do" value="statut_demande"><input type="hidden" name="demande_id"><input type="hidden" name="nouveau_statut"></form>
<?php endif; ?>

<?php if ($mode === 'plan'): ?>
<script>
const planUrl = <?= json_encode($cover) ?>;
const estProprio = <?= $estProprio ? 'true':'false' ?>;
const estConnecte = <?= $u ? 'true':'false' ?>;
const siteId = <?= $id ?>;
const csrf = <?= json_encode(csrf_token()) ?>;
const loginUrl = <?= json_encode(url('/connexion.php?next=' . BASE_URL . '/site.php?id=' . $id)) ?>;
const demandes = <?= json_encode(array_values($planPoints), JSON_UNESCAPED_UNICODE) ?>;
const actionUrl = <?= json_encode(url('/actions/demande-parcelle.php')) ?>;

function couleur(st){ return st==='vendu'?'#ef4444':(st==='reserve'?'#f59e0b':(st==='refuse'?'#94a3b8':'#16a34a')); }
function label(st){ return {demande:'🟢 Libre (demande en cours)',reserve:'🟡 Réservée',vendu:'🔴 Vendue',refuse:'Libérée'}[st]||st; }
function majDemande(id,st){ const f=document.getElementById('formStatut'); f.demande_id.value=id; f.nouveau_statut.value=st; f.submit(); }
function esc(s){ return (s==null?'':String(s)).replace(/[&<>"]/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
function ouvrirReponse(id){ location.hash='rep'+id; const el=document.getElementById('rep'+id); if(el){ el.classList.remove('hidden'); el.scrollIntoView({block:'center'}); } }

document.addEventListener('DOMContentLoaded', function(){
  const img = new Image();
  img.onload = function(){
    const W = img.naturalWidth || 1000, H = img.naturalHeight || 700;
    const map = L.map('plan', {crs: L.CRS.Simple, minZoom:-4, maxZoom:3});
    const bounds = [[0,0],[H,W]];
    L.imageOverlay(planUrl, bounds).addTo(map);
    map.fitBounds(bounds);
    map.setMaxBounds(map.getBounds().pad(0.5));
    const toLatLng = (x,y) => [H - (y/100*H), x/100*W];
    const toPct = ll => ({ x: Math.max(0,Math.min(100, ll.lng/W*100)), y: Math.max(0,Math.min(100,(H-ll.lat)/H*100)) });

    demandes.forEach(d=>{
      const icon = L.divIcon({className:'',html:`<div style="width:20px;height:20px;border-radius:50%;background:${couleur(d.statut)};border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>`,iconSize:[20,20],iconAnchor:[10,10]});
      const m = L.marker(toLatLng(d.x,d.y),{icon}).addTo(map);
      const numLine = d.numero ? `<div style="font-size:13px;font-weight:800;color:#0C2340;margin-top:3px">Parcelle N° ${esc(d.numero)}</div>` : '';
      const infoLine = (d.prixF||d.surfF) ? `<div style="font-size:12px">${esc(d.prixF||'')}${d.surfF?(' · '+esc(d.surfF)):''}</div>` : '';
      let html = `<div style="min-width:170px"><div style="font-weight:700">${d.numero?('Parcelle N° '+esc(d.numero)):'Parcelle'}</div><div style="font-size:12px;color:#64748b">${label(d.statut)}</div>`;
      if (estProprio){
        if (d.nom) html += `<div style="font-size:12px;margin-top:3px">${esc(d.nom)}${d.tel?(' · '+esc(d.tel)):''}</div>`;
        if (d.message) html += `<div style="font-size:12px;color:#64748b">« ${esc(d.message)} »</div>`;
        html += infoLine;
        html += `<button onclick="ouvrirReponse(${d.id})" style="margin-top:6px;width:100%;background:#0C2340;color:#fff;border:none;padding:6px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer">Répondre (n° + infos)</button>`;
        html += `<div style="display:flex;gap:4px;margin-top:4px">
          <button onclick="majDemande(${d.id},'reserve')" style="flex:1;background:#f59e0b;color:#fff;border:none;padding:5px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer">Réserver</button>
          <button onclick="majDemande(${d.id},'vendu')" style="flex:1;background:#ef4444;color:#fff;border:none;padding:5px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer">Vendu</button>
          <button onclick="majDemande(${d.id},'refuse')" style="flex:1;background:#64748b;color:#fff;border:none;padding:5px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer">Libérer</button></div>`;
      } else if (d.mine){
        html += `<div style="font-size:11px;color:#16a34a;margin-top:3px">✔ Votre demande</div>`;
        html += numLine + infoLine;
        if (d.reponse) html += `<div style="font-size:12px;color:#334155;margin-top:3px;padding:5px;background:#f1f5f9;border-radius:6px">${esc(d.reponse)}</div>`;
      }
      html += `</div>`;
      m.bindPopup(html);
    });

    map.on('click', function(e){
      if (estProprio) return;
      if (!estConnecte){ if(confirm('Connectez-vous pour commander une parcelle sur le plan.')) location.href=loginUrl; return; }
      const p = toPct(e.latlng);
      const html = `<form method="post" action="${actionUrl}" style="min-width:210px">
        <input type="hidden" name="csrf" value="${csrf}">
        <input type="hidden" name="site_id" value="${siteId}">
        <input type="hidden" name="x" value="${p.x.toFixed(3)}">
        <input type="hidden" name="y" value="${p.y.toFixed(3)}">
        <div style="font-weight:700;margin-bottom:4px">Commander cette parcelle</div>
        <div style="font-size:11px;color:#64748b;margin-bottom:4px">Position ${p.x.toFixed(1)}% / ${p.y.toFixed(1)}%</div>
        <textarea name="message" rows="2" placeholder="Un message (facultatif)" style="width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:8px;padding:6px;font-size:12px"></textarea>
        <button style="margin-top:6px;width:100%;background:#16a34a;color:#fff;border:none;padding:8px;border-radius:8px;font-weight:700;font-size:12px;cursor:pointer">Envoyer la demande</button>
      </form>`;
      L.popup({maxWidth:260}).setLatLng(e.latlng).setContent(html).openOn(map);
    });
    setTimeout(function(){ map.invalidateSize(); }, 250);
  };
  img.onerror = function(){ document.getElementById('plan').innerHTML = '<div style="display:grid;place-items:center;height:100%;color:#94a3b8;font-size:14px">Plan indisponible</div>'; };
  img.src = planUrl;
});
</script>
<?php else: ?>
<script>
function filtrerParcelles(f, btn){
  let visibles = 0;
  document.querySelectorAll('[data-parcelle]').forEach(el=>{
    const ok = (f === 'all' || el.dataset.statut === f);
    el.style.display = ok ? '' : 'none';
    if (ok) visibles++;
  });
  const cpt = document.getElementById('parcVisibles'); if (cpt) cpt.textContent = visibles;
  document.querySelectorAll('[data-statcard]').forEach(c=>c.classList.remove('ring-2','ring-brand'));
  if (btn) btn.classList.add('ring-2','ring-brand');
  document.getElementById('btnResetFiltre')?.classList.toggle('hidden', f === 'all');
  document.getElementById('aucuneParcelle')?.classList.toggle('hidden', visibles > 0);
  document.getElementById('parcellesSection')?.scrollIntoView({behavior:'smooth', block:'start'});
}
const points = <?= json_encode(array_values($points), JSON_UNESCAPED_UNICODE) ?>;
document.addEventListener('DOMContentLoaded', function(){
  const map = L.map('map', {scrollWheelZoom:false}).setView([<?= (float)$s['latitude'] ?>, <?= (float)$s['longitude'] ?>], 15);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© OpenStreetMap'}).addTo(map);
  const grp=[];
  points.forEach(p=>{
    const cls = p.statut==='vendu'?'vendu':(p.statut==='reserve'?'reserve':'');
    const icon = L.divIcon({className:'',html:`<div class="terra-pin ${cls}"><span>◆</span></div>`,iconSize:[38,38],iconAnchor:[19,38]});
    const m=L.marker([p.lat,p.lng],{icon}).addTo(map);
    const action = p.dispo
      ? `<a href="${p.url}" style="display:block;margin-top:6px;text-align:center;background:#0C2340;color:#fff;padding:6px;border-radius:8px;font-weight:700;font-size:12px;text-decoration:none">Voir / Réserver</a>`
      : `<div style="margin-top:6px;text-align:center;background:#e2e8f0;color:#64748b;padding:6px;border-radius:8px;font-weight:700;font-size:12px">Non disponible</div>`;
    m.bindPopup(`<div style="width:190px"><div style="font-weight:800;color:#0C2340">${p.prix}</div><div style="font-weight:700;font-size:13px">${p.titre}</div><div style="font-size:12px;color:#64748b">${p.superficie}</div><div style="font-size:12px;font-weight:700;margin-top:2px">${p.statutLabel}</div>${action}</div>`);
    grp.push(m);
  });
  if (grp.length) map.fitBounds(L.featureGroup(grp).getBounds().pad(0.3));
  setTimeout(function(){ map.invalidateSize(); }, 250);
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
