<?php
// Fallbacks
$resumen   = $resumen   ?? ['cursos_completados'=>0,'horas_dedicadas'=>0,'distribucion'=>[]];
$racha     = $racha     ?? 0;
$semanal   = $semanal   ?? ['labels'=>[],'horas'=>[]];
$topCursos = $topCursos ?? [];
$ultimasLecciones = $ultimasLecciones ?? [];
$noticias  = $noticias  ?? [];
$modelosRecientes = $modelosRecientes ?? [];
$ultima    = $ultima    ?? null;
$siguiente = $siguiente ?? null;

function colorCategoria($cat){
  switch (strtolower($cat)) {
    case 'web': return 'primary';
    case 'videojuegos':
    case 'unity': return 'success';
    case 'blender': return 'warning';
    default: return 'secondary';
  }
}
function badgeCategoriaNoticias($cat){
  $c = strtolower((string)$cat);
  if (str_contains($c,'web')) return 'primary';
  if (str_contains($c,'unity') || str_contains($c,'video')) return 'success';
  if (str_contains($c,'blend') || str_contains($c,'3d')) return 'warning';
  return 'secondary';
}
function recortar($txt,$n=110){
  $txt = strip_tags((string)$txt);
  return mb_strlen($txt)>$n ? mb_substr($txt,0,$n-1).'…' : $txt;
}
?>



