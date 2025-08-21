document.addEventListener('DOMContentLoaded', () => {
  const offcanvasEl = document.getElementById('offcanvasNotiUser');
  if (!offcanvasEl) return; // Salir si no existe el offcanvas

  // Solo continuar si los elementos clave existen
  const badgeTotal = document.getElementById('badgeTotalNoti');
  const badgeMsg = document.getElementById('badgeMsg');
  const badgeAvisos = document.getElementById('badgeAvisos');
  const listaMensajes = document.getElementById('listaMensajes');
  const listaAvisos = document.getElementById('listaAvisos');
  const btnMarcarMensajes = document.getElementById('btnMarcarMensajes');
  const btnMarcarAvisos = document.getElementById('btnMarcarAvisos');
  const iconNotiDot = document.getElementById('iconNotiDot');

  if (!badgeTotal || !badgeMsg || !badgeAvisos || !listaMensajes || !listaAvisos) return;

  const fetchResumen = () => {
    fetch('<?= BASE_URL ?>Usuario/NotificacionesResumenAjax')
      .then(res => res.json())
      .then(data => {
        if (data.ok) {
          badgeMsg.textContent = data.resumen.mensajes;
          badgeAvisos.textContent = data.resumen.avisos;
          const total = data.resumen.mensajes + data.resumen.avisos;
          badgeTotal.textContent = total;
          iconNotiDot?.classList.toggle('d-none', total === 0);
        }
      });
  };

  const fetchLista = (tipo = 'mensajes') => {
    const contenedor = tipo === 'avisos' ? listaAvisos : listaMensajes;
    fetch(`<?= BASE_URL ?>Usuario/NotificacionesListaAjax?tipo=${tipo}&lim=6`)
      .then(res => res.json())
      .then(data => {
        if (data.ok) {
          contenedor.innerHTML = '';
          if (data.items.length === 0) {
            contenedor.innerHTML = '<div class="text-center text-muted p-3">Sin notificaciones</div>';
          } else {
            data.items.forEach(item => {
              const div = document.createElement('a');
              div.href = item.url || '#';
              div.className = `list-group-item list-group-item-action${item.leido ? '' : ' list-group-item-warning'}`;
              div.dataset.id = item.id;
              div.innerHTML = `
                <div class="fw-bold">${item.titulo}</div>
                <div class="small text-muted">${item.resumen}</div>
              `;
              contenedor.appendChild(div);

              // Al hacer clic: marcar leído y redirigir
              div.addEventListener('click', (e) => {
                e.preventDefault();
                const id = item.id;
                const tipo = data.tipo;

                fetch('<?= BASE_URL ?>Usuario/NotificacionesMarcarLeidasAjax', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                  body: `tipo=${tipo}&ids[]=${id}`
                })
                .then(res => res.json())
                .then(res => {
                  if (res.ok) {
                    fetchResumen();
                    fetchLista(tipo);

                    const bsOffcanvas = bootstrap.Offcanvas.getInstance(offcanvasEl);
                    if (bsOffcanvas) bsOffcanvas.hide();

                    if (item.url) window.location.href = item.url;
                  }
                });
              });
            });
          }
        }
      });
  };

  const marcarLeidos = (tipo) => {
    const contenedor = tipo === 'avisos' ? listaAvisos : listaMensajes;
    const ids = Array.from(contenedor.querySelectorAll('.list-group-item-warning'))
      .map(el => el.dataset.id);

    if (ids.length === 0) return;

    fetch('<?= BASE_URL ?>Usuario/NotificacionesMarcarLeidasAjax', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: `tipo=${tipo}&ids[]=` + ids.join('&ids[]=')
    })
    .then(res => res.json())
    .then(data => {
      if (data.ok) {
        fetchResumen();
        fetchLista(tipo);
      }
    });
  };

  // Solo agregar eventos si existen los botones
  btnMarcarMensajes?.addEventListener('click', () => marcarLeidos('mensajes'));
  btnMarcarAvisos?.addEventListener('click', () => marcarLeidos('avisos'));

  // Inicialización al abrir el offcanvas
  offcanvasEl.addEventListener('show.bs.offcanvas', () => {
    fetchResumen();
    fetchLista('mensajes');
    fetchLista('avisos');
  });

  // También puede ejecutarse al cargar
  fetchResumen();
});
