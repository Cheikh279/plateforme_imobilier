<?php
require_once __DIR__ . '/../includes/functions.php';

/** Ouvre la coquille du tableau de bord (header + sidebar). */
function dash_start(array $u, string $active = 'accueil', bool $useChart = false): void
{
    $GLOBALS['useChart'] = $useChart;
    $pageTitle = 'Tableau de bord';
    require __DIR__ . '/../includes/header.php';

    $role = $u['role'];
    $links = [
        'accueil' => ['Vue d\'ensemble', 'layout-dashboard', '/dashboard/'],
    ];
    $roleLinks = [
        'acheteur' => [
            'annonces'  => ['Rechercher un terrain','search','/annonces.php'],
            'mesverifs' => ['Mes vérifications','folder-check','/dashboard/verifications.php'],
            'verifier'  => ['Faire vérifier','shield-check','/verifier.php'],
            'suivi'     => ['Suivre un dossier','route','/suivi.php'],
        ],
        'vendeur' => [
            'publier'  => ['Publier un terrain','plus-circle','/publier.php'],
            'verifs'   => ['Vérifications reçues','shield-check','/dashboard/agent.php'],
            'documents'=> ['Documents suivis','folder-open','/dashboard/documents.php'],
            'annonces' => ['Voir les annonces','search','/annonces.php'],
        ],
        'agent' => [
            'verifs'    => ['Mes dossiers','clipboard-list','/dashboard/agent.php'],
            'documents' => ['Documents suivis','folder-open','/dashboard/documents.php'],
            'verifier'  => ['Module vérification','shield-check','/verifier.php'],
        ],
        'notaire' => [
            'annonces' => ['Terrains','search','/annonces.php'],
        ],
        'admin' => [
            'verifs'   => ['Vérifications','shield-check','/dashboard/agent.php'],
            'documents'=> ['Documents suivis','folder-open','/dashboard/documents.php'],
            'securite' => ['Sécurité & audit','shield','/dashboard/securite.php'],
            'annonces' => ['Annonces','search','/annonces.php'],
            'carte'    => ['Carte','map','/carte.php'],
        ],
    ];
    $links += $roleLinks[$role] ?? [];
    ?>
    <div class="mx-auto max-w-7xl gap-6 px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[260px_1fr]">
      <aside class="mb-6 h-fit rounded-2xl border border-slate-200 bg-white p-4 shadow-soft dark:border-slate-800 dark:bg-slate-900 lg:sticky lg:top-24 lg:mb-0">
        <div class="flex items-center gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-950">
          <?= avatar_html($u, 'h-11 w-11', 'rounded-full', 'text-lg') ?>
          <div class="min-w-0"><p class="truncate font-bold"><?= e($u['prenom'].' '.$u['nom']) ?></p>
          <p class="text-xs text-brand"><?= role_label($role) ?></p></div>
        </div>
        <nav class="mt-4 space-y-1">
          <?php foreach ($links as $key => [$label,$icon,$href]): $is = $key === $active; ?>
            <a href="<?= url($href) ?>" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold <?= $is?'bg-brand text-white':'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' ?>">
              <i data-lucide="<?= $icon ?>" class="h-4 w-4"></i><?= $label ?>
            </a>
          <?php endforeach; ?>
          <a href="<?= url('/deconnexion.php') ?>" class="mt-2 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"><i data-lucide="log-out" class="h-4 w-4"></i>Déconnexion</a>
        </nav>
      </aside>
      <div class="min-w-0">
    <?php
}

function dash_end(): void
{
    echo '</div></div>';
    $useChart = $GLOBALS['useChart'] ?? false;   // expose au footer (scope de fonction)
    require __DIR__ . '/../includes/footer.php';
}

/** Carte statistique (cliquable si $href fourni). */
function stat_card(string $icon, $val, string $label, string $color = 'brand', ?string $href = null): void
{
    $base = 'block rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900';
    if ($href) {
        echo '<a href="'.e($href).'" class="'.$base.' transition hover:-translate-y-0.5 hover:border-brand hover:shadow-card">';
        $detail = '<span class="ml-1 text-[10px] font-semibold text-brand">▸ détails</span>';
    } else {
        echo '<div class="'.$base.'">';
        $detail = '';
    }
    echo '<span class="grid h-10 w-10 place-items-center rounded-xl bg-'.$color.'-50 text-'.$color.'-600 dark:bg-'.$color.'-600/15"><i data-lucide="'.$icon.'" class="h-5 w-5"></i></span>
      <p class="mt-3 text-2xl font-extrabold">'.e((string)$val).'</p>
      <p class="text-sm text-slate-500">'.e($label).' '.$detail.'</p>';
    echo $href ? '</a>' : '</div>';
}

/** Notifications recentes de l'utilisateur. */
function dash_notifications(int $userId): void
{
    $n = db()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY cree_le DESC LIMIT 6');
    $n->execute([$userId]);
    $rows = $n->fetchAll();
    db()->prepare('UPDATE notifications SET lu=1 WHERE user_id=?')->execute([$userId]);
    echo '<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
      <h3 class="flex items-center gap-2 font-bold"><i data-lucide="bell" class="h-5 w-5 text-brand"></i>Notifications</h3><div class="mt-3 space-y-2">';
    if (!$rows) echo '<p class="text-sm text-slate-400">Aucune notification.</p>';
    foreach ($rows as $r) {
        $ic = ['succes'=>'check-circle','alerte'=>'alert-triangle','paiement'=>'credit-card','verification'=>'shield-check','info'=>'info'][$r['type']] ?? 'info';
        echo '<div class="flex gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-950">
          <i data-lucide="'.$ic.'" class="h-4 w-4 shrink-0 text-brand"></i>
          <div class="min-w-0"><p class="text-sm font-semibold">'.e($r['titre']).'</p>
          <p class="text-xs text-slate-500">'.e($r['message']).'</p>
          <p class="mt-0.5 text-[11px] text-slate-400">'.time_ago($r['cree_le']).'</p></div></div>';
    }
    echo '</div></div>';
}
