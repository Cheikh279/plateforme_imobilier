</main>

<footer class="mt-24 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
  <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
    <div class="grid gap-10 md:grid-cols-2 lg:grid-cols-4">
      <div>
        <a href="<?= url('/') ?>" class="flex items-center gap-2.5">
          <span class="grid h-11 w-11 place-items-center">
            <svg viewBox="0 0 100 100" class="h-10 w-10">
              <path d="M50 5 L87 19 V49 C87 72 71 88 50 96 C29 88 13 72 13 49 V19 Z" fill="#0C2340"/>
              <path d="M50 12 L82 24 V49 C82 69 68 83 50 90 Z" fill="#E11D2A"/>
              <path d="M30 40 L50 24 L70 40" stroke="#fff" stroke-width="6" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M33 55 L45 67 L70 40" stroke="#fff" stroke-width="9" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M20 70 C34 62 66 62 80 70" stroke="#0E7A3C" stroke-width="7" fill="none" stroke-linecap="round"/>
            </svg>
          </span>
          <span class="text-xl font-extrabold"><span class="dark:text-white">SECUR</span><span class="text-accent">SUUF</span></span>
        </a>
        <p class="mt-4 text-sm text-slate-500 dark:text-slate-400"><?= APP_SLOGAN ?>. La technologie au service de la sécurité foncière.</p>
        <div class="mt-5 flex gap-2">
          <?php foreach ([
              ['message-circle', lien_whatsapp('+221 33 800 00 00'), 'WhatsApp', '_blank'],
              ['mail', 'mailto:contact@secursuuf.sn', 'Email', ''],
              ['phone', 'tel:+22133800000', 'Téléphone', ''],
              ['map', url('/carte.php'), 'Carte des terrains', ''],
          ] as [$ic,$href,$titre,$tgt]): ?>
            <a href="<?= e($href) ?>" title="<?= e($titre) ?>" <?= $tgt?'target="'.$tgt.'" rel="noopener"':'' ?> class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100 text-slate-500 transition hover:bg-brand hover:text-white dark:bg-slate-800"><i data-lucide="<?= $ic ?>" class="h-4 w-4"></i></a>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <h4 class="text-sm font-bold uppercase tracking-wide text-slate-400">Plateforme</h4>
        <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
          <li><a href="<?= url('/sites.php') ?>" class="hover:text-brand">Nos sites</a></li>
          <li><a href="<?= url('/annonces.php') ?>" class="hover:text-brand">Acheter un terrain</a></li>
          <li><a href="<?= url('/publier.php') ?>" class="hover:text-brand">Vendre un terrain</a></li>
          <li><a href="<?= url('/carte.php') ?>" class="hover:text-brand">Carte interactive</a></li>
          <li><a href="<?= url('/estimation.php') ?>" class="hover:text-brand">Estimation IA</a></li>
          <li><a href="<?= url('/guide.php') ?>" class="hover:text-brand">Guides &amp; démos</a></li>
          <li><a href="<?= url('/assistant.php') ?>" class="hover:text-brand">Assistant IA</a></li>
        </ul>
      </div>
      <div>
        <h4 class="text-sm font-bold uppercase tracking-wide text-slate-400">Vérification</h4>
        <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
          <li><a href="<?= url('/verifier.php') ?>" class="hover:text-trust">Faire vérifier mon terrain</a></li>
          <li><a href="<?= url('/suivi.php') ?>" class="hover:text-trust">Suivre un dossier</a></li>
          <li><a href="<?= url('/demo.php?scenario=verification') ?>" class="hover:text-trust">Comment ça marche</a></li>
          <li><a href="<?= url('/annonces.php') ?>" class="hover:text-trust">Terrains vérifiés</a></li>
        </ul>
      </div>
      <div>
        <h4 class="text-sm font-bold uppercase tracking-wide text-slate-400">Contact</h4>
        <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
          <li class="flex items-center gap-2"><i data-lucide="map-pin" class="h-4 w-4 text-brand"></i>Dakar, Sénégal</li>
          <li class="flex items-center gap-2"><i data-lucide="phone" class="h-4 w-4 text-brand"></i>+221 33 800 00 00</li>
          <li class="flex items-center gap-2"><i data-lucide="mail" class="h-4 w-4 text-brand"></i>contact@secursuuf.sn</li>
        </ul>
      </div>
    </div>
    <div class="mt-12 flex flex-col items-center justify-between gap-4 border-t border-slate-200 pt-6 text-sm text-slate-500 dark:border-slate-800 sm:flex-row">
      <p>© <?= date('Y') ?> SECURSUUF —
        <a href="<?= url('/apropos.php') ?>" class="hover:text-brand">À propos</a> ·
        <a href="<?= url('/contact.php') ?>" class="hover:text-brand">Contact</a> ·
        <a href="<?= url('/admin/connexion.php') ?>" class="hover:text-brand">Espace pro</a> ·
        Tous droits réservés.</p>
      <div class="flex items-center gap-2 rounded-full bg-trust-50 px-3 py-1 text-xs font-semibold text-trust-700 dark:bg-trust-600/15">
        <i data-lucide="shield-check" class="h-4 w-4"></i>Paiements sécurisés · Données chiffrées AES
      </div>
    </div>
  </div>
</footer>

<!-- Bouton flottant Assistant IA -->
<a href="<?= url('/assistant.php') ?>" class="group fixed bottom-6 right-6 z-40 flex items-center gap-2 rounded-full bg-gradient-to-r from-brand to-trust px-4 py-3.5 text-white shadow-card transition hover:scale-105">
  <i data-lucide="sparkles" class="h-5 w-5"></i>
  <span class="hidden text-sm font-semibold sm:group-hover:inline">Assistant IA</span>
</a>

<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php if (!empty($useChart)): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script><?php endif; ?>
<script>
  // Icones
  lucide.createIcons();
  // Theme
  document.getElementById('themeToggle')?.addEventListener('click', function(){
    document.documentElement.classList.toggle('dark');
    localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
    lucide.createIcons();
  });
  // Fermer les menus au clic exterieur
  document.addEventListener('click', function(ev){
    document.querySelectorAll('[x-menu] > div').forEach(function(m){
      if(!m.parentElement.contains(ev.target)) m.classList.add('hidden');
    });
  }, true);
</script>
<script src="<?= url('/assets/js/main.js') ?>"></script>
</body>
</html>
