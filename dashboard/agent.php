<?php
require_once __DIR__ . '/common.php';
require_role('agent', 'admin', 'vendeur');   // l'admin (tous droits) et un vendeur orienté peuvent aussi traiter
$u = current_user();
$uid = (int) $u['id'];
$isAdmin = has_role('admin');
$qualite = $isAdmin ? '(Administrateur vérificateur)' : (has_role('vendeur') ? '(Vendeur vérificateur)' : '(Agent assermenté)');

// -- Actions -- (l'admin peut agir sur n'importe quel dossier ; les autres sur les leurs)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $vid = (int) ($_POST['verification_id'] ?? 0);
    if ($isAdmin) { $chk = db()->prepare('SELECT * FROM verifications WHERE id=?'); $chk->execute([$vid]); }
    else { $chk = db()->prepare('SELECT * FROM verifications WHERE id=? AND agent_id=?'); $chk->execute([$vid,$uid]); }
    $v = $chk->fetch();
    if ($v) {
        if ($isAdmin && ($_POST['do'] ?? '') === 'confirmer_paiement') {
            // Paiement en attente à encaisser (acompte au démarrage OU solde à la fin)
            $pq = db()->prepare("SELECT * FROM paiements WHERE verification_id=? AND statut='en_attente' ORDER BY id DESC LIMIT 1");
            $pq->execute([$vid]); $pen = $pq->fetch();
            if ($pen) {
                db()->prepare("UPDATE paiements SET statut='reussi' WHERE id=?")->execute([$pen['id']]);
                $estSolde = str_starts_with((string)$pen['objet'], 'Solde');
                $recu = format_prix((int)$pen['montant']);
                $mot  = trim($_POST['message_client'] ?? '');

                if ($estSolde) {
                    // Solde (50 %) réglé après finalisation → dossier soldé, aucune ré-assignation
                    if ($mot === '') { $mot = "Nous confirmons la réception du solde. Votre dossier est intégralement réglé, merci de votre confiance."; }
                    if ($v['user_id']) notifier((int)$v['user_id'], 'Solde bien reçu', "Nous avons bien reçu le solde de $recu pour le dossier {$v['reference']}. " . $mot, 'succes', '/suivi.php?ref='.$v['reference']);
                    audit('solde_verification_confirme', $v['reference']);
                    flash('succes', 'Solde confirmé. Le dossier ' . $v['reference'] . ' est intégralement réglé.');
                } else {
                    // Acompte (50 %) → on assigne l'agent le moins chargé et on lance le traitement
                    $agentAuto = $v['agent_id'] ?: db()->query("SELECT u.id FROM utilisateurs u
                        LEFT JOIN verifications vv ON vv.agent_id=u.id AND vv.statut IN ('assigne','mission')
                        WHERE u.role='agent' AND u.actif=1 GROUP BY u.id ORDER BY COUNT(vv.id) ASC LIMIT 1")->fetchColumn();
                    db()->prepare("UPDATE verifications SET statut='assigne', etape=3, agent_id=? WHERE id=?")->execute([$agentAuto ?: null, $vid]);
                    if ($agentAuto) notifier((int)$agentAuto, 'Nouveau dossier assigné', "Le dossier {$v['reference']} (acompte confirmé) vous est assigné.", 'verification', '/dashboard/documents.php');
                    if ($mot === '') { $mot = "Nous confirmons la bonne réception de votre acompte. Votre dossier est pris en charge et sera traité avec le plus grand soin. Le solde de " . format_prix(VERIF_SOLDE) . " sera à régler après la finalisation."; }
                    if ($v['user_id']) notifier((int)$v['user_id'], 'Acompte bien reçu', "Nous avons bien reçu votre acompte de $recu (50%) pour le dossier {$v['reference']}. " . $mot, 'succes', '/suivi.php?ref='.$v['reference']);
                    audit('acompte_verification_confirme', $v['reference']);
                    flash('succes', 'Acompte confirmé et client notifié. Le dossier ' . $v['reference'] . ' est lancé' . ($agentAuto ? ' et assigné.' : ' (aucun agent disponible, à orienter manuellement).'));
                }
            }
        } elseif (($_POST['do'] ?? '') === 'accepter') {
            db()->prepare("UPDATE verifications SET statut='mission', etape=3, agent_id=COALESCE(agent_id, ?) WHERE id=?")->execute([$uid, $vid]);
            flash('succes','Mission acceptée. Bonne visite terrain !');
        } elseif (($_POST['do'] ?? '') === 'rapport') {
            $resultat = in_array($_POST['resultat']??'', ['conforme','complement','incoherence','litige'], true) ? $_POST['resultat'] : 'conforme';
            $contenu  = trim($_POST['contenu'] ?? '');
            $limites  = isset($_POST['limites_ok']) ? 1 : 0;
            $gps      = isset($_POST['gps_confirme']) ? 1 : 0;
            db()->prepare('INSERT INTO rapports (verification_id,agent_id,contenu,resultat,limites_ok,gps_confirme,signature,signe_le) VALUES (?,?,?,?,?,?,?,NOW())')
               ->execute([$vid,$uid,$contenu,$resultat,$limites,$gps, trim($u['prenom'].' '.$u['nom']).' '.$qualite]);
            db()->prepare("UPDATE verifications SET statut='termine', etape=5, resultat=?, agent_id=COALESCE(agent_id, ?) WHERE id=?")->execute([$resultat,$uid,$vid]);
            // Finalisation → génère le solde (50 %) à régler, s'il n'existe pas déjà
            $dejaSolde = db()->prepare("SELECT COUNT(*) FROM paiements WHERE verification_id=? AND objet LIKE 'Solde%'");
            $dejaSolde->execute([$vid]);
            if (!(int)$dejaSolde->fetchColumn()) {
                $methodeAc = db()->prepare("SELECT methode FROM paiements WHERE verification_id=? ORDER BY id LIMIT 1");
                $methodeAc->execute([$vid]);
                $methodeSolde = $methodeAc->fetchColumn() ?: 'wave';
                db()->prepare('INSERT INTO paiements (reference,user_id,verification_id,montant,methode,statut,objet) VALUES (?,?,?,?,?,?,?)')
                    ->execute([generer_reference('PAY'), $v['user_id'] ?: null, $vid, VERIF_SOLDE, $methodeSolde, 'en_attente', 'Solde 50% - vérification ' . $v['reference']]);
            }
            if ($v['user_id']) notifier((int)$v['user_id'],'Vérification finalisée',"Votre dossier {$v['reference']} est finalisé (résultat ".strtoupper($resultat)."). Il reste à régler le solde de ".format_prix(VERIF_SOLDE)." (50%) pour clôturer votre dossier.",'verification','/suivi.php?ref='.$v['reference']);
            audit('rapport_verification', $v['reference']);
            flash('succes','Rapport signé. Le solde (50%) a été généré pour le client.');
        } elseif (($_POST['do'] ?? '') === 'envoyer_rapport') {
            // L'agent en charge (ou l'admin) transmet le rapport signe au client
            $rq = db()->prepare('SELECT id, envoye_le FROM rapports WHERE verification_id=? ORDER BY id DESC LIMIT 1');
            $rq->execute([$vid]); $rap = $rq->fetch();
            if (!$rap) {
                flash('erreur', 'Aucun rapport signé pour ce dossier : rédigez-le d\'abord.');
            } elseif (empty($v['user_id'])) {
                flash('erreur', 'Ce dossier n\'est rattaché à aucun compte client : transmettez le PDF par WhatsApp ou email.');
            } else {
                $renvoi = !empty($rap['envoye_le']);
                db()->prepare('UPDATE rapports SET envoye_le=NOW() WHERE id=?')->execute([$rap['id']]);
                notifier((int) $v['user_id'],
                    'Votre rapport de vérification est disponible',
                    'Le rapport du dossier ' . $v['reference'] . ' (' . ($v['localisation'] ?: 'votre terrain') . ') vous a été transmis. Vous pouvez le consulter et le télécharger.',
                    'verification', '/suivi.php?ref=' . $v['reference']);
                audit($renvoi ? 'renvoi_rapport' : 'envoi_rapport', $v['reference']);
                flash('succes', ($renvoi ? 'Rapport renvoyé' : 'Rapport envoyé') . ' au client. Il le verra dès sa prochaine connexion.');
            }
        } elseif ($isAdmin && ($_POST['do'] ?? '') === 'reassigner') {
            // Changer la personne qui suit le dossier (agent OU vendeur OU admin)
            $newId = (int) ($_POST['assigne_a'] ?? 0);
            $q = db()->prepare("SELECT id, prenom, nom, role FROM utilisateurs WHERE id=? AND role IN ('agent','vendeur','admin')");
            $q->execute([$newId]); $cible = $q->fetch();
            if ($cible) {
                $etape = max(3, (int)$v['etape']);
                $st = in_array($v['statut'], ['nouveau','analyse'], true) ? 'assigne' : $v['statut'];
                db()->prepare("UPDATE verifications SET agent_id=?, statut=?, etape=? WHERE id=?")->execute([$newId, $st, $etape, $vid]);
                $nd = db()->prepare('SELECT COUNT(*) FROM documents WHERE verification_id=?'); $nd->execute([$vid]); $nd = (int) $nd->fetchColumn();
                notifier($newId, 'Nouveau dossier à vérifier : ' . $v['reference'],
                    "Ce dossier vous a été confié" . ($nd ? " ($nd document" . ($nd > 1 ? 's' : '') . ' à examiner)' : '') . '. Cliquez pour ouvrir les documents.',
                    'verification', '/dashboard/documents.php');
                if ($v['user_id']) notifier((int)$v['user_id'],'Votre dossier avance',"Le dossier {$v['reference']} est pris en charge par {$cible['prenom']} {$cible['nom']}.",'verification','/suivi.php?ref='.$v['reference']);
                audit('reassignation_verification', $v['reference'].' → '.$cible['prenom'].' '.$cible['nom']);
                flash('succes','Dossier confié à '.$cible['prenom'].' '.$cible['nom'].'.');
            } else {
                flash('erreur','Personne cible introuvable.');
            }
        } elseif ($isAdmin && ($_POST['do'] ?? '') === 'annuler') {
            db()->prepare("UPDATE verifications SET statut='annule' WHERE id=?")->execute([$vid]);
            if ($v['user_id']) notifier((int)$v['user_id'],'Dossier annulé',"Votre dossier {$v['reference']} a été annulé par l'administrateur. Contactez-nous pour plus d'informations.",'alerte','/suivi.php?ref='.$v['reference']);
            audit('annulation_verification', $v['reference']);
            flash('succes','Dossier '.$v['reference'].' annulé.');
        } elseif ($isAdmin && ($_POST['do'] ?? '') === 'supprimer_verif') {
            db()->prepare('DELETE FROM rapports WHERE verification_id=?')->execute([$vid]);
            db()->prepare('DELETE FROM documents WHERE verification_id=?')->execute([$vid]);
            db()->prepare('DELETE FROM verifications WHERE id=?')->execute([$vid]);
            audit('suppression_verification', $v['reference']);
            flash('succes','Dossier '.$v['reference'].' supprimé définitivement.');
        }
    }
    redirect('/dashboard/');
}

