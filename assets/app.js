// Theme toggle and modal utilities
(function () {
  const doc = document.documentElement;
  const btn = document.getElementById('themeToggle');
  const icon = document.getElementById('themeIcon');
  const sidebarBtn = document.getElementById('sidebarToggle');
  function getTheme() {
    return doc.getAttribute('data-theme') || 'dark';
  }
  function setTheme(t) {
    doc.setAttribute('data-theme', t);
    try { localStorage.setItem('theme', t); } catch (e) {}
    if (icon) {
      icon.classList.remove('ri-moon-line', 'ri-sun-line');
      icon.classList.add(t === 'light' ? 'ri-moon-line' : 'ri-sun-line');
    }
  }
  if (btn) {
    // init label
    setTheme(localStorage.getItem('theme') || getTheme());
    btn.addEventListener('click', function () {
      setTheme(getTheme() === 'light' ? 'dark' : 'light');
    });
  }

  // Sidebar toggle for mobile
  function toggleSidebar(force) {
    const body = document.body;
    const willOpen = typeof force === 'boolean' ? force : !body.classList.contains('sidebar-open');
    body.classList.toggle('sidebar-open', willOpen);
    // lock body scroll when open
    body.style.overflow = willOpen ? 'hidden' : '';
  }
  if (sidebarBtn) {
    sidebarBtn.addEventListener('click', function () { toggleSidebar(); });
  }
  // Close sidebar on ESC
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') toggleSidebar(false);
  });
  // Close sidebar on backdrop click
  const backdrop = document.querySelector('.sidebar-backdrop');
  if (backdrop) {
    backdrop.addEventListener('click', function () { toggleSidebar(false); });
  }

  // Modal helpers
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('show');
  };
  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('show');
  };

  // Close modal if click backdrop
  document.addEventListener('click', function (e) {
    const backdrop = e.target.closest('.modal-backdrop');
    if (backdrop && e.target === backdrop) {
      backdrop.classList.remove('show');
    }
  });
  
  // Auto-dismiss flash alerts after 5 seconds
  (function autoDismissAlerts() {
    function schedule(el){
      if (!el || el.dataset.autodismiss === '1') return;
      el.dataset.autodismiss = '1';
      setTimeout(function(){
        try {
          el.style.transition = el.style.transition ? el.style.transition + ', opacity .4s ease' : 'opacity .4s ease';
          el.style.opacity = '0';
          setTimeout(function(){ if (el && el.parentNode) el.parentNode.removeChild(el); }, 250);
        } catch(e){}
      }, 5000);
    }

    try {
      // Initial scan
      document.querySelectorAll('.alert').forEach(schedule);
      // Fallback periodic scan (for server-rendered flashes on some pages)
      var scans = 0;
      var iv = setInterval(function(){
        document.querySelectorAll('.alert').forEach(schedule);
        scans++;
        if (scans > 10) clearInterval(iv); // stop after ~10s
      }, 1000);
      // Observe for newly added alerts
      var obs = new MutationObserver(function(muts){
        muts.forEach(function(m){
          m.addedNodes && m.addedNodes.forEach(function(n){
            if (!(n instanceof Element)) return;
            if (n.matches && (n.matches('.alert'))) {
              schedule(n);
            } else {
              n.querySelectorAll && n.querySelectorAll('.alert').forEach(schedule);
            }
          });
        });
      });
      obs.observe(document.body || document.documentElement, { childList: true, subtree: true });
    } catch (e) {}
  })();
})();