<div class="container-fluid px-4 py-4" id="page-dashboard">
  <h2 class="mb-4">Bienvenido, <?= htmlspecialchars($nombre ?? 'Usuario') ?></h2>

  <?php if ($ultima): ?>
    <div class="card mb-4 border-0 shadow-sm">
      <div class="card-body d-flex flex-column flex-md-row align-items-md-center gap-3">
        <div class="flex-grow-1">
          <div class="d-flex align-items-center gap-2 mb-1">
            <span class="badge bg-info text-dark">Continuar donde lo dejaste</span>
            <span class="badge bg-secondary"><?= htmlspecialchars(ucfirst($ultima['categoria'] ?? '')) ?></span>
          </div>
          <h5 class="mb-1"><?= htmlspecialchars($ultima['curso_titulo']) ?></h5>
          <div class="text-secondary small">
            Última lección: <strong><?= htmlspecialchars($ultima['leccion_titulo']) ?></strong>
            <?php if (!empty($ultima['visto_en'])): ?>
              · <i class="bi bi-clock"></i> <?= date('d/m/Y H:i', strtotime($ultima['visto_en'])) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <?php if (!empty($ultima['video_url'])): ?>
            <a href="<?= htmlspecialchars($ultima['video_url']) ?>" target="_blank" class="btn btn-outline-light">
              <i class="bi bi-play-circle"></i> Ver vídeo
            </a>
          <?php endif; ?>
          <a href="<?= BASE_URL ?>Usuario/Leccion/<?= (int)$ultima['leccion_id'] ?>" class="btn btn-primary">
            <i class="bi bi-arrow-right-circle"></i> Continuar: <?= htmlspecialchars($ultima['leccion_titulo']) ?>
          </a>
          <?php if ($siguiente && (int)$siguiente['id'] !== (int)$ultima['leccion_id']): ?>
            <a href="<?= BASE_URL ?>Usuario/Leccion/<?= (int)$siguiente['id'] ?>" class="btn btn-outline-success">
              <i class="bi bi-lightning-charge"></i> Siguiente pendiente
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- Tarjetas resumen -->
  <div class="row g-4 mb-4">
    <div class="col-md-3">
      <div class="card text-bg-primary shadow h-100">
        <div class="card-body">
          <h5 class="card-title">Cursos Completados</h5>
          <p class="display-6 fw-bold mb-0"><?= (int)$resumen['cursos_completados'] ?></p>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-bg-success shadow h-100">
        <div class="card-body">
          <h5 class="card-title">Horas Dedicadas</h5>
          <p class="display-6 fw-bold mb-0"><?= (float)$resumen['horas_dedicadas'] ?> h</p>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-bg-warning shadow h-100">
        <div class="card-body">
          <h5 class="card-title">Áreas Estudiadas</h5>
          <p class="display-6 fw-bold mb-0"><?= count($resumen['distribucion'] ?? []) ?></p>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card text-bg-dark shadow h-100">
        <div class="card-body">
          <h5 class="card-title">Racha de estudio</h5>
          <p class="display-6 fw-bold mb-0"><?= (int)$racha ?> días</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Noticias (AJAX con filtro) -->
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <h5 class="card-title mb-0 me-2">Últimas noticias</h5>
        <select id="filtroCategoriaNoticias" class="form-select form-select-sm w-auto">
          <option value="todas">Todas</option>
          <option value="web">Web</option>
          <option value="unity">Unity</option>
          <option value="blender">Blender</option>
        </select>
        <button id="btnRecargarNoticias" class="btn btn-sm btn-outline-light ms-auto">
          <i class="bi bi-arrow-repeat"></i> Recargar
        </button>
      </div>
      <div id="listaNoticias" class="row g-3"></div>
    </div>
  </div>

  <!-- Doughnut: distribución por categoría -->
  <div class="card mb-4">
    <div class="card-body">
      <h5 class="card-title mb-3">Distribución de Lecciones Completadas</h5>
      <canvas id="graficoCategorias" height="120"></canvas>
    </div>
  </div>

  <!-- Línea: horas últimos 7 días -->
  <div class="card mb-4">
    <div class="card-body">
      <h5 class="card-title mb-3">Horas de estudio (últimos 7 días)</h5>
      <canvas id="graficoSemanal" height="120"></canvas>
    </div>
  </div>

  <!-- Últimas lecciones vistas -->
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0">Últimas lecciones vistas</h5>
        <a href="<?= BASE_URL ?>Usuario/MisCursos" class="btn btn-sm btn-outline-light">Ver todas</a>
      </div>
      <?php if (empty($ultimasLecciones)): ?>
        <p class="text-muted mb-0">Aún no has visto ninguna lección recientemente.</p>
      <?php else: ?>
        <div class="row g-3">
          <?php foreach ($ultimasLecciones as $lec): ?>
            <div class="col-12 col-md-6 col-lg-4">
              <div class="card bg-dark border-0 shadow-sm h-100">
                <div class="card-body">
                  <span class="badge bg-<?= colorCategoria($lec['categoria']) ?> mb-2">
                    <?= htmlspecialchars(ucfirst($lec['categoria'])) ?>
                  </span>
                  <h6 class="mb-1"><?= htmlspecialchars($lec['leccion_titulo']) ?></h6>
                  <small class="text-secondary d-block mb-2"><?= htmlspecialchars($lec['curso_titulo']) ?></small>
                  <?php if (!empty($lec['video_url'])): ?>
                    <a href="<?= htmlspecialchars($lec['video_url']) ?>" class="btn btn-sm btn-primary me-2" target="_blank">
                      <i class="bi bi-play-circle"></i> Ver vídeo
                    </a>
                  <?php endif; ?>
                  <a href="<?= BASE_URL ?>Usuario/Leccion/<?= (int)$lec['leccion_id'] ?>" class="btn btn-sm btn-outline-light">Continuar</a>
                  <div class="mt-3 d-flex align-items-center gap-2">
                    <?php if ((int)$lec['completada'] === 1): ?>
                      <span class="badge bg-success"><i class="bi bi-check-circle"></i> Completada</span>
                    <?php else: ?>
                      <span class="badge bg-secondary"><i class="bi bi-hourglass-split"></i> En curso</span>
                    <?php endif; ?>
                    <small class="text-muted ms-auto">
                      <i class="bi bi-clock"></i> <?= htmlspecialchars(date('d/m/Y H:i', strtotime($lec['visto_en']))) ?>
                    </small>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modelos 3D recientes -->
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0">Modelos 3D recientes</h5>
        <a href="<?= BASE_URL ?>Usuario/MisModelos" class="btn btn-sm btn-outline-light">Ver todos</a>
      </div>
      <?php if (empty($modelosRecientes)): ?>
        <p class="text-muted mb-0">Aún no has subido modelos 3D.</p>
      <?php else: ?>
        <div class="row g-3">
          <?php foreach ($modelosRecientes as $m): ?>
            <div class="col-12 col-md-6 col-lg-4">
              <div class="card bg-dark border-0 shadow-sm h-100">
                <?php if (!empty($m['preview_url'])): ?>
                  <img src="<?= htmlspecialchars($m['preview_url']) ?>" class="card-img-top" alt="preview de <?= htmlspecialchars($m['titulo']) ?>">
                <?php endif; ?>
                <div class="card-body">
                  <h6 class="mb-1"><?= htmlspecialchars($m['titulo']) ?></h6>
                  <?php if (!empty($m['descripcion'])): ?>
                    <p class="text-secondary small mb-2"><?= htmlspecialchars($m['descripcion']) ?></p>
                  <?php endif; ?>
                  <div class="d-flex align-items-center gap-2">
                    <?php if (!empty($m['archivo_url'])): ?>
                      <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars($m['archivo_url']) ?>" target="_blank">
                        <i class="bi bi-download"></i> Descargar
                      </a>
                    <?php endif; ?>
                    <small class="text-muted ms-auto">
                      <i class="bi bi-calendar-event"></i> <?= htmlspecialchars(date('d/m/Y', strtotime($m['creado_en']))) ?>
                    </small>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Top cursos -->
  <div class="card mb-4">
    <div class="card-body">
      <h5 class="card-title mb-3">Tus cursos (Top 5 por avance)</h5>
      <?php if (empty($topCursos)): ?>
        <p class="text-muted mb-0">Aún no hay progreso registrado.</p>
      <?php else: ?>
        <?php foreach ($topCursos as $c):
          $pct = (int)$c['porcentaje'];
          $bar = $pct >= 100 ? 'success' : ($pct >= 60 ? 'info' : ($pct >= 30 ? 'warning' : 'secondary'));
        ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between small">
              <strong><?= htmlspecialchars($c['titulo']) ?></strong>
              <span><?= $pct ?>%</span>
            </div>
            <div class="progress" style="height:10px;">
              <div class="progress-bar bg-<?= $bar ?>" style="width: <?= $pct ?>%;"></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // Doughnut: distribución por categorías
  const ctxCat = document.getElementById('graficoCategorias').getContext('2d');
  new Chart(ctxCat, {
    type: 'doughnut',
    data: {
      labels: <?= json_encode(array_column($resumen['distribucion'], 'categoria')) ?>,
      datasets: [{
        data: <?= json_encode(array_map('intval', array_column($resumen['distribucion'], 'lecciones_vistas'))) ?>,
        backgroundColor: ['#0d6efd','#198754','#ffc107','#dc3545','#6f42c1']
      }]
    },
    options: { responsive:true, plugins:{ legend:{ position:'bottom' } } }
  });

  // Línea: horas semanales
  const ctxLine = document.getElementById('graficoSemanal').getContext('2d');
  new Chart(ctxLine, {
    type: 'line',
    data: {
      labels: <?= json_encode($semanal['labels']) ?>,
      datasets: [{
        label: 'Horas',
        data: <?= json_encode($semanal['horas']) ?>,
        borderColor: '#0d6efd',
        backgroundColor: 'rgba(13,110,253,.15)',
        tension:.3, fill:true, pointRadius:3, pointHoverRadius:5
      }]
    },
    options: { responsive:true, plugins:{ legend:{ display:false } }, scales:{ y:{ beginAtZero:true } } }
  });

  // Noticias AJAX
  const lista = document.getElementById('listaNoticias');
  const select = document.getElementById('filtroCategoriaNoticias');
  const btnRecargar = document.getElementById('btnRecargarNoticias');
  const CSRF = (window.CSRF || '');

  const badgeClass = (cat) => {
    const c = (cat || '').toLowerCase();
    if (c.includes('web')) return 'primary';
    if (c.includes('unity') || c.includes('video')) return 'success';
    if (c.includes('blend') || c.includes('3d')) return 'warning';
    return 'secondary';
  };
  const escapeHtml = s => (s||'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
  const capitalize = s => { s=s||''; return s.charAt(0).toUpperCase()+s.slice(1); };
  const formatFecha = iso => { try { const [f]=(''+iso).split(' '); const [y,m,d]=f.split('-').map(Number); return `${String(d).padStart(2,'0')}/${String(m).padStart(2,'0')}/${y}` } catch { return '' } };
  const recortar = (txt,n=110)=>{ if(!txt) return ''; txt=(''+txt).replace(/<[^>]*>/g,''); return txt.length>n?txt.slice(0,n-1)+'…':txt; };

  const tplCard = (n) => {
    const img = (n.portada && n.portada.length) ? n.portada : (window.BASE_URL + 'Assets/imagen/frontal.jpg');
    const url = n.slug ? (window.BASE_URL + 'blog/' + n.slug) : (window.BASE_URL + 'blog/post/' + n.id);
    const cat = n.categoria || 'General';
    const leido = Number(n.leido) === 1;
    return `
      <div class="col-12 col-md-6 col-lg-4">
        <div class="card bg-dark border-0 shadow-sm h-100">
          <div class="ratio ratio-16x9 bg-black">
            <img src="${img}" class="img-fluid object-fit-cover" alt="portada de ${escapeHtml(n.titulo || '')}">
          </div>
          <div class="card-body d-flex flex-column">
            <div class="d-flex align-items-center gap-2 mb-2">
              <span class="badge bg-${badgeClass(cat)}">${escapeHtml(capitalize(cat))}</span>
              ${leido ? '<span class="badge bg-success"><i class="bi bi-check-circle"></i> Leído</span>' : ''}
              <small class="text-muted ms-auto"><i class="bi bi-calendar-event"></i> ${n.creado_at ? formatFecha(n.creado_at) : ''}</small>
            </div>
            <h6 class="mb-1"><a class="link-light text-decoration-none" href="${url}">${escapeHtml(n.titulo || '')}</a></h6>
            <p class="text-secondary small mb-3">${escapeHtml(recortar(n.extracto || ''))}</p>
            <div class="mt-auto d-flex gap-2">
              <a class="btn btn-sm btn-primary" href="${url}"><i class="bi bi-box-arrow-up-right"></i> Abrir</a>
              <button class="btn btn-sm ${leido ? 'btn-outline-success' : 'btn-outline-light'} btn-marcar-leido"
                      data-post-id="${n.id}" ${leido ? 'disabled' : ''}>
                <i class="bi bi-bookmark-check"></i> ${leido ? 'Leído' : 'Marcar leído'}
              </button>
            </div>
          </div>
        </div>
      </div>`;
  };

  async function cargarNoticias() {
    lista.innerHTML = `
      <div class="col-12"><div class="text-center text-secondary py-4">
        <div class="spinner-border spinner-border-sm me-2" role="status"></div>
        Cargando noticias...
      </div></div>`;
    const form = new URLSearchParams();
    form.append('categoria', select.value || 'todas');
    form.append('limite', '6');
    if (CSRF) form.append('csrf', CSRF);

    try {
      const res = await fetch(window.BASE_URL + 'Usuario/NoticiasAjax', {
        method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: form.toString(), credentials: 'same-origin'
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const json = await res.json();
      const items = Array.isArray(json.items) ? json.items : [];
      lista.innerHTML = items.length ? items.map(tplCard).join('') :
        `<div class="col-12"><p class="text-muted mb-0">No hay noticias para esta categoría.</p></div>`;

      lista.querySelectorAll('.btn-marcar-leido').forEach(b => b.addEventListener('click', marcarLeidoHandler));
    } catch (e) {
      console.error(e);
      lista.innerHTML = `<div class="col-12"><div class="alert alert-danger">No se pudieron cargar las noticias.</div></div>`;
    }
  }

  async function marcarLeidoHandler(e) {
    const btn = e.currentTarget; const postId = btn.getAttribute('data-post-id'); if (!postId) return;
    btn.disabled = true;
    const form = new URLSearchParams(); form.append('post_id', postId); if (CSRF) form.append('csrf', CSRF);
    try {
      const res = await fetch(window.BASE_URL + 'Usuario/MarcarNoticiaLeida', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: form.toString(), credentials:'same-origin'
      });
      const json = await res.json();
      if (json && json.ok) {
        if (window.Swal) Swal.fire({toast:true,position:'top-end',timer:1500,showConfirmButton:false,icon:'success',title:'Marcado como leído'});
        btn.classList.remove('btn-outline-light'); btn.classList.add('btn-outline-success'); btn.textContent = 'Leído';
      } else { throw new Error(); }
    } catch (err) {
      console.error(err);
      if (window.Swal) Swal.fire({icon:'error',title:'Ups',text:'No se pudo marcar como leído.'});
      btn.disabled = false;
    }
  }

  select.addEventListener('change', cargarNoticias);
  btnRecargar.addEventListener('click', cargarNoticias);
  cargarNoticias();
});
</script>


