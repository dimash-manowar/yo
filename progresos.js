// Assets/js/usuario/progresos.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.getElementById('page-progresos')) return;

  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');

  document.addEventListener('DOMContentLoaded', () => {
    // --- Radar comparativo (trae TODOS los cursos del filtro) ---
    const radarEl = document.getElementById('graficoRadar');
    if (radarEl) {
      const url = new URL(BASE + 'Usuario/ProgresosJSON', window.location.origin);
      // preservar filtros actuales
      const q = new URLSearchParams(window.location.search);
      if (q.get('cat')) url.searchParams.set('cat', q.get('cat'));
      if (q.get('sort')) url.searchParams.set('sort', q.get('sort'));
      if (q.get('dir')) url.searchParams.set('dir', q.get('dir'));

      fetch(url.toString(), { credentials: 'same-origin' })
        .then(r => r.json())
        .then(j => {
          const items = Array.isArray(j.items) ? j.items : [];
          const labels = items.map(x => x.curso_titulo);
          const data = items.map(x => parseInt(x.porcentaje || 0, 10));
          new Chart(radarEl.getContext('2d'), {
            type: 'radar',
            data: {
              labels,
              datasets: [{
                label: '% avance',
                data,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13,110,253,.2)',
                pointBackgroundColor: '#0d6efd'
              }]
            },
            options: { responsive: true, scales: { r: { beginAtZero: true, max: 100 } } }
          });
        })
        .catch(() => { /* silencioso */ });
    }

    // --- Exportar PDF (client-side con jsPDF + autoTable) ---
    const btnPDF = document.getElementById('btnExportPDF');
    btnPDF?.addEventListener('click', async () => {
      // Cargar jsPDF on-demand si no está
      if (!window.jspdf) {
        await new Promise((ok, err) => {
          const s = document.createElement('script');
          s.src = 'https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js';
          s.onload = ok; s.onerror = err; document.head.appendChild(s);
        }).catch(() => { });
      }
      if (!window.jspdf) return alert('No se pudo cargar jsPDF');

      // Cargar autoTable
      if (!window.jspdf?.autoTable) {
        await new Promise((ok, err) => {
          const s = document.createElement('script');
          s.src = 'https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js';
          s.onload = ok; s.onerror = err; document.head.appendChild(s);
        }).catch(() => { });
      }

      const doc = new window.jspdf.jsPDF('p', 'pt', 'a4');
      const now = new Date();
      doc.setFontSize(14);
      doc.text('Mis Progresos', 40, 40);
      doc.setFontSize(10);
      doc.text(`Fecha: ${now.toLocaleDateString()}`, 40, 58);

      // Traer todo el filtro (igual que el Radar)
      const url = new URL(BASE + 'Usuario/ProgresosJSON', window.location.origin);
      const q = new URLSearchParams(window.location.search);
      if (q.get('cat')) url.searchParams.set('cat', q.get('cat'));
      if (q.get('sort')) url.searchParams.set('sort', q.get('sort'));
      if (q.get('dir')) url.searchParams.set('dir', q.get('dir'));

      const j = await fetch(url.toString(), { credentials: 'same-origin' }).then(r => r.json()).catch(() => null);
      const items = Array.isArray(j?.items) ? j.items : [];

      const head = [['Curso', 'Categoría', 'Nivel', '%', 'Lecciones', 'Horas', 'Último acceso']];
      const body = items.map(r => [
        r.curso_titulo,
        r.categoria,
        r.nivel,
        (r.porcentaje || 0) + '%',
        `${r.lecciones_completadas}/${r.total_lecciones}`,
        (Number(r.horas_estudio || 0)).toFixed(1),
        r.ultimo_acceso ? r.ultimo_acceso.replace(' ', '\n') : '-'
      ]);

      doc.autoTable({
        head, body,
        startY: 80,
        styles: { fontSize: 8, cellPadding: 4 },
        headStyles: { fillColor: [13, 110, 253] }
      });

      doc.save('mis_progresos.pdf');
    });
  });
})();