// Liste des personnes pouvant suivre un dossier (pour la réassignation admin)
$affectables = $isAdmin
    ? db()->query("SELECT id, prenom, nom, role FROM utilisateurs WHERE role IN ('agent','vendeur','admin') AND actif=1 ORDER BY FIELD(role,'agent','vendeur','admin'), prenom")->fetchAll()
    : [];
// Table id → nom pour afficher le responsable de chaque dossier
$userMap = [];
foreach (db()->query("SELECT id, prenom, nom, role FROM utilisateurs")->fetchAll() as $uu) {
    $userMap[(int)$uu['id']] = $uu['prenom'].' '.$uu['nom'].' ('.role_label($uu['role']).')';
}

// Montee en charge : dossiers pagines + compteurs calcules en base (pas sur la page courante)
$perPage = 20; $page = max(1, (int) ($_GET['page'] ?? 1)); $offset = ($page - 1) * $perPage;
$ordre = "ORDER BY FIELD(v.statut,'nouveau','analyse','assigne','mission','administratif','termine','annule'), v.cree_le DESC";
// On joint le compte client pour afficher le proprietaire du dossier
$champs = "SELECT v.*, cl.prenom c_prenom, cl.nom c_nom, cl.telephone c_tel, cl.email c_email
           FROM verifications v LEFT JOIN utilisateurs cl ON cl.id = v.user_id";
