// Assets/js/usuario/mis-cursos.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.body.matches('[data-scope="usuario"]')) return;
  // Usa un marcador de página para evitar ejecutar en otras
  if (!document.getElementById('page-mis-cursos')) return;

  document.addEventListener('DOMContentLoaded', () => {
    // Aquí tus eventos de Mis Cursos (abrir curso, filtros propios, etc.)
    // Ejemplo simple: búsqueda local
    const input = document.getElementById('buscarMisCursos');
    input?.addEventListener('input', () => {
      const q = input.value.toLowerCase();
      document.querySelectorAll('#tablaMisCursos tbody tr').forEach(tr => {
        tr.style.display = tr.innerText.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  });
})();
