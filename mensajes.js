// Assets/js/usuario/mensajes.js
(() => {
  if (window.__MENSAJES_INIT__) return;
  window.__MENSAJES_INIT__ = true;

  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');

  document.addEventListener('DOMContentLoaded', () => {
    // Solo en la página de mensajes
    if (!document.getElementById('page-mensajes')) return;

    /* =========================================================
     *  A) SELECT DESTINATARIOS (modal nuevo hilo)
     * =======================================================*/
    const buscarUsuariosSel = document.getElementById('buscarUsuariosSel');
    const selectUsuarios = document.getElementById('selectUsuarios');
    const hiddenParaSel = document.getElementById('hiddenParaSel');
    const destChips = document.getElementById('destChips');
    const formNuevoHilo = document.getElementById('formNuevoHilo');
    const modalNuevoHiloEl = document.getElementById('modalNuevoHilo');

    let selState = { q: '', page: 1, per: 10, loading: false, hasMore: true };

    const esc = (s = '') => String(s).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[m]));
    const fecha = (iso = '') => { try { const [f, h = ''] = String(iso).split(' '); const [y, m, d] = f.split('-'); return `${d}/${m}/${y}${h ? ' ' + h : ''}` } catch { return iso } };

    function optUser(u) {
      const opt = document.createElement('option');
      opt.value = String(u.id);
      const nombre = [u.nombre || '', u.apellido || ''].join(' ').trim();
      opt.textContent = u.nombre_usuario + (nombre ? ` — ${nombre}` : '');
      opt.dataset.avatar = u.avatar || (BASE + 'Assets/imagen/usuario.png');
      return opt;
    }

    function renderChipsDesdeSelect() {
      if (!selectUsuarios || !destChips) return;
      destChips.innerHTML = '';
      const sel = Array.from(selectUsuarios.options).filter(o => o.selected);
      for (const opt of sel) {
        const chip = document.createElement('span');
        const avatar = opt.dataset.avatar || (BASE + 'Assets/imagen/usuario.png');
        chip.className = 'chip';
        chip.innerHTML = `
          <img src="${avatar}" alt="">
          <span>${esc(opt.textContent)}</span>
          <button type="button" class="btn-close" aria-label="Quitar"></button>
        `;
        chip.querySelector('.btn-close').addEventListener('click', () => {
          opt.selected = false;
          syncHiddenYChips();
        });
        destChips.appendChild(chip);
      }
    }

    function syncHiddenYChips() {
      if (!selectUsuarios || !hiddenParaSel) return;
      const ids = Array.from(selectUsuarios.options).filter(o => o.selected).map(o => o.value);
      hiddenParaSel.value = ids.join(',');
      renderChipsDesdeSelect();
    }

    // Debounce búsqueda
    let tSel = null;
    buscarUsuariosSel?.addEventListener('input', () => {
      clearTimeout(tSel);
      selState.q = buscarUsuariosSel.value.trim();
      tSel = setTimeout(() => cargarUsuarios(true), 250);
    });

    // Scroll infinito en el <select>
    selectUsuarios?.addEventListener('scroll', () => {
      const el = selectUsuarios;
      if (el.scrollTop + el.clientHeight >= el.scrollHeight - 4) cargarUsuarios(false);
    });

    async function cargarUsuarios(reset = false) {
      if (!selectUsuarios || selState.loading) return;
      if (reset) {
        selState.page = 1; selState.hasMore = true; selectUsuarios.innerHTML = '';
      }
      if (!selState.hasMore) return;
      selState.loading = true;
      try {
        const url = `${BASE}Usuario/BuscarUsuariosAjax?q=${encodeURIComponent(selState.q)}&page=${selState.page}&per=${selState.per}`;
        const r = await fetch(url, { credentials: 'same-origin' });
        const j = await r.json();
        if (!j?.ok) return;
        (j.items || []).forEach(u => selectUsuarios.appendChild(optUser(u)));
        selState.hasMore = !!j.hasMore;
        selState.page += 1;
        syncHiddenYChips();
      } finally { selState.loading = false; }
    }

    // Alternar selección con clic sin Ctrl
    selectUsuarios?.addEventListener('mousedown', (e) => {
      const opt = e.target;
      if (opt && opt.tagName === 'OPTION') {
        e.preventDefault();
        opt.selected = !opt.selected;
        syncHiddenYChips();
      }
    });

    // Teclado/cambios
    ['change', 'click', 'keyup'].forEach(evt => selectUsuarios?.addEventListener(evt, syncHiddenYChips));

    // Reset + primera carga al abrir modal
    modalNuevoHiloEl?.addEventListener('show.bs.modal', () => {
      if (buscarUsuariosSel) buscarUsuariosSel.value = '';
      selState = { q: '', page: 1, per: 10, loading: false, hasMore: true };
      if (selectUsuarios) selectUsuarios.innerHTML = '';
      if (hiddenParaSel) hiddenParaSel.value = '';
      if (destChips) destChips.innerHTML = '';
      cargarUsuarios(true);
    });

    // Crear hilo
    formNuevoHilo?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const asunto = formNuevoHilo.querySelector('input[name="asunto"]')?.value.trim();
      const ids = Array.from(selectUsuarios?.options || []).filter(o => o.selected).map(o => o.value);
      if (!asunto || ids.length === 0) {
        window.Swal && Swal.fire({ icon: 'error', title: 'Faltan datos', text: 'Asunto y al menos un destinatario.' });
        return;
      }
      const f = new URLSearchParams();
      f.append('asunto', asunto);
      f.append('para', ids.join(','));
      if (CSRF) f.append('csrf', CSRF);

      const r = await fetch(BASE + 'Usuario/CrearHiloAjax', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: f.toString(),
        credentials: 'same-origin'
      });
      const j = await r.json();
      if (j?.ok && j.hilo) {
        window.bootstrap?.Modal.getInstance(modalNuevoHiloEl)?.hide();
        await cargarHilos();         // refresca listado
        seleccionarHilo(j.hilo, asunto); // abre el nuevo hilo
      } else {
        window.Swal && Swal.fire({ icon: 'error', title: 'Error', text: j?.msg || 'No se pudo crear el hilo.' });
      }
    });

    /* =========================================================
     *  B) LISTA DE HILOS + CHAT
     * =======================================================*/
    let page = 1, per = 10, total = 0;
    let pollTimer = null;

    const listaHilos = document.getElementById('listaHilos');
    const infoHilos = document.getElementById('infoHilos');
    const prevBtn = document.getElementById('prevHilos');
    const nextBtn = document.getElementById('nextHilos');
    const buscarHilo = document.getElementById('buscarHilo');

    const areaChat = document.getElementById('areaChat');
    const tituloHilo = document.getElementById('tituloHilo');
    const formEnviar = document.getElementById('formEnviar');
    const inputHiloEl = document.getElementById('inputHilo');

    let hiloActual = parseInt(inputHiloEl?.value || '0', 10) || 0;

    async function cargarHilos() {
      if (!listaHilos) return;
      const url = `${BASE}Usuario/MensajesListaAjax?page=${page}&per=${per}`;
      const r = await fetch(url, { credentials: 'same-origin' });
      const j = await r.json();
      if (!j?.ok) return;

      total = +j.total || 0;
      const items = Array.isArray(j.items) ? j.items : [];
      const q = (buscarHilo?.value || '').toLowerCase();
      const filtrados = q ? items.filter(h => (h.asunto || '').toLowerCase().includes(q)) : items;

      listaHilos.innerHTML = filtrados.map(h => `
        <button class="list-group-item list-group-item-action d-flex align-items-start gap-2 ${+h.hilo_id === hiloActual ? 'active' : ''}"
                data-hilo="${h.hilo_id}">
          <div class="flex-grow-1 text-start">
            <div class="d-flex justify-content-between">
              <strong>${esc(h.asunto || 'Conversación')}</strong>
              <small class="text-secondary">${fecha(h.ultimo_en || '')}</small>
            </div>
            <div class="small text-secondary text-truncate">${esc((h.ultimo_cuerpo || '').replace(/<[^>]*>/g, ''))}</div>
          </div>
          ${+h.tiene_no_leidos ? '<span class="badge bg-primary">Nuevo</span>' : ''}
        </button>
      `).join('') || `<div class="p-3 text-secondary">No hay hilos.</div>`;

      const totalPag = Math.max(1, Math.ceil(total / per));
      if (infoHilos) infoHilos.textContent = `Pág. ${page}/${totalPag} · ${total} hilos`;
      if (prevBtn) prevBtn.disabled = page <= 1;
      if (nextBtn) nextBtn.disabled = page >= totalPag;

      listaHilos.querySelectorAll('[data-hilo]').forEach(btn => {
        btn.addEventListener('click', () => {
          const hid = parseInt(btn.getAttribute('data-hilo'), 10);
          const asu = btn.querySelector('strong')?.textContent || 'Conversación';
          seleccionarHilo(hid, asu);
          listaHilos.querySelectorAll('.active').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
        });
      });
    }

    async function seleccionarHilo(hid, asunto = 'Conversación') {
      hiloActual = hid;
      if (inputHiloEl) inputHiloEl.value = String(hid);
      if (tituloHilo) tituloHilo.textContent = asunto;
      formEnviar?.classList.remove('d-none'); // mostrar form al seleccionar
      await cargarChat(asunto);

      if (pollTimer) clearInterval(pollTimer);
      pollTimer = setInterval(() => cargarChat(asunto), 8000);

      const url = new URL(window.location.href);
      url.searchParams.set('hilo', String(hid));
      history.replaceState({}, '', url);
    }

    async function cargarChat(asuntoBase = 'Conversación') {
      if (!hiloActual || !areaChat) return;
      areaChat.innerHTML = `<div class="text-center text-secondary py-3"><div class="spinner-border spinner-border-sm"></div> Cargando...</div>`;
      const r = await fetch(`${BASE}Usuario/MensajesHiloAjax?hilo=${hiloActual}`, { credentials: 'same-origin' });
      const j = await r.json();
      if (!j?.ok) { areaChat.innerHTML = `<div class="p-3 text-danger">No se pudo cargar.</div>`; return; }

      // Cabecera con “otros” participantes
      const otros = Array.isArray(j.otros) ? j.otros : [];
      if (tituloHilo) {
        const nombres = otros.map(o => (o.nombre_usuario || `${o.nombre || ''} ${o.apellido || ''}`.trim())).join(', ');
        tituloHilo.textContent = nombres ? `${asuntoBase} · ${nombres}` : asuntoBase;
      }

      const items = Array.isArray(j.items) ? j.items : [];
      areaChat.innerHTML = items.map(m => {
        const avatar = m.foto ? (BASE + 'Assets/imagen/users/' + m.foto) : (BASE + 'Assets/imagen/usuario.png');
        const adj = Array.isArray(m.adjuntos) && m.adjuntos.length
          ? `<div class="mt-2 d-flex flex-wrap gap-2">` +
          m.adjuntos.map(a => {
            const isImg = /^image\//.test(a.tipo || '');
            return isImg
              ? `<a href="${esc(a.url)}" target="_blank"><img src="${esc(a.url)}" class="rounded border" style="max-width:220px; max-height:180px; object-fit:contain;"></a>`
              : `<a href="${esc(a.url)}" target="_blank" class="btn btn-sm btn-outline-light"><i class="bi bi-paperclip"></i> Descargar</a>`;
          }).join('') + `</div>`
          : '';
        return `
          <div class="d-flex ${m.es_mio ? 'justify-content-end' : ''} mb-3">
            ${m.es_mio ? '' : `<img src="${esc(avatar)}" width="32" height="32" class="rounded-circle me-2">`}
            <div class="p-2 rounded ${m.es_mio ? 'bg-primary text-white' : 'bg-dark text-light'}" style="max-width:75%;">
              <div class="small ${m.es_mio ? 'text-light' : 'text-secondary'} mb-1">
                <strong>${esc(m.nombre_usuario || '')}</strong> · ${fecha(m.creado_en || '')}
              </div>
              ${m.cuerpo ? `<div class="small">${esc(m.cuerpo || '')}</div>` : ''}
              ${adj}
            </div>
            ${m.es_mio ? `<img src="${esc(avatar)}" width="32" height="32" class="rounded-circle ms-2">` : ''}
          </div>
        `;
      }).join('') || `<div class="text-secondary">Aún no hay mensajes en este hilo.</div>`;

      // por si se llamó directo sin pasar por seleccionarHilo
      formEnviar?.classList.remove('d-none');
      areaChat.scrollTop = areaChat.scrollHeight;
    }

    // Paginación y búsqueda
    buscarHilo?.addEventListener('input', cargarHilos);
    prevBtn?.addEventListener('click', () => { page = Math.max(1, page - 1); cargarHilos(); });
    nextBtn?.addEventListener('click', () => { page = page + 1; cargarHilos(); });

    // Carga inicial de hilos y auto-selección si ?hilo= o hidden trae valor
    cargarHilos().then(() => {
      const hidUrl = parseInt(new URL(window.location.href).searchParams.get('hilo') || '0', 10);
      const hidVal = parseInt(inputHiloEl?.value || '0', 10);
      const hid = hidUrl || hidVal || 0;

      // si hay hilo en URL/hidden, intenta “click” en su botón; si no existe, muestra form igualmente
      if (hid) {
        const btn = listaHilos?.querySelector(`[data-hilo="${hid}"]`);
        if (btn) {
          btn.click();
        } else {
          // mostrar form para permitir enviar (por si el hilo existe pero no vino en la página)
          formEnviar?.classList.remove('d-none');
        }
      }
    });

    /* =========================================================
     *  C) ADJUNTOS + PREVIEW (drag&drop + paste)
     * =======================================================*/
    const btnAdjunto = document.getElementById('btnAdjunto');
    const inputAdjuntos = document.getElementById('inputAdjuntos');
    const prevAdjuntos = document.getElementById('previewAdjuntos');
    const zonaDrop1 = document.getElementById('areaChat');
    const zonaDrop2 = document.getElementById('formEnviar');

    const ALLOW = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
    const MAX_EACH = 5 * 1024 * 1024;  // 5MB
    const MAX_FILES = 5;
    const MAX_TOTAL = 20 * 1024 * 1024; // 20MB

    let colaAdjuntos = []; // Array<File>

    const bytesKB = (b) => Math.round(b / 1024);
    const activarDropzone = (el) => el?.classList.add('dropzone-on');
    const desactivarDropzone = (el) => el?.classList.remove('dropzone-on');

    function validarAgregar(files) {
      const actuales = [...colaAdjuntos, ...(inputAdjuntos?.files ? Array.from(inputAdjuntos.files) : [])];
      const nuevos = Array.from(files || []);
      const totalCount = actuales.length + nuevos.length;
      if (totalCount > MAX_FILES) { window.Swal && Swal.fire({ icon: 'error', title: 'Demasiados archivos', text: `Máx ${MAX_FILES} adjuntos.` }); return false; }
      let totalBytes = actuales.reduce((s, f) => s + f.size, 0) + nuevos.reduce((s, f) => s + f.size, 0);
      if (totalBytes > MAX_TOTAL) { window.Swal && Swal.fire({ icon: 'error', title: 'Tamaño total excedido', text: `Máx ${Math.round(MAX_TOTAL / 1024 / 1024)} MB.` }); return false; }
      for (const f of nuevos) {
        if (!ALLOW.includes(f.type)) { window.Swal && Swal.fire({ icon: 'error', title: 'Tipo no permitido', text: `${f.name}: PNG/JPG/WEBP/GIF` }); return false; }
        if (f.size > MAX_EACH) { window.Swal && Swal.fire({ icon: 'error', title: 'Archivo grande', text: `${f.name} > 5MB` }); return false; }
      }
      return true;
    }

    function fileToDataURL(file) {
      return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
      });
    }

    async function mostrarPreview() {
      if (!prevAdjuntos) return;
      const files = [
        ...(colaAdjuntos || []),
        ...(inputAdjuntos?.files ? Array.from(inputAdjuntos.files) : [])
      ];
      if (!files.length) { prevAdjuntos.classList.add('d-none'); prevAdjuntos.innerHTML = ''; return; }

      prevAdjuntos.classList.remove('d-none');
      prevAdjuntos.innerHTML = '';

      const datas = await Promise.all(files.map(fileToDataURL));
      files.forEach((f, idx) => {
        const dataUrl = datas[idx];
        const wrap = document.createElement('span');
        wrap.className = 'chip';
        wrap.innerHTML = `
          <img src="${dataUrl}" alt="">
          <span class="small">${esc(f.name)} (${bytesKB(f.size)} KB)</span>
          <button type="button" class="btn-close" aria-label="Eliminar"></button>
        `;
        wrap.querySelector('.btn-close').addEventListener('click', () => {
          const i = colaAdjuntos.indexOf(f);
          if (i >= 0) colaAdjuntos.splice(i, 1);
          else if (inputAdjuntos) inputAdjuntos.value = '';
          mostrarPreview();
        });
        prevAdjuntos.appendChild(wrap);
      });
    }

    btnAdjunto?.addEventListener('click', () => inputAdjuntos?.click());
    inputAdjuntos?.addEventListener('change', () => {
      const files = Array.from(inputAdjuntos.files || []);
      if (!files.length) { mostrarPreview(); return; }
      if (!validarAgregar(files)) { inputAdjuntos.value = ''; return; }
      mostrarPreview();
    });

    [zonaDrop1, zonaDrop2].forEach(z => {
      if (!z) return;
      z.addEventListener('dragenter', e => { e.preventDefault(); activarDropzone(z); });
      z.addEventListener('dragover', e => { e.preventDefault(); activarDropzone(z); });
      z.addEventListener('dragleave', () => desactivarDropzone(z));
      z.addEventListener('drop', e => {
        e.preventDefault(); desactivarDropzone(z);
        const dt = e.dataTransfer; if (!dt) return;
        const files = dt.items ? Array.from(dt.items).map(i => i.getAsFile()).filter(Boolean) : Array.from(dt.files);
        const imgs = files.filter(f => f && ALLOW.includes(f.type));
        if (!imgs.length) return;
        if (!validarAgregar(imgs)) return;
        colaAdjuntos.push(...imgs);
        mostrarPreview();
      });
    });

    document.addEventListener('paste', (e) => {
      if (formEnviar?.classList.contains('d-none')) return;
      const items = e.clipboardData?.items || [];
      const imgs = [];
      for (const it of items) if (it.kind === 'file') {
        const f = it.getAsFile();
        if (f && ALLOW.includes(f.type)) imgs.push(f);
      }
      if (!imgs.length) return;
      e.preventDefault();
      if (!validarAgregar(imgs)) return;
      colaAdjuntos.push(...imgs);
      mostrarPreview();
    });
    /* =========================================================
     *  D) ENVÍO MENSAJE + TOAST
     * =======================================================*/
    function toastOK(msg = 'Mensaje enviado') {
      if (window.Swal) Swal.fire({ toast:true, position:'top-end', timer:1400, showConfirmButton:false, icon:'success', title:msg });
    }

    formEnviar?.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!hiloActual) return;

      const ta = formEnviar.querySelector('textarea[name="cuerpo"]');
      const cuerpo = (ta?.value || '').trim();

      const fd = new FormData();
      fd.append('hilo', String(hiloActual));
      fd.append('cuerpo', cuerpo);
      if (CSRF) fd.append('csrf', CSRF);

      colaAdjuntos.forEach(file => fd.append('adjuntos[]', file));
      if (inputAdjuntos?.files?.length) {
        Array.from(inputAdjuntos.files).forEach(file => fd.append('adjuntos[]', file));
      }

      // Si no hay texto ni adjuntos, no enviar
      if (!cuerpo && !fd.has('adjuntos[]')) return;

      const btnEnviar = formEnviar.querySelector('button[type="submit"]');
      if (btnEnviar) {
        btnEnviar.disabled = true;
        btnEnviar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Enviando...';
      }

      try {
        const r = await fetch(BASE + 'Usuario/EnviarMensajeAjax', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin'
        });
        const j = await r.json();

        if (j?.ok) {
          if (ta) ta.value = '';
          colaAdjuntos = [];
          if (inputAdjuntos) inputAdjuntos.value = '';
          mostrarPreview();
          await cargarChat(tituloHilo?.textContent?.split(' · ')[0] || 'Conversación');
          await cargarHilos();
          toastOK('Mensaje enviado');
        } else {
          window.Swal && Swal.fire({ icon:'error', title:'Error', text: j?.msg || 'No se pudo enviar el mensaje.' });
        }
      } catch (err) {
        console.error('[mensajes] enviar', err);
        window.Swal && Swal.fire({ icon:'error', title:'Error', text:'Fallo de red.' });
      } finally {
        if (btnEnviar) { btnEnviar.disabled = false; btnEnviar.innerHTML = '<i class="bi bi-send"></i>'; }
      }
    });

    // Por si ya hay hilo en URL/hidden, muestra el form desde el inicio
    (function mostrarFormSiHiloPreset() {
      const hidUrl = parseInt(new URL(location.href).searchParams.get('hilo') || '0', 10);
      const hidVal = parseInt(inputHiloEl?.value || '0', 10);
      if ((hidUrl || hidVal) > 0) formEnviar?.classList.remove('d-none');
    })();
  });

})();
