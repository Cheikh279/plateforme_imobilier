<?php
require_once __DIR__ . '/common.php';
require_role('notaire');
$u = current_user();
$uid = (int) $u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $venteId = (int) ($_POST['vente_id'] ?? 0);
    $do = $_POST['do'] ?? '';
    $map = ['valider'=>'en_mutation','finaliser'=>'finalisee'];
    if (isset($map[$do])) {
        db()->prepare('UPDATE ventes SET statut=?, notaire_id=? WHERE id=?')->execute([$map[$do],$uid,$venteId]);
        if ($do === 'finaliser') {
            $v = db()->prepare('SELECT terrain_id, acheteur_id FROM ventes WHERE id=?'); $v->execute([$venteId]); $v = $v->fetch();
            if ($v) {
                db()->prepare("UPDATE terrains SET statut='vendu' WHERE id=?")->execute([$v['terrain_id']]);
                db()->prepare("INSERT INTO historique (terrain_id,action,description,icone) VALUES (?,?,?,?)")
                   ->execute([$v['terrain_id'],'Mutation finalisée','Acte signé, propriété transférée','landmark']);
                if ($v['acheteur_id']) notifier((int)$v['acheteur_id'],'Mutation finalisée','La propriété vous a été officiellement transférée. Félicitations !','succes');
            }
        }
        flash('succes', $do==='finaliser' ? 'Mutation finalisée.' : 'Vente validée, mutation en cours.');
    }
    redirect('/dashboard/');
}

$ventes = db()->query("SELECT v.*, t.titre, t.reference tref, t.region, a.prenom a_prenom, a.nom a_nom
    FROM ventes v JOIN terrains t ON t.id=v.terrain_id LEFT JOIN utilisateurs a ON a.id=v.acheteur_id
    ORDER BY FIELD(v.statut,'acompte_paye','en_mutation','finalisee','reservation'), v.cree_le DESC")->fetchAll();
$enCours = count(array_filter($ventes, fn($v)=>in_array($v['statut'],['acompte_paye','en_mutation'])));
$finalisees = count(array_filter($ventes, fn($v)=>$v['statut']==='finalisee'));

dash_start($u, 'accueil');
?>
<h1 class="text-2xl font-extrabold">Espace notaire</h1>
<p class="text-slate-500">Validez les ventes et suivez les mutations de propriété.</p>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <?php
  stat_card('folder', count($ventes), 'Dossiers', 'brand');
  stat_card('loader', $enCours, 'En mutation', 'amber');
  stat_card('stamp', $finalisees, 'Finalisées', 'trust');
  stat_card('scale', '100%', 'Conformité', 'brand');
  ?>
</div>

<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft dark:border-slate-800 dark:bg-slate-900">
  <h3 class="font-bold">Dossiers de vente</h3>
  <div class="mt-4 space-y-3">
    <?php foreach ($ventes as $v): ?>
      <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="font-bold"><?= e($v['titre']) ?></p>
            <p class="text-xs text-slate-500">Réf. <?= e($v['reference']) ?> · Acheteur : <?= e(trim(($v['a_prenom']??'').' '.($v['a_nom']??'—'))) ?> · <?= e($v['region']) ?></p>
            <p class="mt-1 text-sm font-semibold text-brand"><?= format_prix($v['prix']) ?> <span class="text-xs font-normal text-slate-400">(acompte <?= format_prix($v['acompte']) ?>)</span></p>
          </div>
          <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $v['statut']==='finalisee'?'bg-trust-50 text-trust-700':'bg-amber-50 text-amber-700' ?>"><?= ucfirst(str_replace('_',' ',$v['statut'])) ?></span>
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
          <a href="<?= url('/passeport.php?id='.$v['terrain_id']) ?>" class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"><i data-lucide="file-text" class="h-4 w-4"></i>Consulter le dossier</a>
          <?php if ($v['statut'] === 'acompte_paye'): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="vente_id" value="<?= $v['id'] ?>"><input type="hidden" name="do" value="valider">
              <button class="flex items-center gap-2 rounded-lg bg-brand px-3 py-2 text-xs font-semibold text-white hover:bg-brand-700"><i data-lucide="check" class="h-4 w-4"></i>Valider la vente</button></form>
          <?php elseif ($v['statut'] === 'en_mutation'): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="vente_id" value="<?= $v['id'] ?>"><input type="hidden" name="do" value="finaliser">
              <button class="flex items-center gap-2 rounded-lg bg-trust px-3 py-2 text-xs font-semibold text-white hover:bg-trust-700"><i data-lucide="stamp" class="h-4 w-4"></i>Finaliser la mutation</button></form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if(!$ventes): ?><p class="text-sm text-slate-400">Aucun dossier de vente.</p><?php endif; ?>
  </div>
</div>
<?php dash_end(); ?>
