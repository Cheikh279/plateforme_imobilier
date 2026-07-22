<?php
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Contact';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    // Notifie les administrateurs
    foreach (db()->query("SELECT id FROM utilisateurs WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $aid) {
        notifier((int)$aid, 'Message de contact', substr(trim($_POST['nom']??'').' : '.trim($_POST['message']??''),0,480), 'info');
    }
    $sent = true;
}
$champ = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm outline-none focus:border-brand dark:border-slate-700 dark:bg-slate-950';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto max-w-5xl px-4 py-12 sm:px-6">
  <h1 class="text-3xl font-extrabold">Contactez-nous</h1>
  <p class="mt-2 text-slate-500">Une question ? Notre équipe vous répond.</p>
  <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_320px]">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
      <?php if ($sent): ?>
        <div class="flex items-center gap-3 rounded-xl bg-trust-50 p-4 text-trust-700 dark:bg-trust-600/10"><i data-lucide="check-circle" class="h-6 w-6"></i><div><p class="font-bold">Message envoyé !</p><p class="text-sm">Nous vous répondrons dans les plus brefs délais.</p></div></div>
      <?php else: ?>
      <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="mb-1.5 block text-sm font-semibold">Nom</label><input name="nom" required class="<?= $champ ?>"></div>
          <div><label class="mb-1.5 block text-sm font-semibold">Email</label><input type="email" name="email" required class="<?= $champ ?>"></div>
        </div>
        <div><label class="mb-1.5 block text-sm font-semibold">Sujet</label><input name="sujet" class="<?= $champ ?>"></div>
        <div><label class="mb-1.5 block text-sm font-semibold">Message</label><textarea name="message" rows="5" required class="<?= $champ ?>"></textarea></div>
        <button class="flex items-center gap-2 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-brand-700"><i data-lucide="send" class="h-5 w-5"></i>Envoyer</button>
      </form>
      <?php endif; ?>
    </div>
    <div class="space-y-3">
      <?php foreach ([['map-pin','Adresse','Dakar, Sénégal'],['phone','Téléphone','+221 33 800 00 00'],['mail','Email','contact@secursuuf.sn'],['clock','Horaires','Lun–Ven, 9h–18h']] as [$ic,$lb,$vl]): ?>
        <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
          <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-50 text-brand dark:bg-brand-600/15"><i data-lucide="<?= $ic ?>" class="h-5 w-5"></i></span>
          <div><p class="text-xs text-slate-500"><?= $lb ?></p><p class="font-semibold"><?= $vl ?></p></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
