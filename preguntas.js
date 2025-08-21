// Assets/js/usuario/preguntas.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.body.matches('[data-scope="usuario"]')) return;
  const form = document.getElementById('form-pregunta');
  if (!form) return; // solo si hay Q&A

  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');
  const grid = document.getElementById('grid-hilo');
  const htmlOc = document.getElementById('html-oculto');
  const editorEl = document.getElementById('editor-duda');
  const btnEnv = document.getElementById('btn-enviar');

  let quill = null;
  if (editorEl && window.Quill) {
    quill = new Quill(editorEl, {
      theme: 'snow',
      placeholder: 'Escribe tu duda…',
      modules: { toolbar: [['bold', 'italic', 'underline'], [{ 'list': 'ordered' }, { 'list': 'bullet' }], ['link', 'image'], ['clean']] }
    });
  }

  async function cargarHilo() {
    try {
      const leccionId = form.querySelector('input[name="leccion_id"]')?.value;
      if (!leccionId) return;
      const r = await fetch(`${BASE}Cursos/hiloLeccion?leccion_id=${encodeURIComponent(leccionId)}`, {
        headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store'
      });
      const d = await r.json();
      renderHilo(d.items || []);
    } catch (e) {
      console.warn('[preguntas] error hilo', e);
      grid.innerHTML = `<div class="col-12"><div class="p-2 border rounded text-danger">No se pudo cargar el hilo.</div></div>`;
    }
  }

  function renderHilo(items) {
    if (!Array.isArray(items) || !items.length) {
      grid.innerHTML = `<div class="col-12"><div class="p-2 border rounded text-secondary">Aún no hay preguntas.</div></div>`;
      return;
    }
    grid.innerHTML = items.map(p => `
      <div class="col-12">
        <div class="card bg-dark border-secondary">
          <div class="card-body">
            <div class="d-flex align-items-center mb-2">
              <img src="${p.avatar}" class="rounded-circle me-2" width="32" height="32" alt="">
              <div>
                <div class="fw-semibold">${UI.esc(p.autor || 'Alumno')}</div>
                <div class="small text-secondary">${UI.fecha(p.creado_at || '')}</div>
              </div>
            </div>
            <div class="qna-content small mb-2">${p.contenido_html || ''}</div>
            ${p.imagen ? `<img src="${BASE}${p.imagen}" class="img-fluid rounded mb-2">` : ''}
            ${Array.isArray(p.respuestas) && p.respuestas.length ? `
              <div class="mt-2">
                ${p.respuestas.map(r => `
                  <div class="border-top border-secondary pt-2 mt-2">
                    <div class="d-flex align-items-center mb-1">
                      <img src="${r.avatar}" class="rounded-circle me-2" width="26" height="26" alt="">
                      <div class="small">
                        <span class="fw-semibold">${UI.esc(r.admin || 'Profesor')}</span>
                        <span class="text-secondary"> · ${UI.fecha(r.creado_at || '')}</span>
                      </div>
                    </div>
                    <div class="qna-content small mb-2">${r.contenido_html || ''}</div>
                    ${r.imagen ? `<img src="${BASE}${r.imagen}" class="img-fluid rounded">` : ''}
                  </div>
                `).join('')}
              </div>` : ''}
          </div>
        </div>
      </div>
    `).join('');
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (quill) htmlOc.value = quill.root.innerHTML.trim();
    const fd = new FormData(form);
    try {
      btnEnv.disabled = true;
      const r = await fetch(`${BASE}Cursos/preguntar`, { method: 'POST', body: fd, credentials: 'same-origin' });
      const d = await r.json();
      if (d.success) {
        if (window.Swal) Swal.fire({ icon: 'success', title: 'Enviado', text: 'Tu pregunta fue enviada.' });
        quill?.setText(''); form.reset(); cargarHilo();
      } else {
        if (window.Swal) Swal.fire({ icon: 'error', title: 'Error', text: d.msg || 'No se pudo enviar.' });
      }
    } catch (err) {
      if (window.Swal) Swal.fire({ icon: 'error', title: 'Error', text: 'Fallo de red.' });
    } finally { btnEnv.disabled = false; }
  });

  cargarHilo();
})();
