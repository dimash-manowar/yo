// Assets/js/usuario/leccion.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.body.matches('[data-scope="usuario"]')) return;
  // Guard: solo si existe el contenedor de lección
  if (!document.getElementById('page-leccion')) return;

  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');

  document.addEventListener('DOMContentLoaded', () => {
    // Switch "Completada" (si existe)
    const chk = document.getElementById('chkCompletada');
    const LECCION_ID = document.getElementById('leccion_id')?.value
                    || document.querySelector('[data-leccion-id]')?.getAttribute('data-leccion-id');

    chk?.addEventListener('change', async (e) => {
      if (!LECCION_ID) return;
      const params = new URLSearchParams();
      params.append('leccion_id', LECCION_ID);
      params.append('estado', e.target.checked ? '1' : '0');
      if (CSRF) params.append('csrf', CSRF);

      try {
        const r = await fetch(BASE + 'Usuario/ToggleLeccionAjax', {
          method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body: params.toString(), credentials:'same-origin'
        });
        const j = await r.json();
        if (!j?.ok) throw 0;
        if (window.Swal) Swal.fire({
          toast:true, position:'top-end', timer:1200, showConfirmButton:false,
          icon: e.target.checked ? 'success' : 'info',
          title: e.target.checked ? 'Lección completada' : 'Marcada como pendiente'
        });
      } catch (err) {
        e.target.checked = !e.target.checked;
        if (window.Swal) Swal.fire({icon:'error', title:'No se pudo guardar'});
      }
    });

    // Navegación con flechas (si hay botones prev/next)
    const prevHref = document.querySelector('a.btn[href*="/Cursos/leccion/"].btn-outline-light')?.href;
    const nextHref = document.querySelector('a.btn[href*="/Cursos/leccion/"].btn-primary')?.href;
    document.addEventListener('keydown', (e) => {
      if (['INPUT','TEXTAREA'].includes(e.target.tagName)) return;
      if (e.key === 'ArrowLeft' && prevHref)  location.href = prevHref;
      if (e.key === 'ArrowRight' && nextHref) location.href = nextHref;
    });
  });
})();
