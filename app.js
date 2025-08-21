// Assets/js/usuario/app.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.body.matches('[data-scope="usuario"]')) return;
  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');

  document.addEventListener('DOMContentLoaded', () => {
    // ==== Bloque de Noticias (solo si están los nodos) ====
    const lista = document.getElementById('listaNoticias');
    const select = document.getElementById('filtroCategoriaNoticias');
    const btnRecargar = document.getElementById('btnRecargarNoticias');

    if (lista && select && btnRecargar) {
      const badgeClass = (cat) => {
        const c = (cat || '').toLowerCase();
        if (c.includes('web')) return 'primary';
        if (c.includes('unity') || c.includes('video')) return 'success';
        if (c.includes('blend') || c.includes('3d')) return 'warning';
        return 'secondary';
      };

      const tplCard = (n) => {
        const img = n.portada?.length ? n.portada : (BASE + 'Assets/imagen/frontal.jpg');
        const url = n.slug ? (BASE + 'blog/' + n.slug) : (BASE + 'blog/post/' + n.id);
        const cat = n.categoria || 'General';
        const leido = Number(n.leido) === 1;

        return `
          <div class="col-12 col-md-6 col-lg-4">
            <div class="card bg-dark border-0 shadow-sm h-100">
              <div class="ratio ratio-16x9 bg-black">
                <img src="${img}" class="img-fluid object-fit-cover" alt="portada de ${UI.esc(n.titulo||'')}">
              </div>
              <div class="card-body d-flex flex-column">
                <div class="d-flex align-items-center gap-2 mb-2">
                  <span class="badge bg-${badgeClass(cat)}">${UI.esc(UI.cap(cat))}</span>
                  ${leido ? '<span class="badge bg-success"><i class="bi bi-check-circle"></i> Leído</span>' : ''}
                  <small class="text-muted ms-auto"><i class="bi bi-calendar-event"></i> ${n.creado_at ? UI.fecha(n.creado_at) : ''}</small>
                </div>
                <h6 class="mb-1"><a class="link-light text-decoration-none" href="${url}">${UI.esc(n.titulo||'')}</a></h6>
                <p class="text-secondary small mb-3">${UI.esc((n.extracto||'').replace(/<[^>]*>/g,''))}</p>
                <div class="mt-auto d-flex gap-2">
                  <a class="btn btn-sm btn-primary" href="${url}"><i class="bi bi-box-arrow-up-right"></i> Abrir</a>
                  <button class="btn btn-sm ${leido?'btn-outline-success':'btn-outline-light'} btn-marcar-leido"
                          data-post-id="${n.id}" ${leido?'disabled':''}>
                    <i class="bi bi-bookmark-check"></i> ${leido?'Leído':'Marcar leído'}
                  </button>
                </div>
              </div>
            </div>
          </div>`;
      };

      async function cargarNoticias() {
        lista.innerHTML = `<div class="col-12"><div class="text-center text-secondary py-4">
          <div class="spinner-border spinner-border-sm me-2"></div>Cargando noticias...
        </div></div>`;

        const form = new URLSearchParams();
        form.append('categoria', select.value || 'todas');
        form.append('limite', '6');
        if (CSRF) form.append('csrf', CSRF);

        try {
          const res = await fetch(BASE + 'Usuario/NoticiasAjax', {
            method: 'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: form.toString(),
            credentials: 'same-origin'
          });
          if (!res.ok) throw new Error('HTTP ' + res.status);
          const json = await res.json();
          if (!json.ok) throw new Error('Respuesta no OK');

          const items = Array.isArray(json.items) ? json.items : [];
          lista.innerHTML = items.length
            ? items.map(tplCard).join('')
            : `<div class="col-12"><p class="text-muted mb-0">No hay noticias para esta categoría.</p></div>`;

          lista.querySelectorAll('.btn-marcar-leido').forEach(btn => {
            btn.addEventListener('click', async (e) => {
              const id = e.currentTarget.getAttribute('data-post-id');
              const f = new URLSearchParams(); f.append('post_id', id); if (CSRF) f.append('csrf', CSRF);
              try {
                const r = await fetch(BASE + 'Usuario/MarcarNoticiaLeida', {
                  method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                  body:f.toString(), credentials:'same-origin'
                });
                const j = await r.json();
                if (!j?.ok) throw 0;
                if (window.Swal) Swal.fire({toast:true,position:'top-end',timer:1500,showConfirmButton:false,icon:'success',title:'Marcado como leído'});
                e.currentTarget.classList.remove('btn-outline-light');
                e.currentTarget.classList.add('btn-outline-success');
                e.currentTarget.textContent = 'Leído';
                e.currentTarget.disabled = true;
              } catch {}
            });
          });
        } catch (err) {
          console.error(err);
          lista.innerHTML = `<div class="col-12"><div class="alert alert-danger">No se pudieron cargar las noticias.</div></div>`;
        }
      }

      select.addEventListener('change', cargarNoticias);
      btnRecargar.addEventListener('click', cargarNoticias);
      cargarNoticias();
    }
  });
})();
