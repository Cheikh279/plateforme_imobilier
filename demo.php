<?php
require_once __DIR__ . '/includes/functions.php';

/* =====================================================================
 *  DÉMOS ANIMÉES : chaque étape affiche une reproduction de l'écran réel
 *  de l'application (dans un cadre navigateur), avec la zone d'action en
 *  surbrillance — comme si on était en train de le faire.
 *  Scène = [couleur, titre, texte, [puces], clé_ecran]
 * ===================================================================== */

/** Maquette fidèle d'un écran de l'app (rendue dans un cadre navigateur). */
function ecran(string $k): string
{
    // Petits blocs réutilisables
    $ph = 'rounded bg-slate-100 dark:bg-slate-800';
    ob_start();
    switch ($k) {

    case 'recherche': ?>
      <p class="mb-2 text-xs font-bold">Terrains à vendre</p>
      <div class="flex items-center gap-2 rounded-lg border border-slate-300 px-2 py-1.5 dark:border-slate-700">
        <i data-lucide="search" class="h-3.5 w-3.5 text-slate-400"></i><span class="text-[11px] text-slate-400">Région, commune…</span>
      </div>
      <div class="mt-2 flex flex-wrap gap-1.5">
        <span class="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-700 dark:bg-brand-600/15">Dakar</span>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-500 dark:bg-slate-800">≤ 20M</span>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-500 dark:bg-slate-800">≥ 300 m²</span>
        <span class="hot rounded-full bg-trust px-2 py-0.5 text-[10px] font-semibold text-white">Filtrer</span>
      </div>
      <div class="mt-2 grid grid-cols-2 gap-2">
        <div class="rounded-lg border border-slate-200 p-1.5 dark:border-slate-700"><div class="h-10 <?= $ph ?>"></div><p class="mt-1 text-[10px] font-bold">15 000 000 F</p><p class="text-[9px] text-slate-400">Keur Massar</p></div>
        <div class="rounded-lg border border-slate-200 p-1.5 dark:border-slate-700"><div class="h-10 <?= $ph ?>"></div><p class="mt-1 text-[10px] font-bold">22 000 000 F</p><p class="text-[9px] text-slate-400">Saly</p></div>
      </div>
    <?php break;

    case 'fiche': ?>
      <div class="flex gap-2">
        <div class="h-24 w-1/2 <?= $ph ?>"></div>
        <div class="w-1/2">
          <div class="flex items-center gap-1"><span class="rounded-full bg-trust px-1.5 py-0.5 text-[9px] font-bold text-white">Vérifié</span></div>
          <p class="mt-1 text-[11px] font-extrabold">Parcelle N° 2</p>
          <p class="text-[9px] text-slate-400">Mbour, Thiès · 300 m²</p>
          <p class="mt-1 text-sm font-extrabold text-brand">15 000 000 F</p>
          <div class="hot mt-1 rounded-lg bg-brand py-1 text-center text-[10px] font-semibold text-white">Réserver / Payer un acompte</div>
        </div>
      </div>
    <?php break;

    case 'contact': ?>
      <p class="text-[11px] font-extrabold">Parcelle N° 2 — Cité Test</p>
      <p class="text-[9px] text-slate-400">Vendeur · Cheikh Ba · +221 77 000 00 05</p>
      <div class="mt-2 grid grid-cols-3 gap-1.5">
        <div class="rounded-lg border border-slate-200 py-1.5 text-center text-[10px] font-semibold dark:border-slate-700"><i data-lucide="phone" class="mx-auto h-3.5 w-3.5 text-brand"></i>Appel</div>
        <div class="rounded-lg border border-slate-200 py-1.5 text-center text-[10px] font-semibold dark:border-slate-700"><i data-lucide="message-square" class="mx-auto h-3.5 w-3.5 text-brand"></i>SMS</div>
        <div class="hot rounded-lg border border-trust/40 bg-trust-50 py-1.5 text-center text-[10px] font-semibold text-trust-700 dark:bg-trust-600/15"><i data-lucide="message-circle" class="mx-auto h-3.5 w-3.5"></i>WhatsApp</div>
      </div>
    <?php break;

    case 'pay-mobile': ?>
      <p class="text-center text-[11px] font-extrabold">Réglez l'acompte</p>
      <div class="mt-2 grid grid-cols-2 gap-1.5">
        <div class="hot rounded-lg py-1.5 text-center text-[10px] font-bold text-white" style="background:#1DC8FF">💙 Wave</div>
        <div class="rounded-lg border border-slate-300 py-1.5 text-center text-[10px] font-semibold dark:border-slate-700">🟠 Orange Money</div>
      </div>
      <div class="mt-2 rounded-lg border-2 border-dashed p-2 text-center" style="border-color:#1DC8FF66;background:#1DC8FF11">
        <p class="text-[9px] text-slate-500">Numéro de l'administrateur</p>
        <p class="text-[13px] font-extrabold" style="color:#1DC8FF">+221 77 000 00 01</p>
      </div>
      <div class="mt-2 flex justify-between rounded-lg bg-slate-50 px-2 py-1 text-[10px] dark:bg-slate-800"><span class="text-slate-500">À envoyer (50%)</span><span class="font-extrabold text-brand">15 000 F</span></div>
    <?php break;

    case 'attente': ?>
      <div class="flex flex-col items-center py-2 text-center">
        <span class="grid h-10 w-10 place-items-center rounded-full bg-amber-100 text-amber-600"><i data-lucide="clock" class="h-5 w-5"></i></span>
        <p class="mt-2 text-[11px] font-bold">Réservation enregistrée</p>
        <p class="text-[9px] text-slate-400">En attente de confirmation du vendeur</p>
      </div>
    <?php break;

    case 'succes': ?>
      <div class="flex flex-col items-center py-2 text-center">
        <span class="grid h-10 w-10 place-items-center rounded-full bg-trust-100 text-trust-600"><i data-lucide="check-circle" class="h-5 w-5"></i></span>
        <p class="mt-2 text-[11px] font-bold">Terrain réservé !</p>
        <p class="text-[9px] text-slate-400">Reçu disponible · vous êtes notifié</p>
      </div>
    <?php break;

    case 'inscription': ?>
      <p class="text-[11px] font-extrabold">Créer un compte</p>
      <div class="mt-2 space-y-1.5">
        <div class="h-5 <?= $ph ?>"></div><div class="h-5 <?= $ph ?>"></div><div class="h-5 <?= $ph ?>"></div>
        <div class="hot rounded-lg bg-brand py-1.5 text-center text-[10px] font-semibold text-white">Créer mon compte</div>
      </div>
    <?php break;

    case 'verif-form': ?>
      <p class="text-[11px] font-extrabold">2. Votre terrain</p>
      <div class="mt-2 space-y-1.5">
        <div><p class="text-[9px] text-slate-400">Localisation</p><div class="h-4 <?= $ph ?>"></div></div>
        <div class="grid grid-cols-2 gap-1.5"><div><p class="text-[9px] text-slate-400">N° Titre foncier</p><div class="h-4 <?= $ph ?>"></div></div><div><p class="text-[9px] text-slate-400">N° Parcelle</p><div class="h-4 <?= $ph ?>"></div></div></div>
        <div class="hot rounded-lg bg-brand py-1.5 text-center text-[10px] font-semibold text-white">Continuer</div>
      </div>
    <?php break;

    case 'notifications': ?>
      <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold">Notifications</p><span class="relative"><i data-lucide="bell" class="h-4 w-4 text-brand"></i><span class="hot absolute -right-1 -top-1 h-2 w-2 rounded-full bg-accent"></span></span></div>
      <div class="mt-2 space-y-1.5">
        <div class="rounded-lg bg-slate-50 p-1.5 text-[9px] dark:bg-slate-800"><b>Acompte bien reçu</b><br><span class="text-slate-400">Votre dossier est pris en charge.</span></div>
        <div class="rounded-lg bg-slate-50 p-1.5 text-[9px] dark:bg-slate-800"><b>Agent assigné</b><br><span class="text-slate-400">Mission terrain en cours.</span></div>
      </div>
    <?php break;

    case 'mes-verifs': ?>
      <p class="text-[11px] font-extrabold">Mes vérifications</p>
      <div class="mt-2 rounded-lg border border-slate-200 p-2 dark:border-slate-700">
        <div class="flex justify-between text-[10px]"><b>VER-2026-000258</b><span class="rounded-full bg-amber-100 px-1.5 text-[9px] font-semibold text-amber-700">En cours</span></div>
        <div class="mt-1 flex items-center gap-1"><div class="h-1 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-full w-3/5 rounded-full bg-gradient-to-r from-brand to-trust"></div></div><span class="text-[8px] text-slate-400">3/5</span></div>
      </div>
      <div class="hot mt-1.5 rounded-lg border border-trust/40 bg-trust-50 py-1 text-center text-[10px] font-semibold text-trust-700 dark:bg-trust-600/15">Télécharger le rapport</div>
    <?php break;

    case 'suivi': ?>
      <p class="text-[11px] font-extrabold">Progression</p>
      <div class="mt-2 space-y-1.5">
        <?php foreach ([['Dossier créé',1],['Analyse documentaire',1],['Agent & mission terrain',2],['Vérification admin.',0],['Rapport final',0]] as [$t,$st]): ?>
          <div class="flex items-center gap-1.5">
            <span class="grid h-4 w-4 place-items-center rounded-full <?= $st===1?'bg-trust text-white':($st===2?'hot bg-brand text-white':'bg-slate-200 text-slate-400 dark:bg-slate-700') ?>"><i data-lucide="<?= $st===1?'check':'dot' ?>" class="h-2.5 w-2.5"></i></span>
            <span class="text-[10px] <?= $st===2?'font-bold text-brand':'text-slate-500' ?>"><?= $t ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php break;

    case 'rapport': ?>
      <div class="rounded-lg border border-slate-200 p-2 dark:border-slate-700">
        <div class="flex items-center justify-between"><p class="text-[10px] font-extrabold">Rapport VER-2026-000258</p><span class="rounded bg-trust px-1.5 text-[9px] font-bold text-white">CONFORME</span></div>
        <div class="mt-1.5 space-y-1"><div class="h-2 w-full <?= $ph ?>"></div><div class="h-2 w-4/5 <?= $ph ?>"></div></div>
        <div class="hot mt-2 flex items-center justify-center gap-1 rounded-lg bg-trust py-1 text-[10px] font-semibold text-white"><i data-lucide="download" class="h-3 w-3"></i>Télécharger le PDF</div>
      </div>
    <?php break;

    case 'publier': ?>
      <p class="text-[11px] font-extrabold">Publier un terrain</p>
      <div class="mt-2 space-y-1.5">
        <div class="grid grid-cols-2 gap-1.5"><div><p class="text-[9px] text-slate-400">Prix</p><div class="h-4 <?= $ph ?>"></div></div><div><p class="text-[9px] text-slate-400">Superficie</p><div class="h-4 <?= $ph ?>"></div></div></div>
        <div class="flex items-center justify-center gap-1 rounded-lg border-2 border-dashed border-slate-300 py-2 text-[9px] text-slate-400 dark:border-slate-700"><i data-lucide="upload-cloud" class="h-4 w-4 text-brand"></i>Photos & vidéo</div>
        <div class="hot rounded-lg bg-trust py-1.5 text-center text-[10px] font-semibold text-white">Publier</div>
      </div>
    <?php break;

    case 'documents': ?>
      <p class="text-[11px] font-extrabold">Documents suivis</p>
      <div class="mt-2 rounded-lg border border-slate-200 p-1.5 dark:border-slate-700">
        <div class="flex items-center gap-1.5"><i data-lucide="file-text" class="h-4 w-4 text-red-500"></i><span class="text-[10px] font-semibold">titre_foncier.pdf</span></div>
        <div class="mt-1.5 flex gap-1"><span class="hot rounded bg-trust px-2 py-0.5 text-[9px] font-semibold text-white">Valider</span><span class="rounded border border-red-300 px-2 py-0.5 text-[9px] font-semibold text-red-600">Rejeter</span></div>
      </div>
    <?php break;

    case 'map': ?>
      <div class="relative h-24 overflow-hidden rounded-lg bg-[#dfeaf3] dark:bg-slate-800">
        <div class="absolute inset-0" style="background-image:linear-gradient(#cde0ee 1px,transparent 1px),linear-gradient(90deg,#cde0ee 1px,transparent 1px);background-size:16px 16px"></div>
        <span class="hot absolute left-1/2 top-1/2 grid h-7 w-7 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-brand text-white"><i data-lucide="map-pin" class="h-4 w-4"></i></span>
      </div>
      <p class="mt-1 text-[9px] text-slate-400">Mission terrain · coordonnées GPS relevées</p>
    <?php break;

    case 'rapport-form': ?>
      <p class="text-[11px] font-extrabold">Rapport de mission</p>
      <div class="mt-2 space-y-1.5">
        <div class="h-10 <?= $ph ?>"></div>
        <div class="flex gap-2 text-[9px]"><span class="flex items-center gap-1"><i data-lucide="check-circle" class="h-3 w-3 text-trust-600"></i>Limites</span><span class="flex items-center gap-1"><i data-lucide="check-circle" class="h-3 w-3 text-trust-600"></i>GPS</span></div>
        <div class="hot rounded-lg bg-trust py-1.5 text-center text-[10px] font-semibold text-white">Signer et transmettre</div>
      </div>
    <?php break;

    default: echo '<div class="h-20"></div>';
    }
    return ob_get_clean();
}

