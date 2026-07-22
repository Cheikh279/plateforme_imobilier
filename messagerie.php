<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pageTitle = 'Messagerie';
$me = (int) current_user()['id'];

// -- Envoi d'une reponse --
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $tid   = (int) ($_POST['terrain_id'] ?? 0);
    $to    = (int) ($_POST['destinataire_id'] ?? 0);
    $texte = trim($_POST['contenu'] ?? '');
    if ($tid && $to && $texte !== '') {
        db()->prepare('INSERT INTO messages (terrain_id,expediteur_id,destinataire_id,contenu) VALUES (?,?,?,?)')
           ->execute([$tid, $me, $to, $texte]);
        notifier($to, 'Nouveau message', mb_substr($texte, 0, 120), 'info', '/messagerie.php?terrain='.$tid.'&with='.$me);
    }
    redirect('/messagerie.php?terrain=' . $tid . '&with=' . $to);
}

// -- Liste des conversations --
// $me est un entier sûr (cast), on l'injecte directement : MySQL n'accepte pas
// la réutilisation d'un même paramètre nommé en mode prepared natif.
$conversations = db()->query("
    SELECT t.id tid, t.titre,
      CASE WHEN m.expediteur_id=$me THEN m.destinataire_id ELSE m.expediteur_id END AS other_id,
      MAX(m.cree_le) last_at,
      SUM(CASE WHEN m.destinataire_id=$me AND m.lu=0 THEN 1 ELSE 0 END) unread
    FROM messages m JOIN terrains t ON t.id=m.terrain_id
    WHERE (m.expediteur_id=$me OR m.destinataire_id=$me) AND m.expediteur_id IS NOT NULL AND m.destinataire_id IS NOT NULL
    GROUP BY t.id, other_id ORDER BY last_at DESC")->fetchAll();
// Noms des interlocuteurs : une seule requete groupee (evite le N+1)
$otherIds = array_values(array_unique(array_filter(array_map('intval', array_column($conversations, 'other_id')))));
$partners = [];
if ($otherIds) {
    $in = implode(',', $otherIds);   // entiers castes : injection impossible
    foreach (db()->query("SELECT id,prenom,nom,role FROM utilisateurs WHERE id IN ($in)") as $p) {
        $partners[(int) $p['id']] = $p;
    }
}
foreach ($conversations as &$c) { $c['partner'] = $partners[(int) $c['other_id']] ?? null; }
unset($c);

// -- Fil selectionne --
$tid = (int) ($_GET['terrain'] ?? 0);
$with = (int) ($_GET['with'] ?? 0);
$thread = []; $terrain = null; $partner = null;
if ($tid && $with) {
    // On borne le fil aux 200 derniers messages (montee en charge), puis on remet l'ordre chronologique
    $th = db()->prepare("SELECT * FROM messages WHERE terrain_id=? AND ((expediteur_id=? AND destinataire_id=?) OR (expediteur_id=? AND destinataire_id=?)) ORDER BY cree_le DESC LIMIT 200");
    $th->execute([$tid, $me, $with, $with, $me]);
    $thread = array_reverse($th->fetchAll());
    db()->prepare('UPDATE messages SET lu=1 WHERE terrain_id=? AND destinataire_id=? AND expediteur_id=?')->execute([$tid, $me, $with]);
    $t = db()->prepare('SELECT id,titre FROM terrains WHERE id=?'); $t->execute([$tid]); $terrain = $t->fetch();
    $p = db()->prepare('SELECT prenom,nom,role FROM utilisateurs WHERE id=?'); $p->execute([$with]); $partner = $p->fetch();
}
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
  <h1 class="text-2xl font-extrabold">Messagerie</h1>
  <p class="text-slate-500">Échangez avec les acheteurs et vendeurs.</p>

  <div class="mt-6 grid gap-4 lg:grid-cols-[320px_1fr]">
    <!-- Liste -->
    <aside class="h-fit overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <?php if (!$conversations): ?>
        <p class="p-6 text-sm text-slate-400">Aucune conversation pour le moment.</p>
      <?php endif; ?>
      <?php foreach ($conversations as $c): $active = ($c['tid']==$tid && $c['other_id']==$with); ?>
        <a href="<?= url('/messagerie.php?terrain='.$c['tid'].'&with='.$c['other_id']) ?>" class="flex items-center gap-3 border-b border-slate-100 p-3 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800 <?= $active?'bg-brand-50 dark:bg-brand-600/15':'' ?>">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gradient-to-br from-brand to-trust font-bold text-white"><?= strtoupper(substr($c['partner']['prenom']??'?',0,1)) ?></span>
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-bold"><?= e(($c['partner']['prenom']??'').' '.($c['partner']['nom']??'')) ?></p>
            <p class="truncate text-xs text-slate-500"><?= e($c['titre']) ?></p>
          </div>
          <?php if ($c['unread']>0): ?><span class="grid h-5 min-w-5 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white"><?= (int)$c['unread'] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </aside>

    <!-- Fil -->
    <div class="flex min-h-[520px] flex-col rounded-2xl border border-slate-200 bg-white shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <?php if (!$terrain): ?>
        <div class="grid flex-1 place-items-center text-center text-slate-400">
          <div><i data-lucide="messages-square" class="mx-auto h-12 w-12"></i><p class="mt-2">Sélectionnez une conversation</p></div>
        </div>
      <?php else: ?>
        <div class="flex items-center gap-3 border-b border-slate-100 p-4 dark:border-slate-800">
          <span class="grid h-10 w-10 place-items-center rounded-full bg-gradient-to-br from-brand to-trust font-bold text-white"><?= strtoupper(substr($partner['prenom']??'?',0,1)) ?></span>
          <div><p class="font-bold"><?= e(($partner['prenom']??'').' '.($partner['nom']??'')) ?> <span class="text-xs font-normal text-slate-400">· <?= role_label($partner['role']??'') ?></span></p>
          <a href="<?= url('/annonce.php?id='.$terrain['id']) ?>" class="text-xs text-brand hover:underline"><?= e($terrain['titre']) ?></a></div>
        </div>
        <div class="flex-1 space-y-3 overflow-y-auto p-4">
          <?php foreach ($thread as $msg): $mine = $msg['expediteur_id']==$me; ?>
            <div class="flex <?= $mine?'justify-end':'' ?>">
              <div class="max-w-[75%] rounded-2xl px-4 py-2.5 text-sm <?= $mine?'rounded-tr-sm bg-brand text-white':'rounded-tl-sm bg-slate-100 dark:bg-slate-800' ?>">
                <?= nl2br(e($msg['contenu'])) ?>
                <p class="mt-1 text-[10px] <?= $mine?'text-white/70':'text-slate-400' ?>"><?= time_ago($msg['cree_le']) ?></p>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <form method="post" class="flex gap-2 border-t border-slate-100 p-3 dark:border-slate-800">
          <?= csrf_field() ?>
          <input type="hidden" name="terrain_id" value="<?= $terrain['id'] ?>">
          <input type="hidden" name="destinataire_id" value="<?= $with ?>">
          <input name="contenu" required placeholder="Votre message..." class="flex-1 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950">
          <button class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand text-white hover:bg-brand-700"><i data-lucide="send" class="h-5 w-5"></i></button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
