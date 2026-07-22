<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Assistant IA';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
  <div class="text-center">
    <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-gradient-to-br from-brand to-trust text-white"><i data-lucide="sparkles" class="h-7 w-7"></i></span>
    <h1 class="mt-4 text-3xl font-extrabold">Assistant IA SECURSUUF</h1>
    <p class="mt-2 text-slate-500">Posez vos questions sur l'achat, la vente, les documents et la vérification foncière.</p>
  </div>

  <div class="mt-8 flex h-[520px] flex-col rounded-3xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900">
    <div id="chat" class="flex-1 space-y-4 overflow-y-auto p-5">
      <div class="flex gap-3">
        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-to-br from-brand to-trust text-white"><i data-lucide="bot" class="h-5 w-5"></i></span>
        <div class="max-w-[80%] rounded-2xl rounded-tl-sm bg-slate-100 p-3.5 text-sm dark:bg-slate-800">
          Bonjour 👋 Je suis votre assistant SECURSUUF. Comment puis-je vous aider ? Choisissez une question ou écrivez la vôtre.
        </div>
      </div>
    </div>

    <div class="border-t border-slate-100 p-3 dark:border-slate-800">
      <div id="suggestions" class="mb-3 flex flex-wrap gap-2">
        <?php foreach ([
          'Quels documents faut-il pour acheter ?',
          'Comment acheter un terrain ?',
          'Comment faire une mutation ?',
          'Combien vaut mon terrain ?',
          'Comment faire vérifier un terrain ?',
        ] as $q): ?>
          <button onclick="ask(this.textContent)" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-brand hover:text-brand dark:border-slate-700 dark:text-slate-300"><?= $q ?></button>
        <?php endforeach; ?>
      </div>
      <form onsubmit="event.preventDefault(); ask(document.getElementById('msg').value); document.getElementById('msg').value='';" class="flex gap-2">
        <input id="msg" placeholder="Écrivez votre message..." class="flex-1 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
        <button class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand text-white hover:bg-brand-700"><i data-lucide="send" class="h-5 w-5"></i></button>
      </form>
    </div>
  </div>
</section>

<script>
const KB = [
  {k:['document','papier','faut-il','dossier'], a:"Pour acheter un terrain en toute sécurité, exigez : <b>le titre foncier</b> (ou le bail/délibération), le <b>plan cadastral</b>, un <b>certificat de non-litige</b>, et la <b>pièce d'identité du vendeur</b>. SECURSUUF peut vérifier l'authenticité de ces documents pour vous."},
  {k:['acheter','achat','comment achet'], a:"1) Recherchez un terrain et consultez son <b>passeport numérique</b>. 2) Contactez le vendeur. 3) Réservez en payant un <b>acompte sécurisé</b> (Wave, Orange Money…). 4) Un notaire prépare l'acte. 5) La <b>mutation</b> est suivie jusqu'à son terme."},
  {k:['mutation','muter','propriété','transfert'], a:"La mutation transfère officiellement la propriété. Étapes : dépôt du dossier, vérification des documents, intervention du <b>notaire</b>, paiement des droits, puis inscription au registre foncier. Suivez chaque étape depuis votre tableau de bord."},
  {k:['vaut','prix','estimation','valeur','combien'], a:"Notre <b>IA d'estimation</b> calcule une fourchette de prix selon le quartier, la surface, l'historique et les ventes voisines. Ouvrez une annonce pour voir l'estimation IA, ou lancez une vérification pour une évaluation détaillée."},
  {k:['vérif','verif','fraude','faux','litige','arnaque'], a:"Cliquez sur <b>« Faire vérifier mon terrain »</b>. Nous créons un dossier numéroté, l'IA analyse vos documents, un agent se rend sur le terrain, puis vous recevez un rapport : 🟢 Conforme, 🟡 Complément, 🟠 Incohérences ou 🔴 Risque de litige."},
];
function push(who, html){
  const chat = document.getElementById('chat');
  const bot = who==='bot';
  chat.insertAdjacentHTML('beforeend', `
    <div class="flex gap-3 ${bot?'':'flex-row-reverse'}">
      <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full ${bot?'bg-gradient-to-br from-brand to-trust text-white':'bg-slate-200 dark:bg-slate-700'}">${bot?'<i data-lucide=\'bot\' class=\'h-5 w-5\'></i>':'<i data-lucide=\'user\' class=\'h-5 w-5\'></i>'}</span>
      <div class="max-w-[80%] rounded-2xl ${bot?'rounded-tl-sm bg-slate-100 dark:bg-slate-800':'rounded-tr-sm bg-brand text-white'} p-3.5 text-sm">${html}</div>
    </div>`);
  lucide.createIcons();
  chat.scrollTop = chat.scrollHeight;
}
function reply(q){
  const low = q.toLowerCase();
  const hit = KB.find(e => e.k.some(k => low.includes(k)));
  return hit ? hit.a : "Bonne question ! Pour une réponse précise, décrivez votre situation ou utilisez le module <a href='<?= url('/verifier.php') ?>' class='underline font-semibold'>de vérification</a>. Un conseiller peut aussi vous accompagner.";
}
function ask(q){
  if(!q || !q.trim()) return;
  push('user', q.replace(/</g,'&lt;'));
  const chat = document.getElementById('chat');
  chat.insertAdjacentHTML('beforeend','<div id="typing" class="flex gap-3"><span class="grid h-9 w-9 place-items-center rounded-full bg-gradient-to-br from-brand to-trust text-white"><i data-lucide="bot" class="h-5 w-5"></i></span><div class="rounded-2xl bg-slate-100 p-3.5 dark:bg-slate-800"><span class="inline-flex gap-1"><span class="h-2 w-2 animate-bounce rounded-full bg-slate-400"></span><span class="h-2 w-2 animate-bounce rounded-full bg-slate-400" style="animation-delay:.15s"></span><span class="h-2 w-2 animate-bounce rounded-full bg-slate-400" style="animation-delay:.3s"></span></span></div></div>');
  lucide.createIcons(); chat.scrollTop = chat.scrollHeight;
  setTimeout(()=>{ document.getElementById('typing')?.remove(); push('bot', reply(q)); }, 700);
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
