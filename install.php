<?php
/**
 * Installateur en un clic : cree la base, les tables et les donnees de demonstration.
 * Ouvrir : http://localhost/plateforme_imobilier/install.php
 */
declare(strict_types=1);
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

/* ------------------------------------------------------------------ */
/*  GARDE DE SECURITE                                                  */
/*  Cet installateur cree/reinitialise la base et seede des comptes    */
/*  de demo (mot de passe connu). Il ne doit JAMAIS etre accessible    */
/*  publiquement. On limite son execution a la machine locale.         */
/*  >> EN PRODUCTION : SUPPRIMEZ CE FICHIER (voir README).             */
/* ------------------------------------------------------------------ */
$estLocal = php_sapi_name() === 'cli'
    || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', 'localhost'], true);
if (!$estLocal) {
    http_response_code(403);
    exit('Installation desactivee : acces autorise uniquement en local. '
        . 'Supprimez install.php sur un serveur de production.');
}

$steps = [];
$err   = null;

try {
    /* 1. Connexion au serveur MySQL (sans base) et execution du schema */
    $root = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $sql = file_get_contents(__DIR__ . '/sql/schema.sql');
    // Retirer les lignes de commentaires puis executer chaque instruction
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $root->exec($stmt);
    }
    $steps[] = 'Base de donnees et tables creees';

    /* 2. Connexion a la base creee */
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    /* 3. Utilisateurs (mot de passe commun pour la demo : demo1234) */
    $pwd = password_hash('demo1234', PASSWORD_DEFAULT);
    $users = [
        ['Diop','Awa','admin@secursuuf.sn','+221 77 000 00 01','admin','Dakar'],
        ['Ndiaye','Moussa','agent@secursuuf.sn','+221 77 000 00 02','agent','Dakar'],
        ['Faye','Sokhna','agent2@secursuuf.sn','+221 77 000 00 03','agent','Thies'],
        ['Sarr','Me Ibrahima','notaire@secursuuf.sn','+221 77 000 00 04','notaire','Dakar'],
        ['Ba','Cheikh','vendeur@secursuuf.sn','+221 77 000 00 05','vendeur','Mbour'],
        ['Sow','Fatou','vendeur2@secursuuf.sn','+221 77 000 00 06','vendeur','Saint-Louis'],
        ['Diagne','Teranga','acheteur@secursuuf.sn','+221 77 000 00 07','acheteur','Ziguinchor'],
    ];
    $ins = $pdo->prepare('INSERT INTO utilisateurs (nom,prenom,email,telephone,mot_de_passe,role,ville) VALUES (?,?,?,?,?,?,?)');
    $uid = [];
    foreach ($users as $u) {
        $ins->execute([$u[0],$u[1],$u[2],$u[3],$pwd,$u[4],$u[5]]);
        $uid[$u[2]] = (int) $pdo->lastInsertId();
    }
    $steps[] = count($users) . ' utilisateurs crees (5 roles)';

    $vendeur  = $uid['vendeur@secursuuf.sn'];
    $vendeur2 = $uid['vendeur2@secursuuf.sn'];
    $acheteur = $uid['acheteur@secursuuf.sn'];
    $agent    = $uid['agent@secursuuf.sn'];
    $agent2   = $uid['agent2@secursuuf.sn'];
    $notaire  = $uid['notaire@secursuuf.sn'];

    /* 4. Terrains (localisations reelles du Senegal + coordonnees GPS) */
    // [titre, prix, superficie, region, dep, commune, quartier, lat, lng, statut, valide, verifie, vendeur, doc, desc]
    $terrains = [
        ['Terrain vue mer aux Almadies','Dakar','Dakar','Dakar','Almadies',14.74390,-17.51700,300000000,500,'disponible',1,1,$vendeur,'titre_foncier','Magnifique terrain avec vue imprenable sur l\'ocean, ideal pour une villa de standing. Titre foncier individuel, viabilise.'],
        ['Parcelle residentielle a Saly','Thies','Mbour','Saly Portudal','Saly Nord',14.44690,-17.01690,45000000,300,'disponible',1,1,$vendeur,'bail','Parcelle dans zone touristique prisee, proche des hotels et de la plage. Bail en cours de transformation en titre foncier.'],
        ['Grand terrain a Diamniadio','Dakar','Rufisque','Diamniadio','Pole Urbain',14.72800,-17.18400,80000000,1000,'en_verification',1,0,$vendeur2,'deliberation','Terrain strategique dans le nouveau pole urbain, a proximite de la gare TER et de la ville nouvelle.'],
        ['Terrain agricole a Thies','Thies','Thies','Thies','Keur Issa',14.79100,-16.92560,25000000,2000,'disponible',1,1,$vendeur2,'titre_foncier','Vaste terrain agricole fertile, ideal maraichage ou agro-business. Acces a l\'eau.'],
        ['Lot viabilise a Mbour','Thies','Mbour','Mbour','Golf',14.41980,-16.96860,18000000,200,'reserve',1,1,$vendeur,'permis','Lot dans lotissement securise, eau et electricite disponibles, titres en regle.'],
        ['Terrain bord de fleuve Saint-Louis','Saint-Louis','Saint-Louis','Saint-Louis','Sor',16.03260,-16.48180,35000000,450,'disponible',1,0,$vendeur2,'bail','Terrain avec acces direct au fleuve Senegal, cadre exceptionnel pour projet hotelier.'],
        ['Parcelle a Ziguinchor Centre','Ziguinchor','Ziguinchor','Ziguinchor','Escale',12.56410,-16.27190,15000000,250,'disponible',1,1,$vendeur,'titre_foncier','Parcelle en plein centre-ville de Ziguinchor, proche des commodites. Titre foncier disponible.'],
        ['Terrain constructible a Rufisque','Dakar','Rufisque','Rufisque','Merina',14.71560,-17.27360,22000000,280,'disponible',1,0,$vendeur2,'deliberation','Terrain plat et constructible, quartier calme en pleine expansion.'],
        ['Domaine au Lac Rose','Dakar','Rufisque','Bambilor','Lac Rose',14.83800,-17.23400,120000000,5000,'disponible',1,1,$vendeur,'titre_foncier','Grand domaine pres du celebre Lac Rose, potentiel touristique et residentiel enorme.'],
        ['Terrain a Toubab Dialaw','Dakar','Rufisque','Yene','Toubab Dialaw',14.53330,-17.18330,40000000,600,'vendu',1,1,$vendeur2,'titre_foncier','Terrain en bord de falaise, artistique et paisible. Vendu recemment via la plateforme.'],
    ];
    $insT = $pdo->prepare('INSERT INTO terrains
        (reference,titre,description,prix,superficie,region,departement,commune,quartier,latitude,longitude,type_document,statut,valide,verifie,estimation_ia,vues,vendeur_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $tid = [];
    foreach ($terrains as $i => $t) {
        $ref = 'TER-' . date('Y') . '-' . str_pad((string)(1001 + $i), 5, '0', STR_PAD_LEFT);
        $estim = (int) round($t[7] * (0.9 + (($i % 3) * 0.07)));
        $vues = random_int(45, 980);
        $insT->execute([$ref,$t[0],$t[14],$t[7],$t[8],$t[1],$t[2],$t[3],$t[4],$t[5],$t[6],$t[13],$t[9],$t[10],$t[11],$estim,$vues,$t[12]]);
        $tid[$i] = (int) $pdo->lastInsertId();
    }
    $steps[] = count($terrains) . ' terrains publies (Senegal, avec GPS)';

    /* 5. Medias (photos de demonstration via picsum, deterministe par seed) */
    $insM = $pdo->prepare('INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,?)');
    foreach ($tid as $i => $id) {
        for ($k = 1; $k <= 4; $k++) {
            $url = "https://picsum.photos/seed/terra{$i}{$k}/900/650";
            $insM->execute([$id, $url, 'photo', $k === 1 ? 1 : 0]);
        }
        // une "video drone" (image de substitution) + visite 360
        $insM->execute([$id, "https://picsum.photos/seed/drone{$i}/900/650", 'drone', 0]);
    }
    $steps[] = 'Galeries photos ajoutees';

    /* 6. Documents des terrains */
    $insD = $pdo->prepare('INSERT INTO documents (terrain_id,type,nom_fichier,url,statut) VALUES (?,?,?,?,?)');
    foreach ($tid as $i => $id) {
        $insD->execute([$id,'titre_foncier','titre_foncier_'.($i+1).'.pdf','#','valide']);
        $insD->execute([$id,'plan_cadastral','plan_cadastral_'.($i+1).'.pdf','#','valide']);
        if ($i % 2 === 0) $insD->execute([$id,'bail','bail_'.($i+1).'.pdf','#','en_attente']);
    }
    $steps[] = 'Documents fonciers attaches';

    /* 7. Historique / passeport numerique */
    $insH = $pdo->prepare('INSERT INTO historique (terrain_id,action,description,icone,cree_le) VALUES (?,?,?,?,?)');
    foreach ($tid as $i => $id) {
        $base = strtotime('-' . (120 - $i * 8) . ' days');
        $insH->execute([$id,'Creation du passeport','Passeport numerique genere pour le terrain','file-plus',date('Y-m-d H:i:s',$base)]);
        $insH->execute([$id,'Documents deposes','Titre foncier et plan cadastral televerses','upload',date('Y-m-d H:i:s',$base + 86400)]);
        $insH->execute([$id,'Validation administrateur','Annonce validee et publiee','check-circle',date('Y-m-d H:i:s',$base + 172800)]);
        if ($terrains[$i][11]) {
            $insH->execute([$id,'Verification terrain','Terrain verifie par un agent - Conforme','shield-check',date('Y-m-d H:i:s',$base + 400000)]);
        }
    }
    $steps[] = 'Historiques (passeports numeriques) generes';

    /* 8. Verifications (module phare) a differents stades */
    $insV = $pdo->prepare('INSERT INTO verifications
        (reference,user_id,nom,telephone,email,localisation,latitude,longitude,num_titre_foncier,num_bail,num_lot,num_parcelle,commentaires,etape,statut,resultat,score_ia,analyse_ia,agent_id,cree_le)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $verifs = [
        ['VER-'.date('Y').'-000258',$acheteur,'Teranga Diagne','+221 77 000 00 07','acheteur@secursuuf.sn','Keur Massar, Dakar',14.78900,-17.31600,'TF 12458/DK','','LOT-45','P-112','Terrain achete il y a 2 ans, je veux verifier sa conformite.',6,'termine','conforme',92,'Documents complets et coherents. Titre foncier authentifie. Aucun doublon detecte.',$agent,date('Y-m-d H:i:s',strtotime('-14 days'))],
        ['VER-'.date('Y').'-000312',$acheteur,'Teranga Diagne','+221 77 000 00 07','acheteur@secursuuf.sn','Ngor, Dakar',14.74800,-17.51200,'TF 88123/DK','','LOT-9','P-301','Doute sur la double vente de ce terrain.',4,'mission','incoherence',54,'Incoherence entre le numero de parcelle declare et le plan cadastral. Verification terrain en cours.',$agent2,date('Y-m-d H:i:s',strtotime('-5 days'))],
        ['VER-'.date('Y').'-000345',null,'Ousmane Kane','+221 76 555 44 33','o.kane@example.sn','Sangalkam, Rufisque',14.78000,-17.22000,'','BAIL 2201/RUF','LOT-77','P-58','Bail communal, je veux le transformer en titre foncier.',2,'analyse','en_cours',null,'Analyse documentaire IA en cours...',null,date('Y-m-d H:i:s',strtotime('-1 days'))],
        ['VER-'.date('Y').'-000377',null,'Marieme Gueye','+221 78 222 11 00','m.gueye@example.sn','Warang, Mbour',14.39000,-16.94000,'TF 33019/MB','','LOT-22','P-140','Achat recent, verification de routine avant construction.',3,'assigne','en_cours',78,'Documents lisibles. Qualite des scans correcte. En attente de mission terrain.',$agent,date('Y-m-d H:i:s',strtotime('-3 days'))],
    ];
    $vid = [];
    foreach ($verifs as $v) {
        $insV->execute($v);
        $vid[] = (int) $pdo->lastInsertId();
    }
    $steps[] = count($verifs) . ' dossiers de verification crees';

    /* 8b. Documents joints aux dossiers de verification (papiers du client) */
    $insVD = $pdo->prepare('INSERT INTO documents (verification_id,type,nom_fichier,url,statut) VALUES (?,?,?,?,?)');
    $insVD->execute([$vid[0],'titre_foncier','titre_foncier.pdf','#','valide']);
    $insVD->execute([$vid[0],'plan_cadastral','plan_cadastral.pdf','#','valide']);
    $insVD->execute([$vid[1],'titre_foncier','titre_foncier_scan.jpg','#','en_attente']);
    $insVD->execute([$vid[2],'bail','bail_communal.pdf','#','en_attente']);
    $steps[] = 'Papiers des clients attaches aux dossiers';

    /* 9. Rapport final pour le dossier conforme */
    $insR = $pdo->prepare('INSERT INTO rapports (verification_id,agent_id,contenu,resultat,limites_ok,gps_confirme,signature,signe_le) VALUES (?,?,?,?,?,?,?,?)');
    $insR->execute([$vid[0],$agent,
        "Visite effectuee sur site. Les limites correspondent au plan cadastral. Coordonnees GPS confirmees. Aucun conflit de voisinage signale. Le titre foncier a ete authentifie aupres des services competents. Terrain declare CONFORME.",
        'conforme',1,1,'Moussa Ndiaye (Agent assermente)',date('Y-m-d H:i:s',strtotime('-12 days'))]);
    $steps[] = 'Rapport final signe electroniquement';

    /* 10. Vente finalisee + paiements */
    $refV = 'VTE-' . date('Y') . '-0001';
    $pdo->prepare('INSERT INTO ventes (reference,terrain_id,acheteur_id,vendeur_id,notaire_id,prix,acompte,statut) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$refV,$tid[9],$acheteur,$vendeur2,$notaire,$terrains[9][7],(int)($terrains[9][7]*0.2),'finalisee']);
    $venteId = (int) $pdo->lastInsertId();

    $insP = $pdo->prepare('INSERT INTO paiements (reference,user_id,vente_id,verification_id,montant,methode,statut,objet,cree_le) VALUES (?,?,?,?,?,?,?,?,?)');
    $insP->execute([generer_reference('PAY'),$acheteur,$venteId,null,(int)($terrains[9][7]*0.2),'wave','reussi','Acompte terrain Toubab Dialaw',date('Y-m-d H:i:s',strtotime('-20 days'))]);
    $insP->execute([generer_reference('PAY'),$acheteur,null,$vid[0],25000,'orange_money','reussi','Frais de verification fonciere',date('Y-m-d H:i:s',strtotime('-14 days'))]);
    $insP->execute([generer_reference('PAY'),$acheteur,null,$vid[1],25000,'wave','reussi','Frais de verification fonciere',date('Y-m-d H:i:s',strtotime('-5 days'))]);
    $steps[] = 'Vente finalisee et paiements enregistres';

    /* 10b. Sites (lotissements) + parcelles */
    $sitesSeed = [
        ['Cité Les Almadies Prestige','Dakar','Dakar','Dakar','Almadies',14.74390,-17.51700,600000,$vendeur,'Lotissement haut standing en bord de mer, entierement viabilise. Titres fonciers individuels.'],
        ['Résidence Saly Plage','Thies','Mbour','Saly Portudal','Saly Nord',14.44690,-17.01690,150000,$vendeur,'Site residentiel et touristique a quelques minutes de la plage.'],
        ['Pôle Urbain de Diamniadio','Dakar','Rufisque','Diamniadio','Pole Urbain',14.72800,-17.18400,80000,$vendeur2,'Parcelles dans la ville nouvelle de Diamniadio, proche du TER.'],
        ['Domaine du Lac Rose','Dakar','Rufisque','Bambilor','Lac Rose',14.83800,-17.23400,50000,$vendeur2,'Grand domaine securise pres du Lac Rose.'],
    ];
    $insS = $pdo->prepare('INSERT INTO sites (reference,nom,description,region,departement,commune,quartier,latitude,longitude,image,vendeur_id,statut) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $insPS = $pdo->prepare('INSERT INTO terrains (reference,titre,description,prix,superficie,region,departement,commune,quartier,latitude,longitude,type_document,statut,valide,verifie,vendeur_id,site_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)');
    $nbParc = 0;
    foreach ($sitesSeed as $si => $sd) {
        $sref = 'SITE-' . date('Y') . '-' . str_pad((string)(101 + $si), 4, '0', STR_PAD_LEFT);
        $insS->execute([$sref,$sd[0],$sd[9],$sd[1],$sd[2],$sd[3],$sd[4],$sd[5],$sd[6],'https://picsum.photos/seed/site'.$si.'/1000/600',$sd[8],'disponible']);
        $siteId = (int) $pdo->lastInsertId();
        $nb = random_int(6, 10);
        for ($p = 1; $p <= $nb; $p++) {
            $surf = random_int(150, 600);
            $prixp = (int) round($surf * $sd[7] * (0.9 + (random_int(0,20)/100)));
            $r = random_int(1,10); $stp = $r===1 ? 'vendu' : ($r<=3 ? 'reserve' : 'disponible');
            $lat = $sd[5] + (random_int(-40,40)/10000); $lng = $sd[6] + (random_int(-40,40)/10000);
            $pref = 'PARC-'.date('Y').'-'.$siteId.str_pad((string)$p,2,'0',STR_PAD_LEFT);
            $insPS->execute([$pref,'Parcelle N°'.$p.' — '.$sd[0],'Parcelle viabilisee au sein du site '.$sd[0].'.',$prixp,$surf,$sd[1],$sd[2],$sd[3],$sd[4],$lat,$lng,'titre_foncier',$stp,($p%3?1:0),$sd[8],$siteId]);
            $pid = (int) $pdo->lastInsertId();
            $insM->execute([$pid,'https://picsum.photos/seed/parc'.$siteId.$p.'/800/650','photo',1]);
            $nbParc++;
        }
    }
    $steps[] = count($sitesSeed) . ' sites crees avec ' . $nbParc . ' parcelles';

    /* 11. Favoris + notifications */
    $pdo->prepare('INSERT INTO favoris (user_id,terrain_id) VALUES (?,?),(?,?)')
        ->execute([$acheteur,$tid[0],$acheteur,$tid[1]]);

    notifier($acheteur,'Verification terminee','Votre dossier VER-'.date('Y').'-000258 est CONFORME 🟢','verification','/suivi.php');
    notifier($acheteur,'Paiement reussi','Votre acompte a bien ete recu via Wave.','paiement');
    notifier($agent,'Nouvelle mission','Une mission terrain vous a ete assignee (VER-'.date('Y').'-000312).','verification');
    notifier($vendeur,'Annonce validee','Votre terrain "Terrain vue mer aux Almadies" est en ligne.','succes');
    notifier($uid['admin@secursuuf.sn'],'Nouveau dossier','Un dossier de verification attend une assignation.','alerte');
    $steps[] = 'Favoris et notifications ajoutes';

    $ok = true;
} catch (Throwable $ex) {
    $ok = false;
    $err = $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation · SECURSUUF</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>body{font-family:'Plus Jakarta Sans',sans-serif}</style>
</head>
<body class="min-h-screen bg-slate-100 py-12">
<div class="mx-auto max-w-2xl px-4">
  <div class="rounded-3xl bg-white p-8 shadow-xl sm:p-10">
    <div class="flex items-center gap-3">
      <span class="grid h-12 w-12 place-items-center rounded-2xl bg-[#0C2340] text-white text-2xl">🏛️</span>
      <div><h1 class="text-2xl font-extrabold">Installation SECURSUUF</h1>
      <p class="text-slate-500">Configuration de la base de donnees</p></div>
    </div>

    <?php if (!empty($ok)): ?>
      <div class="mt-6 rounded-2xl bg-green-50 p-5 text-green-800 ring-1 ring-green-200">
        <p class="font-bold text-lg">✅ Installation reussie !</p>
        <ul class="mt-3 space-y-1.5 text-sm">
          <?php foreach ($steps as $s): ?><li class="flex gap-2"><span>✔️</span><span><?= htmlspecialchars($s) ?></span></li><?php endforeach; ?>
        </ul>
      </div>

      <div class="mt-6 rounded-2xl border border-slate-200 p-5">
        <p class="font-bold">🔑 Comptes de demonstration <span class="text-slate-400 font-normal">(mot de passe : <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[#0C2340]">demo1234</code>)</span></p>
        <div class="mt-3 overflow-hidden rounded-xl border border-slate-100">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-3 py-2">Role</th><th class="px-3 py-2">Email</th></tr></thead>
          <tbody class="divide-y divide-slate-100">
            <tr><td class="px-3 py-2 font-semibold">Administrateur</td><td class="px-3 py-2">admin@secursuuf.sn</td></tr>
            <tr><td class="px-3 py-2 font-semibold">Agent</td><td class="px-3 py-2">agent@secursuuf.sn</td></tr>
            <tr><td class="px-3 py-2 font-semibold">Notaire</td><td class="px-3 py-2">notaire@secursuuf.sn</td></tr>
            <tr><td class="px-3 py-2 font-semibold">Vendeur</td><td class="px-3 py-2">vendeur@secursuuf.sn</td></tr>
            <tr><td class="px-3 py-2 font-semibold">Acheteur</td><td class="px-3 py-2">acheteur@secursuuf.sn</td></tr>
          </tbody>
        </table></div>
      </div>

      <div class="mt-6 flex gap-3">
        <a href="<?= BASE_URL ?>/" class="flex-1 rounded-xl bg-[#0C2340] px-5 py-3 text-center font-semibold text-white hover:bg-blue-700">Ouvrir la plateforme →</a>
        <a href="<?= BASE_URL ?>/connexion.php" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold text-slate-700 hover:bg-slate-50">Se connecter</a>
      </div>
      <p class="mt-4 text-center text-xs text-slate-400">Par securite, vous pouvez supprimer <code>install.php</code> apres l'installation.</p>
    <?php else: ?>
      <div class="mt-6 rounded-2xl bg-red-50 p-5 text-red-800 ring-1 ring-red-200">
        <p class="font-bold text-lg">❌ Erreur pendant l'installation</p>
        <pre class="mt-2 whitespace-pre-wrap text-sm"><?= htmlspecialchars((string)$err) ?></pre>
        <p class="mt-3 text-sm">Verifiez que <b>MySQL est demarre</b> dans le panneau XAMPP, puis rechargez cette page.</p>
      </div>
    <?php endif; ?>
  </div>
</div>
</body></html>
