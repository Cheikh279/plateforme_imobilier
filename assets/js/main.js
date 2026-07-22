// SECURSUUF - scripts communs

// Reveal on scroll
(function () {
  const els = document.querySelectorAll('.reveal');
  if (!els.length) return;
  const io = new IntersectionObserver((entries) => {
    entries.forEach((en) => { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
  }, { threshold: 0.12 });
  els.forEach((el) => io.observe(el));
})();

// Compteurs animes (stats)
(function () {
  const nums = document.querySelectorAll('[data-count]');
  if (!nums.length) return;
  const run = (el) => {
    const target = parseFloat(el.dataset.count);
    const suffix = el.dataset.suffix || '';
    let cur = 0; const step = target / 60;
    const tick = () => {
      cur += step;
      if (cur < target) { el.textContent = Math.floor(cur).toLocaleString('fr-FR') + suffix; requestAnimationFrame(tick); }
      else el.textContent = target.toLocaleString('fr-FR') + suffix;
    };
    tick();
  };
  const io = new IntersectionObserver((entries) => {
    entries.forEach((en) => { if (en.isIntersecting) { run(en.target); io.unobserve(en.target); } });
  }, { threshold: 0.5 });
  nums.forEach((n) => io.observe(n));
})();

// Galerie : changer l'image principale
function setMainImage(src, btn) {
  const main = document.getElementById('galleryMain');
  if (main) main.src = src;
  document.querySelectorAll('[data-thumb]').forEach((t) => t.classList.remove('ring-2', 'ring-brand'));
  if (btn) btn.classList.add('ring-2', 'ring-brand');
}

// Multi-etapes (formulaire de verification)
function goStep(n) {
  document.querySelectorAll('[data-step]').forEach((s) => s.classList.add('hidden'));
  const target = document.querySelector('[data-step="' + n + '"]');
  if (target) target.classList.remove('hidden');
  document.querySelectorAll('[data-dot]').forEach((d) => {
    const i = parseInt(d.dataset.dot);
    d.classList.toggle('bg-brand', i <= n);
    d.classList.toggle('text-white', i <= n);
    d.classList.toggle('bg-slate-200', i > n);
    d.classList.toggle('text-slate-400', i > n);
  });
  window.scrollTo({ top: document.getElementById('verifForm')?.offsetTop - 100, behavior: 'smooth' });
}