$urls = [
    'recherche'=>'annonces.php','fiche'=>'annonce.php','contact'=>'annonce.php','pay-mobile'=>'paiement',
    'attente'=>'paiement','succes'=>'reservation','inscription'=>'inscription.php','verif-form'=>'verifier.php',
    'notifications'=>'dashboard','mes-verifs'=>'mes-verifications','suivi'=>'suivi','rapport'=>'rapport.pdf',
    'publier'=>'publier.php','documents'=>'documents','map'=>'mission','rapport-form'=>'rapport',
];

$scenarios = [
    'presentation' => ['titre'=>'Présentation de SECURSUUF','sub'=>'La plateforme du terrain de confiance, en un coup d\'œil.','cta'=>['Explorer les terrains','/annonces.php'],'scenes'=>[
        ['brand','Je cherche un terrain',"Je parcours les annonces avec des filtres par région, prix et superficie.",['Filtres'],'recherche'],
        ['brand','J\'ouvre une fiche',"Photos, prix, localisation et le badge « Vérifié » d'un simple coup d'œil.",['Vérifié'],'fiche'],
        ['trust','Je fais vérifier un terrain',"Même acheté ailleurs : je lance une vérification foncière complète.",['Anti-fraude'],'verif-form'],
        ['gold','Je paie en sécurité',"Réservations et frais réglés via Wave ou Orange Money.",['Wave','Orange Money'],'pay-mobile'],
        ['trust','Je reçois mes documents',"Rapport signé, reçus et passeport numérique du terrain.",['Rapport PDF'],'rapport'],
    ]],
    'achat' => ['titre'=>'Acheter un terrain','sub'=>'Démonstration : un client réserve et paie un acompte, pas à pas.','cta'=>['Voir les terrains','/annonces.php'],'scenes'=>[
        ['brand','1. Je recherche un terrain',"Je filtre par région, prix maximum et superficie.",['Filtres'],'recherche'],
        ['brand','2. J\'ouvre la fiche',"Photos, vidéo, prix total, carte et badge « Vérifié ».",['Fiche terrain'],'fiche'],
        ['trust','3. Je contacte le vendeur',"Appel, SMS ou WhatsApp directement depuis la fiche.",['Appel','SMS','WhatsApp'],'contact'],
        ['gold','4. Je réserve & paie l\'acompte',"Wave ou Orange Money : j'envoie l'acompte (20 %) au vendeur.",['Acompte 20 %'],'pay-mobile'],
        ['gold','5. Le vendeur confirme',"La réservation est valide dès que le vendeur confirme la réception.",['Confirmation'],'attente'],
        ['trust','6. Terrain réservé !',"Je reçois un reçu et une notification. Le terrain passe à mon nom.",['Reçu PDF'],'succes'],
    ]],
    'verification' => ['titre'=>'Faire vérifier un terrain','sub'=>'Ce que vous avez à faire, étape par étape.','cta'=>['Faire vérifier mon terrain','/verifier.php'],'scenes'=>[
        ['brand','1. Je crée mon compte',"Gratuit et rapide : indispensable pour suivre mon dossier.",['< 1 min'],'inscription'],
        ['brand','2. J\'envoie ma demande',"Je décris mon terrain et je joins mes documents.",['Documents'],'verif-form'],
        ['gold','3. Je paie l\'acompte (50 %)',"Wave ou Orange Money, au numéro de l'administrateur.",['Acompte 50 %'],'pay-mobile'],
        ['trust','4. Je suis mon dossier',"Une notification à chaque avancée, sans rien faire.",['Notifications'],'notifications'],
        ['gold','5. Je règle le solde (50 %)',"À la finalisation, je paie le solde pour clôturer.",['Solde 50 %'],'pay-mobile'],
        ['trust','6. Je télécharge mon rapport',"Mon rapport final signé en PDF, depuis mon espace.",['Rapport PDF'],'rapport'],
    ]],
    'suivi' => ['titre'=>'Suivre mon dossier','sub'=>'Retrouvez l\'avancement et vos rapports en quelques clics.','cta'=>['Mes vérifications','/dashboard/verifications.php'],'scenes'=>[
        ['brand','1. Je me connecte',"J'accède à mon espace personnel.",['Mon compte'],'inscription'],
        ['brand','2. J\'ouvre « Mes vérifications »',"Tous mes dossiers, classés En cours / Terminés.",['Mes dossiers'],'mes-verifs'],
        ['trust','3. Je vois l\'avancement',"Une progression claire, étape par étape.",['Étapes 1→5'],'suivi'],
        ['gold','4. Je suis notifié',"Une alerte à chaque changement de statut.",['Notifications'],'notifications'],
        ['trust','5. Je télécharge mon rapport',"Dès qu'il est transmis, en PDF signé.",['Rapport PDF'],'rapport'],
    ]],
    'publier' => ['titre'=>'Publier une annonce','sub'=>'Démonstration : un vendeur met un terrain en ligne.','cta'=>['Publier un terrain','/publier.php'],'scenes'=>[
        ['brand','1. Je remplis les infos',"Localisation, superficie, prix, type de document.",['Prix & surface'],'publier'],
        ['trust','2. J\'ajoute photos & vidéo',"Je téléverse des photos et une vidéo du terrain.",['Médias'],'publier'],
        ['gold','3. Je joins les documents',"Les pièces qui rassurent les acheteurs.",['Documents'],'publier'],
        ['trust','4. Je publie',"Validation par l'administrateur avant mise en ligne.",['Validation'],'succes'],
        ['trust','5. Mon annonce est en ligne',"Visible dans les recherches et sur la carte.",['En ligne'],'succes'],
    ]],
    'traiter' => ['titre'=>'Traiter les vérifications','sub'=>'Démonstration : un agent instruit un dossier jusqu\'au rapport.','cta'=>['Documents suivis','/dashboard/documents.php'],'scenes'=>[
        ['brand','1. Je reçois un dossier',"Notification dès qu'un dossier m'est assigné.",['Assignation'],'notifications'],
        ['brand','2. J\'ouvre les documents',"Les pièces déposées par le client.",['Pièces client'],'documents'],
        ['trust','3. Je valide ou rejette',"J'examine chaque pièce ; le client est notifié.",['Valider','Rejeter'],'documents'],
        ['gold','4. Mission terrain',"Sur place : photos, limites et coordonnées GPS.",['GPS'],'map'],
        ['trust','5. Je rédige le rapport',"Constats, résultat et signature électronique.",['Signé'],'rapport-form'],
        ['trust','6. Je transmets au client',"Le client est notifié et télécharge son rapport.",['Transmission'],'rapport'],
    ]],
];

