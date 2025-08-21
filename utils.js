// Assets/js/usuario/utils.js
(function (w) {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  function escapeHtml(s) {
    return (s || '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
  }
  function capitalize(s) { s = s || ''; return s.charAt(0).toUpperCase() + s.slice(1); }
  function formatFecha(iso) {
    try {
      const [fecha, hora] = (iso || '').split(' ');
      const [y, m, d] = (fecha || '').split('-').map(Number);
      if (!y || !m || !d) return '';
      return `${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')}/${y}` + (hora ? ` ${hora}` : '');
    } catch { return ''; }
  }

  w.UI = {
    escapeHtml, capitalize, formatFecha,
    esc: escapeHtml, cap: capitalize, fecha: formatFecha
  };
})(window);