if ($isAdmin) {
    $total = (int) db()->query('SELECT COUNT(*) FROM verifications')->fetchColumn();
    $agg   = db()->query("SELECT
        SUM(statut IN ('assigne','mission','administratif')) enCours,
        SUM(statut='termine') terminees FROM verifications")->fetch();
    $missions = db()->query("$champs $ordre LIMIT $perPage OFFSET $offset")->fetchAll();
} else {
    $c = db()->prepare('SELECT COUNT(*) FROM verifications WHERE agent_id=?'); $c->execute([$uid]);
    $total = (int) $c->fetchColumn();
    $a = db()->prepare("SELECT
        SUM(statut IN ('assigne','mission','administratif')) enCours,
        SUM(statut='termine') terminees FROM verifications WHERE agent_id=?");
    $a->execute([$uid]); $agg = $a->fetch();
    $m = db()->prepare("$champs WHERE v.agent_id=? $ordre LIMIT $perPage OFFSET $offset");
    $m->execute([$uid]); $missions = $m->fetchAll();
}
$enCours   = (int) ($agg['enCours'] ?? 0);
$terminees = (int) ($agg['terminees'] ?? 0);

// Documents de tous les dossiers affiches : une seule requete (evite le N+1)
$docsParVerif = [];
if ($missions) {
    $in = implode(',', array_map('intval', array_column($missions, 'id')));
    foreach (db()->query("SELECT * FROM documents WHERE verification_id IN ($in)") as $d) {
        $docsParVerif[(int) $d['verification_id']][] = $d;
    }
    // Rapports signes des dossiers affiches (pour savoir s'il est redige / deja transmis)
    foreach (db()->query("SELECT * FROM rapports WHERE verification_id IN ($in) ORDER BY id") as $rp) {
        $rapportParVerif[(int) $rp['verification_id']] = $rp;   // le plus recent l'emporte
    }
    // Paiement des frais de vérification (le plus récent par dossier)
    foreach (db()->query("SELECT verification_id, montant, methode, statut FROM paiements
                          WHERE verification_id IN ($in) ORDER BY id") as $pv) {
        $paiementParVerif[(int) $pv['verification_id']] = $pv;
    }
}
$paiementParVerif = $paiementParVerif ?? [];
// Numéro de l'administrateur qui encaisse (affiché dans la bannière de paiement)
$adminRecu = db()->query("SELECT prenom, nom, telephone FROM utilisateurs WHERE role='admin' AND actif=1 AND telephone<>'' ORDER BY id LIMIT 1")->fetch();
$numeroAdminRecu = $adminRecu['telephone'] ?? '';
$rapportParVerif = $rapportParVerif ?? [];

dash_start($u, 'accueil');
?>
<h1 class="text-2xl font-extrabold"><?= $isAdmin ? 'Vérifications — toutes les demandes' : 'Espace agent de vérification' ?></h1>
<p class="text-slate-500"><?= $isAdmin ? 'Traitez ou orientez les dossiers, prenez-en un en charge et signez le rapport.' : 'Vos missions terrain assignées.' ?></p>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('clipboard-list', $total, 'Missions totales', 'brand');
  stat_card('loader', $enCours, 'En cours', 'amber');
  stat_card('check-check', $terminees, 'Terminées', 'trust');
  stat_card('star', '4.9', 'Note moyenne', 'brand');
  ?>
</div>

<div class="mt-6 space-y-4">
  <?php foreach ($missions as $m): [$lbl,$col] = resultat_verif($m['resultat']); ?>
    <div id="dossier<?= (int)$m['id'] ?>" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="font-bold"><?= e($m['reference']) ?> · <span class="font-normal <?= $m['statut']==='annule'?'text-red-500':'' ?>"><?= verif_statut_label($m['statut']) ?></span></p>
          <?php
            // Proprietaire du dossier : nom du compte client, sinon celui saisi dans le formulaire
            $proprio = trim(($m['c_prenom'] ?? '') . ' ' . ($m['c_nom'] ?? '')) ?: trim((string) $m['nom']);
            $ptel    = $m['c_tel'] ?: $m['telephone'];
            $pmail   = $m['c_email'] ?: $m['email'];
          ?>
          <p class="mt-1 text-sm font-semibold text-slate-700 dark:text-slate-200">
            <i data-lucide="user" class="inline h-4 w-4 text-brand"></i>
            Demandeur : <?= e($proprio ?: 'Non renseigné') ?>
            <?php if (empty($m['user_id'])): ?><span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500 dark:bg-slate-800">sans compte</span><?php endif; ?>
          </p>
          <?php if ($ptel || $pmail): ?>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
              <?php if ($ptel): ?>
                <a href="tel:<?= e(tel_appel($ptel)) ?>" class="flex items-center gap-1 font-semibold text-brand hover:underline"><i data-lucide="phone" class="h-3.5 w-3.5"></i><?= e($ptel) ?></a>
                <a href="<?= e(lien_whatsapp($ptel, 'Bonjour, je suis en charge de votre dossier de vérification ' . $m['reference'] . ' sur SECURSUUF.')) ?>" target="_blank" rel="noopener" class="flex items-center gap-1 font-semibold text-trust hover:underline"><i data-lucide="message-circle" class="h-3.5 w-3.5"></i>WhatsApp</a>
              <?php endif; ?>
              <?php if ($pmail): ?><a href="mailto:<?= e($pmail) ?>" class="flex items-center gap-1 hover:underline"><i data-lucide="mail" class="h-3.5 w-3.5"></i><?= e($pmail) ?></a><?php endif; ?>
            </p>
          <?php endif; ?>
          <p class="mt-1 text-sm text-slate-500"><i data-lucide="map-pin" class="inline h-4 w-4"></i> <?= e($m['localisation'] ?: 'Localisation non précisée') ?></p>
          <?php if ($isAdmin): ?><p class="mt-1 text-xs font-semibold text-brand"><i data-lucide="user-check" class="inline h-3.5 w-3.5"></i> Suivi par : <?= $m['agent_id'] && isset($userMap[(int)$m['agent_id']]) ? e($userMap[(int)$m['agent_id']]) : '<span class="text-slate-400">non assigné</span>' ?></p><?php endif; ?>
          <div class="mt-2 flex flex-wrap gap-2 text-xs">
            <?php foreach (['TF'=>$m['num_titre_foncier'],'Bail'=>$m['num_bail'],'Lot'=>$m['num_lot'],'Parcelle'=>$m['num_parcelle']] as $k=>$val): if($val): ?>
              <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold dark:bg-slate-800"><?= $k ?> : <?= e($val) ?></span>
            <?php endif; endforeach; ?>
          </div>
        </div>
        <span class="rounded-full bg-brand-50 px-3 py-1 text-sm font-bold text-brand dark:bg-brand-600/15">Étape <?= verif_etape_num($m['statut']) ?>/<?= VERIF_NB_ETAPES ?></span>
      </div>

      <?php if ($m['commentaires']): ?><p class="mt-3 rounded-xl bg-slate-50 p-3 text-sm text-slate-600 dark:bg-slate-950 dark:text-slate-300"><i data-lucide="message-square" class="inline h-4 w-4"></i> <?= e($m['commentaires']) ?></p><?php endif; ?>

      <?php
        // Paiement des frais de vérification
        $pay = $paiementParVerif[(int) $m['id']] ?? null;
        if ($pay && $pay['statut'] === 'en_attente'):
      ?>
        <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-600/40 dark:bg-amber-600/10">
          <p class="flex items-center gap-2 text-sm font-semibold text-amber-700 dark:text-amber-400">
            <i data-lucide="smartphone" class="h-4 w-4"></i>
            Paiement en attente — <?= format_prix($pay['montant']) ?> via <?= $pay['methode'] === 'wave' ? 'Wave' : 'Orange Money' ?>
            <?php if ($numeroAdminRecu): ?>(sur votre numéro <?= e($numeroAdminRecu) ?>)<?php endif; ?>
          </p>
          <?php if ($isAdmin): ?>
            <form method="post" class="mt-3" onsubmit="return confirm('Confirmer la réception du paiement ? Le client sera notifié, un agent assigné et le traitement démarrera.')">
              <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="confirmer_paiement">
              <label class="mb-1 block text-xs font-semibold text-slate-500">Message de réassurance envoyé au client (laisser vide pour le texte par défaut)</label>
              <textarea name="message_client" rows="2" placeholder="Message personnalisé (facultatif)…" class="w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm outline-none focus:border-trust dark:border-slate-700 dark:bg-slate-900"></textarea>
              <button class="mt-2 flex items-center gap-2 rounded-lg bg-trust px-4 py-2 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="check-circle" class="h-4 w-4"></i>Confirmer la réception & notifier le client</button>
            </form>
          <?php else: ?>
            <p class="mt-1 text-xs text-slate-500">En attente de confirmation du paiement par l'administration.</p>
          <?php endif; ?>
        </div>
      <?php elseif ($pay && $pay['statut'] === 'reussi'): ?>
        <p class="mt-3 flex items-center gap-1.5 text-xs font-semibold text-trust-700 dark:text-trust-400"><i data-lucide="badge-check" class="h-4 w-4"></i>Frais de vérification réglés (<?= format_prix($pay['montant']) ?>).</p>
      <?php endif; ?>

      <?php $mdocs = $docsParVerif[(int) $m['id']] ?? []; if ($mdocs): ?>
        <div class="mt-3">
          <p class="mb-2 flex items-center gap-1.5 text-sm font-semibold"><i data-lucide="paperclip" class="h-4 w-4 text-brand"></i>Documents du client à vérifier</p>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($mdocs as $d): ?>
              <a href="<?= e($d['url']) ?>" <?= $d['url']!=='#'?'target="_blank"':'' ?> class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:border-brand dark:border-slate-700"><i data-lucide="file-text" class="h-4 w-4 text-red-500"></i><?= e($d['nom_fichier']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="mt-4 flex flex-wrap gap-2">
        <a href="https://www.google.com/maps/search/?api=1&query=<?= $m['latitude'] ?: urlencode($m['localisation']) ?><?= $m['longitude']?','.$m['longitude']:'' ?>" target="_blank" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="map" class="h-4 w-4"></i>Google Maps</a>

        <?php $paiementDu = ($paiementParVerif[(int) $m['id']]['statut'] ?? '') === 'en_attente'; ?>
        <?php if (!$paiementDu && in_array($m['statut'], ['assigne','nouveau','analyse'], true)): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="accepter">
            <button class="flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="check" class="h-4 w-4"></i><?= $m['statut']==='assigne'?'Accepter la mission':'Prendre en charge' ?></button>
          </form>
        <?php endif; ?>
        <?php if ($m['statut'] === 'mission' || $m['statut']==='administratif'): ?>
          <button onclick="document.getElementById('rep<?= $m['id'] ?>').classList.toggle('hidden')" class="flex items-center gap-2 rounded-xl bg-trust px-4 py-2.5 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="file-pen" class="h-4 w-4"></i>Remplir le rapport</button>
        <?php elseif ($m['statut'] === 'termine'): ?>
          <span class="flex items-center gap-2 rounded-xl bg-trust-50 px-4 py-2.5 text-sm font-semibold text-trust-700"><i data-lucide="check-circle" class="h-4 w-4"></i><?= $lbl ?></span>
          <a href="<?= url('/rapport-pdf.php?ref='.urlencode($m['reference'])) ?>" target="_blank" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="download" class="h-4 w-4"></i>PDF</a>
          <?php $rap = $rapportParVerif[(int) $m['id']] ?? null; if ($rap): ?>
            <?php if (empty($rap['envoye_le'])): ?>
              <form method="post" class="inline">
                <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="envoyer_rapport">
                <button class="flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="send" class="h-4 w-4"></i>Envoyer le rapport au client</button>
              </form>
            <?php else: ?>
              <span class="flex items-center gap-2 rounded-xl border border-trust/40 bg-trust-50 px-4 py-2.5 text-sm font-semibold text-trust-700 dark:bg-trust-600/15 dark:text-trust-400">
                <i data-lucide="check-check" class="h-4 w-4"></i>Rapport déjà envoyé au client le <?= date('d/m/Y', strtotime($rap['envoye_le'])) ?>
              </span>
              <button type="button" onclick="document.getElementById('det<?= $m['id'] ?>').classList.toggle('hidden')"
                      class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                <i data-lucide="file-search" class="h-4 w-4"></i>Détail du rapport
              </button>
              <form method="post" class="inline" onsubmit="return confirm('Renvoyer une notification au client ?')">
                <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="envoyer_rapport">
                <button class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-500 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="rotate-ccw" class="h-4 w-4"></i>Renvoyer</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php
        // Panneau « Détail du rapport » : relire ce qui a été transmis au client
        $rapDet = $rapportParVerif[(int) $m['id']] ?? null;
        if ($rapDet && !empty($rapDet['envoye_le'])):
          [$dLbl] = resultat_verif($rapDet['resultat']);
      ?>
      <div id="det<?= $m['id'] ?>" class="mt-4 hidden rounded-xl border border-trust/30 bg-trust-50/40 p-4 dark:border-trust-600/30 dark:bg-trust-600/10">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="flex items-center gap-2 font-bold text-trust-700 dark:text-trust-400"><i data-lucide="file-check" class="h-5 w-5"></i>Rapport transmis au client</p>
          <span class="text-sm font-bold"><?= $dLbl ?></span>
        </div>
        <p class="mt-3 whitespace-pre-line rounded-lg bg-white p-3 text-sm text-slate-700 dark:bg-slate-900 dark:text-slate-200"><?= e($rapDet['contenu'] ?: '—') ?></p>
        <div class="mt-3 flex flex-wrap gap-4 text-xs font-semibold">
          <span class="flex items-center gap-1.5"><i data-lucide="<?= $rapDet['limites_ok']?'check-circle':'x-circle' ?>" class="h-4 w-4 <?= $rapDet['limites_ok']?'text-trust-600':'text-red-500' ?>"></i>Limites vérifiées</span>
          <span class="flex items-center gap-1.5"><i data-lucide="<?= $rapDet['gps_confirme']?'check-circle':'x-circle' ?>" class="h-4 w-4 <?= $rapDet['gps_confirme']?'text-trust-600':'text-red-500' ?>"></i>GPS confirmé</span>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-trust/20 pt-3 text-xs text-slate-500">
          <span><i data-lucide="pen-tool" class="inline h-3.5 w-3.5"></i> Signé par <?= e($rapDet['signature']) ?><?= $rapDet['signe_le'] ? ' le ' . date('d/m/Y', strtotime($rapDet['signe_le'])) : '' ?></span>
          <span><i data-lucide="send" class="inline h-3.5 w-3.5 text-trust"></i> Envoyé au client le <?= date('d/m/Y à H:i', strtotime($rapDet['envoye_le'])) ?></span>
        </div>
        <a href="<?= url('/rapport-pdf.php?ref='.urlencode($m['reference'])) ?>" target="_blank" class="mt-3 inline-flex items-center gap-2 rounded-lg bg-trust px-4 py-2 text-xs font-semibold text-white hover:bg-trust-700"><i data-lucide="download" class="h-4 w-4"></i>Télécharger le PDF envoyé</a>
      </div>
      <?php endif; ?>

      <?php if ($isAdmin && $m['statut'] !== 'annule'): ?>
      <div class="mt-4 flex flex-wrap items-end gap-2 rounded-xl border border-dashed border-brand-200 bg-brand-50/50 p-3 dark:border-brand-600/30 dark:bg-brand-600/10">
        <span class="flex items-center gap-1.5 text-xs font-bold text-brand"><i data-lucide="shield" class="h-4 w-4"></i>Administration</span>
        <form method="post" class="flex items-end gap-2">
          <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="reassigner">
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-slate-500">Confier / changer le responsable</label>
            <select name="assigne_a" required class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
              <option value="">— Choisir —</option>
              <?php
                $grp=''; foreach ($affectables as $a):
                  if ($a['role']!==$grp): if($grp!=='') echo '</optgroup>'; $grp=$a['role']; echo '<optgroup label="'.e(role_label($grp).'s').'">'; endif; ?>
                <option value="<?= $a['id'] ?>" <?= (int)$m['agent_id']===(int)$a['id']?'selected':'' ?>><?= e($a['prenom'].' '.$a['nom']) ?></option>
              <?php endforeach; if($grp!=='') echo '</optgroup>'; ?>
            </select>
          </div>
          <button class="flex items-center gap-1.5 rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700"><i data-lucide="user-cog" class="h-4 w-4"></i>Assigner</button>
        </form>
        <form method="post" onsubmit="return confirm('Annuler ce dossier ? Le client sera notifié.')">
          <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="annuler">
          <button class="flex items-center gap-1.5 rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50 dark:border-amber-600/40 dark:text-amber-400"><i data-lucide="ban" class="h-4 w-4"></i>Annuler</button>
        </form>
        <form method="post" onsubmit="return confirm('Supprimer DÉFINITIVEMENT ce dossier et ses documents ? Action irréversible.')">
          <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="supprimer_verif">
          <button class="flex items-center gap-1.5 rounded-lg border border-red-300 px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-600/40"><i data-lucide="trash-2" class="h-4 w-4"></i>Supprimer</button>
        </form>
      </div>
      <?php elseif ($isAdmin && $m['statut'] === 'annule'): ?>
      <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-red-200 bg-red-50/50 p-3 dark:border-red-600/30 dark:bg-red-600/10">
        <span class="flex items-center gap-1.5 text-xs font-bold text-red-600"><i data-lucide="ban" class="h-4 w-4"></i>Dossier annulé</span>
        <form method="post" class="ml-auto" onsubmit="return confirm('Supprimer DÉFINITIVEMENT ce dossier annulé ?')">
          <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="supprimer_verif">
          <button class="flex items-center gap-1.5 rounded-lg border border-red-300 px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-600/40"><i data-lucide="trash-2" class="h-4 w-4"></i>Supprimer</button>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($m['statut'] === 'mission' || $m['statut']==='administratif'): ?>
      <form method="post" id="rep<?= $m['id'] ?>" class="mt-4 hidden rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950">
        <?= csrf_field() ?><input type="hidden" name="verification_id" value="<?= $m['id'] ?>"><input type="hidden" name="do" value="rapport">
        <p class="font-bold">Rapport de mission</p>
        <textarea name="contenu" rows="3" required placeholder="Constats sur le terrain, limites, voisinage..." class="mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm outline-none dark:border-slate-700 dark:bg-slate-900"></textarea>
        <div class="mt-3 flex flex-wrap gap-4 text-sm">
          <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="limites_ok" checked class="accent-trust">Limites conformes</label>
          <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="gps_confirme" checked class="accent-trust">GPS confirmé</label>
        </div>
        <div class="mt-3">
          <label class="mb-1.5 block text-sm font-semibold">Résultat</label>
          <select name="resultat" class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
            <option value="conforme">🟢 Conforme</option><option value="complement">🟡 Complément requis</option>
            <option value="incoherence">🟠 Incohérences détectées</option><option value="litige">🔴 Risque de litige</option>
          </select>
        </div>
        <button class="mt-3 flex items-center gap-2 rounded-xl bg-trust px-4 py-2.5 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="pen-tool" class="h-4 w-4"></i>Signer et transmettre</button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if(!$missions): ?><div class="rounded-2xl border border-dashed border-slate-300 py-16 text-center text-slate-400 dark:border-slate-700">Aucune mission assignée pour le moment.</div><?php endif; ?>
</div>
<?= pagination($page, $total, $perPage, $_GET) ?>
<script>
// Arrivee depuis « Documents suivis » : on ouvre directement le rapport du dossier vise
(function () {
  var id = new URLSearchParams(location.search).get('rapport');
  if (!id) return;
  var carte = document.getElementById('dossier' + id);
  var form  = document.getElementById('rep' + id);   // formulaire de redaction
  var det   = document.getElementById('det' + id);   // detail d'un rapport deja envoye
  if (form) form.classList.remove('hidden');
  if (det)  det.classList.remove('hidden');
  if (carte) {
    carte.classList.add('ring-2', 'ring-trust');
    carte.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
})();
</script>
<?php dash_end(); ?>