$slug = $_GET['scenario'] ?? 'presentation';
if (!isset($scenarios[$slug])) { $slug = 'presentation'; }
$S = $scenarios[$slug];
$scenes = $S['scenes'];
$pageTitle = 'Démo · ' . $S['titre'];
require __DIR__ . '/includes/header.php';
?>
<style>
  .scene { transition: opacity .5s ease, transform .5s ease; }
  .scene.is-off { opacity: 0; transform: translateY(14px) scale(.98); pointer-events: none; }
  .scene.is-on  { opacity: 1; transform: none; }
  .scene.is-on .win  { animation: pop .5s cubic-bezier(.2,.9,.3,1.2) both; }
  .scene.is-on .rise { animation: rise .55s ease .1s both; }
  .scene.is-on .chip { animation: rise .5s ease .2s both; }
  .hot { position: relative; }
  .scene.is-on .hot::after{ content:''; position:absolute; inset:-3px; border-radius:inherit; box-shadow:0 0 0 2px rgba(14,122,60,.55); animation: hot 1.4s ease-out infinite; }
  @keyframes pop { from{opacity:0;transform:translateY(10px) scale(.96)} to{opacity:1;transform:none} }
  @keyframes rise{ from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:none} }
  @keyframes hot { 0%{box-shadow:0 0 0 2px rgba(14,122,60,.55)} 70%{box-shadow:0 0 0 8px rgba(14,122,60,0)} 100%{box-shadow:0 0 0 8px rgba(14,122,60,0)} }
  .bar-fill{width:0}.bar-fill.run{transition:width var(--dur) linear;width:100%}
