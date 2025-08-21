// Assets/js/usuario/perfil.js
(() => {
  // Evitar doble inicialización
  if (window.__OFFCANVAS_NOTI_INIT__) return;
  window.__OFFCANVAS_NOTI_INIT__ = true;
  if (!document.getElementById('page-perfil')) return;

  const BASE = (window.BASE_URL || '/').replace(/\/?$/, '/');
  const CSRF = (window.CSRF || '');

  function toastOK(msg='Guardado'){
    if (window.Swal) Swal.fire({toast:true,position:'top-end',timer:1400,showConfirmButton:false,icon:'success',title:msg});
  }
  function toastERR(msg='Error'){
    if (window.Swal) Swal.fire({icon:'error',title:'Ups',text:msg});
  }

  document.addEventListener('DOMContentLoaded', () => {
    // Avatar
    const inputAvatar = document.getElementById('inputAvatar');
    const avatarPreview = document.getElementById('avatarPreview');
    inputAvatar?.addEventListener('change', async (e) => {
      const file = e.target.files?.[0]; if (!file) return;
      const fd = new FormData(); fd.append('avatar', file);
      if (CSRF) fd.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/SubirAvatarAjax', { method:'POST', body:fd, credentials:'same-origin' });
        const j = await r.json();
        if (!j?.ok) throw 0;
        avatarPreview.src = j.url;
        toastOK('Avatar actualizado');
      } catch { toastERR('No se pudo subir el avatar'); }
    });

    // Datos personales + profesional (+ skills)
    const fDatos = document.getElementById('form-datos');
    fDatos?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = new FormData(fDatos);
      if (CSRF) form.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/ActualizarPerfilAjax', { method:'POST', body:form, credentials:'same-origin' });
        const j = await r.json();
        j?.ok ? toastOK() : toastERR();
      } catch { toastERR(); }
    });

    // Enlaces
    const fLinks = document.getElementById('form-links');
    fLinks?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = new FormData(fLinks); if (CSRF) form.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/GuardarLinksAjax', { method:'POST', body:form, credentials:'same-origin' });
        const j = await r.json();
        j?.ok ? toastOK('Enlaces guardados') : toastERR();
      } catch { toastERR(); }
    });

    // Preferencias
    const fPref = document.getElementById('form-preferencias');
    fPref?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = new FormData(fPref); if (CSRF) form.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/GuardarPreferenciasAjax', { method:'POST', body:form, credentials:'same-origin' });
        const j = await r.json();
        if (j?.ok) {
          toastOK('Preferencias guardadas');
          // aplica tema si cambió
          const tema = fPref.querySelector('[name="tema"]')?.value || 'auto';
          document.documentElement.setAttribute('data-bs-theme', tema==='auto'?'dark':tema);
        } else toastERR();
      } catch { toastERR(); }
    });

    // Notificaciones
    const fNoti = document.getElementById('form-notificaciones');
    fNoti?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = new FormData(fNoti); if (CSRF) form.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/GuardarNotificacionesAjax', { method:'POST', body:form, credentials:'same-origin' });
        const j = await r.json();
        j?.ok ? toastOK('Notificaciones guardadas') : toastERR();
      } catch { toastERR(); }
    });

    // Seguridad (password)
    const fPwd = document.getElementById('form-password');
    fPwd?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = new URLSearchParams(new FormData(fPwd)); if (CSRF) form.append('csrf', CSRF);
      try {
        const r = await fetch(BASE+'Usuario/CambiarPasswordAjax', {
          method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body:form.toString(), credentials:'same-origin'
        });
        const j = await r.json();
        if (j?.ok) { toastOK('Contraseña cambiada'); fPwd.reset(); }
        else { toastERR(j?.msg || 'No se pudo cambiar'); }
      } catch { toastERR(); }
    });
  });
})();
