// Assets/js/usuario/layout.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.body.matches('[data-scope="usuario"]')) return;

  document.addEventListener('DOMContentLoaded', () => {
    // Toggle sidebar móvil
    const btn = document.getElementById('btn-sidebar-user');
    const aside = document.querySelector('.usuario-sidebar');
    btn?.addEventListener('click', () => aside?.classList.toggle('d-none'));

    // Offcanvas notificaciones (si existe)
    const btnNoti = document.getElementById('btn-noti-user');
    const ocEl = document.getElementById('offcanvasNotiUser');
    btnNoti?.addEventListener('click', (e) => {
      e.preventDefault();
      if (!ocEl) return;
      let oc = bootstrap.Offcanvas.getInstance(ocEl);
      if (!oc) oc = new bootstrap.Offcanvas(ocEl, { backdrop: true, scroll: false });
      oc.show();
    });
  });
})();