</style>

<section class="border-b border-slate-200 bg-gradient-to-br from-brand-50 to-white dark:border-slate-800 dark:from-brand-600/10 dark:to-slate-950">
  <div class="mx-auto max-w-5xl px-4 py-8 text-center sm:px-6">
    <a href="<?= url('/guide.php') ?>" class="mb-3 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"><i data-lucide="arrow-left" class="h-4 w-4"></i>Tous les guides</a>
    <span class="inline-flex items-center gap-2 rounded-full bg-brand px-3 py-1 text-sm font-semibold text-white"><i data-lucide="play-circle" class="h-4 w-4"></i>Démonstration animée</span>
    <h1 class="mt-3 text-2xl font-extrabold sm:text-3xl"><?= e($S['titre']) ?></h1>
    <p class="mx-auto mt-2 max-w-2xl text-sm text-slate-600 dark:text-slate-300"><?= e($S['sub']) ?></p>
  </div>
</section>

<section class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
  <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900">
    <div id="stage" class="relative min-h-[440px] bg-gradient-to-br from-slate-100 to-slate-50 p-6 dark:from-slate-950 dark:to-slate-900">
      <?php foreach ($scenes as $i => [$col,$titre,$desc,$chips,$mock]): ?>
        <div class="scene absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 <?= $i===0?'is-on':'is-off' ?>">
          <!-- Téléphone reproduisant l'écran réel de l'app -->
          <div class="win mx-auto w-[236px] rounded-[2rem] border-[7px] border-slate-800 bg-slate-800 shadow-2xl dark:border-slate-950 dark:bg-slate-950">
            <div class="relative overflow-hidden rounded-[1.45rem] bg-white dark:bg-slate-900">
              <!-- encoche -->
              <div class="absolute left-1/2 top-0 z-10 h-3.5 w-16 -translate-x-1/2 rounded-b-xl bg-slate-800 dark:bg-slate-950"></div>
              <!-- barre d'état -->
              <div class="flex items-center justify-between px-4 pb-0.5 pt-1.5 text-[8px] font-semibold text-slate-400">
                <span>9:41</span>
                <span class="flex items-center gap-1"><i data-lucide="signal" class="h-2.5 w-2.5"></i><i data-lucide="wifi" class="h-2.5 w-2.5"></i><i data-lucide="battery-full" class="h-2.5 w-2.5"></i></span>
              </div>
              <!-- barre d'application -->
              <div class="flex items-center justify-between border-b border-slate-100 px-3 pb-1.5 pt-0.5 dark:border-slate-800">
                <span class="text-[9px] font-extrabold tracking-tight"><span class="text-brand dark:text-white">SECUR</span><span class="text-accent">SUUF</span></span>
                <i data-lucide="menu" class="h-3 w-3 text-slate-400"></i>
              </div>
              <div class="min-h-[210px] p-3 text-left"><?= ecran($mock) ?></div>
              <!-- barre de navigation du téléphone -->
              <div class="mx-auto mb-1.5 mt-1 h-1 w-16 rounded-full bg-slate-300 dark:bg-slate-700"></div>
            </div>
          </div>
          <!-- Légende de l'action -->
          <div class="text-center">
            <p class="rise flex items-center justify-center gap-2 text-lg font-extrabold sm:text-xl"><span class="grid h-6 w-6 place-items-center rounded-full bg-<?= $col ?> text-xs text-white"><?= $i+1 ?></span><?= e($titre) ?></p>
            <p class="rise mt-1 max-w-lg text-sm text-slate-600 dark:text-slate-300"><?= e($desc) ?></p>
            <div class="mt-2 flex flex-wrap justify-center gap-1.5">
              <?php foreach ($chips as $c): ?><span class="chip rounded-full bg-<?= $col ?>-50 px-2.5 py-0.5 text-xs font-semibold text-<?= $col ?>-700 dark:bg-<?= $col ?>-600/15 dark:text-<?= $col ?>-300"><?= $c ?></span><?php endforeach; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="absolute right-4 top-4 rounded-full bg-white/80 px-3 py-1 text-xs font-bold text-slate-500 backdrop-blur dark:bg-slate-800/80"><span id="stepNum">1</span> / <?= count($scenes) ?></div>
    </div>

    <div class="h-1.5 w-full bg-slate-200 dark:bg-slate-800"><div id="bar" class="bar-fill h-full bg-gradient-to-r from-brand to-trust"></div></div>

    <div class="flex items-center justify-between gap-3 border-t border-slate-200 p-4 dark:border-slate-800">
      <button id="btnReplay" class="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="rotate-ccw" class="h-4 w-4"></i>Rejouer</button>
      <div class="flex items-center gap-2">
        <button id="btnPrev" class="grid h-10 w-10 place-items-center rounded-full border border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="skip-back" class="h-4 w-4"></i></button>
        <button id="btnPlay" class="grid h-12 w-12 place-items-center rounded-full bg-brand text-white hover:bg-brand-700"><i data-lucide="pause" class="h-5 w-5"></i></button>
        <button id="btnNext" class="grid h-10 w-10 place-items-center rounded-full border border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="skip-forward" class="h-4 w-4"></i></button>
      </div>
      <a href="<?= url($S['cta'][1]) ?>" class="flex items-center gap-2 rounded-xl bg-trust px-4 py-2 text-sm font-semibold text-white hover:bg-trust-700"><i data-lucide="arrow-right" class="h-4 w-4"></i><?= e($S['cta'][0]) ?></a>
    </div>
  </div>

  <div class="mt-6 grid gap-2 sm:grid-cols-3 lg:grid-cols-<?= min(6, count($scenes)) ?>">
    <?php foreach ($scenes as $i => [$col,$titre,$desc,$chips,$mock]): ?>
      <button data-jump="<?= $i ?>" class="jump flex items-center gap-2 rounded-xl border border-slate-200 p-2.5 text-left transition hover:border-brand dark:border-slate-800">
        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-<?= $col ?>-50 text-<?= $col ?>-600 text-xs font-bold dark:bg-<?= $col ?>-600/15"><?= $i+1 ?></span>
        <span class="text-xs font-semibold leading-tight"><?= e($titre) ?></span>
      </button>
    <?php endforeach; ?>
  </div>
