<?php
/**
 * Migration : ajoute le niveau "sites" (lotissements) regroupant des parcelles (terrains).
 * A lancer une seule fois : http://localhost/plateforme_imobilier/migrate-sites.php  (ou en CLI)
 */
require_once __DIR__ . '/includes/functions.php';
$pdo = db();
$steps = [];

// 1. Table sites
$pdo->exec("CREATE TABLE IF NOT EXISTS sites (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  reference    VARCHAR(30) NOT NULL UNIQUE,
  nom          VARCHAR(200) NOT NULL,
  description  TEXT,
  region       VARCHAR(100),
  departement  VARCHAR(100),
  commune      VARCHAR(100),
  quartier     VARCHAR(100),
  adresse      VARCHAR(255),
  latitude     DECIMAL(10,7),
  longitude    DECIMAL(10,7),
  image        VARCHAR(500),
  vendeur_id   INT,
  statut       ENUM('disponible','complet','bientot') NOT NULL DEFAULT 'disponible',
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$steps[] = "Table 'sites' prête";

// 2. Colonne site_id sur terrains
try { $pdo->exec("ALTER TABLE terrains ADD COLUMN site_id INT NULL AFTER vendeur_id"); $steps[] = "Colonne terrains.site_id ajoutée"; }
catch (Throwable $e) { $steps[] = "Colonne terrains.site_id déjà présente"; }

// 3. Seed (uniquement si aucun site)
$existe = (int) $pdo->query("SELECT COUNT(*) FROM sites")->fetchColumn();
if ($existe === 0) {
    $vendeur  = (int) $pdo->query("SELECT id FROM utilisateurs WHERE role='vendeur' ORDER BY id LIMIT 1")->fetchColumn();
    $vendeur2 = (int) $pdo->query("SELECT id FROM utilisateurs WHERE role='vendeur' ORDER BY id DESC LIMIT 1")->fetchColumn();

    // [nom, region, dep, commune, quartier, lat, lng, pm2, vendeur, desc]
    $sites = [
        ['Cité Les Almadies Prestige','Dakar','Dakar','Dakar','Almadies',14.74390,-17.51700,600000,$vendeur,'Lotissement haut standing en bord de mer, entièrement viabilisé (eau, électricité, voirie). Titres fonciers individuels.'],
        ['Résidence Saly Plage','Thies','Mbour','Saly Portudal','Saly Nord',14.44690,-17.01690,150000,$vendeur,'Site résidentiel et touristique à quelques minutes de la plage. Idéal résidence secondaire ou investissement locatif.'],
        ['Pôle Urbain de Diamniadio','Dakar','Rufisque','Diamniadio','Pôle Urbain',14.72800,-17.18400,80000,$vendeur2,'Parcelles dans la ville nouvelle de Diamniadio, proche du TER, des universités et des zones économiques.'],
        ['Domaine du Lac Rose','Dakar','Rufisque','Bambilor','Lac Rose',14.83800,-17.23400,50000,$vendeur2,'Grand domaine sécurisé près du Lac Rose, fort potentiel touristique et résidentiel.'],
    ];

    $insS = $pdo->prepare("INSERT INTO sites (reference,nom,description,region,departement,commune,quartier,latitude,longitude,image,vendeur_id,statut) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $insT = $pdo->prepare("INSERT INTO terrains (reference,titre,description,prix,superficie,region,departement,commune,quartier,latitude,longitude,type_document,statut,valide,verifie,vendeur_id,site_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)");
    $insM = $pdo->prepare("INSERT INTO medias (terrain_id,url,type,principale) VALUES (?,?,?,1)");

    $totalParcelles = 0;
    foreach ($sites as $si => $s) {
        $ref = 'SITE-' . date('Y') . '-' . str_pad((string)(101 + $si), 4, '0', STR_PAD_LEFT);
        $cover = 'https://picsum.photos/seed/site' . $si . '/1000/600';
        $insS->execute([$ref,$s[0],$s[9],$s[1],$s[2],$s[3],$s[4],$s[5],$s[6],$cover,$s[8],'disponible']);
        $siteId = (int) $pdo->lastInsertId();

        $nb = random_int(6, 10);
        for ($p = 1; $p <= $nb; $p++) {
            $surf = random_int(150, 600);
            $prix = (int) round($surf * $s[7] * (0.9 + (mt_rand(0,20)/100)));
            $statut = 'disponible';
            $r = random_int(1, 10);
            if ($r === 1) $statut = 'vendu'; elseif ($r <= 3) $statut = 'reserve';
            $lat = $s[5] + (mt_rand(-40,40) / 10000);
            $lng = $s[6] + (mt_rand(-40,40) / 10000);
            $tref = 'PARC-' . date('Y') . '-' . $siteId . str_pad((string)$p, 2, '0', STR_PAD_LEFT);
            $insT->execute([$tref,'Parcelle N°'.$p.' — '.$s[0],'Parcelle viabilisée au sein du site '.$s[0].'.',$prix,$surf,$s[1],$s[2],$s[3],$s[4],$lat,$lng,'titre_foncier',$statut,($p%3?1:0),$s[8],$siteId]);
            $pid = (int) $pdo->lastInsertId();
            $insM->execute([$pid,'https://picsum.photos/seed/parc'.$siteId.$p.'/800/600','photo']);
            $totalParcelles++;
        }
    }
    $steps[] = count($sites) . ' sites créés avec ' . $totalParcelles . ' parcelles';
} else {
    $steps[] = "Sites déjà présents ($existe) — seed ignoré";
}

$isCli = (php_sapi_name() === 'cli');
if ($isCli) { echo "Migration sites :\n - " . implode("\n - ", $steps) . "\n"; exit; }
?>
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Migration sites</title>
<script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-100 py-12">
<div class="mx-auto max-w-lg rounded-3xl bg-white p-8 shadow-xl">
  <h1 class="text-2xl font-extrabold">✅ Migration « Sites » terminée</h1>
  <ul class="mt-4 space-y-1.5 text-sm"><?php foreach ($steps as $s): ?><li>✔️ <?= htmlspecialchars($s) ?></li><?php endforeach; ?></ul>
  <a href="<?= BASE_URL ?>/sites.php" class="mt-6 inline-block rounded-xl bg-[#0C2340] px-5 py-3 font-semibold text-white">Voir les sites →</a>
</div></body></html>