</section>

<script>
(function () {
  const TOTAL = <?= count($scenes) ?>, DUR = 5200;
  const scenes = [...document.querySelectorAll('.scene')];
  const bar = document.getElementById('bar'), stepNum = document.getElementById('stepNum'), btnPlay = document.getElementById('btnPlay');
  const jumps = [...document.querySelectorAll('.jump')];
  let i = 0, playing = true, timer = null;
  function paintJumps(){ jumps.forEach((b,n)=>{ b.classList.toggle('!border-brand',n===i); b.classList.toggle('bg-brand-50',n===i); }); }
  function runBar(){ bar.classList.remove('run'); bar.style.setProperty('--dur',DUR+'ms'); void bar.offsetWidth; if(playing) bar.classList.add('run'); }
  function render(){ scenes.forEach((s,n)=>{ s.classList.toggle('is-on',n===i); s.classList.toggle('is-off',n!==i); }); stepNum.textContent=i+1; paintJumps(); runBar(); if(window.lucide) lucide.createIcons(); }
  function schedule(){ clearTimeout(timer); if(!playing) return; timer=setTimeout(()=>{ i=(i+1)%TOTAL; render(); schedule(); },DUR); }
  function go(n){ i=(n+TOTAL)%TOTAL; render(); schedule(); }
  function setPlaying(p){ playing=p; btnPlay.innerHTML='<i data-lucide="'+(p?'pause':'play')+'" class="h-5 w-5"></i>'; if(window.lucide) lucide.createIcons(); if(p){ runBar(); schedule(); } else { clearTimeout(timer); bar.classList.remove('run'); } }
  btnPlay.addEventListener('click',()=>setPlaying(!playing));
  document.getElementById('btnNext').addEventListener('click',()=>go(i+1));
  document.getElementById('btnPrev').addEventListener('click',()=>go(i-1));
  document.getElementById('btnReplay').addEventListener('click',()=>{ i=0; setPlaying(true); render(); });
  jumps.forEach((b,n)=>b.addEventListener('click',()=>go(n)));
  render(); schedule();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
