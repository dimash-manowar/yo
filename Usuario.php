<?php

declare(strict_types=1);

class Usuario extends Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . 'Login');
        }
        
        $this->model = new UsuariosModel();
    }
    
    public function index()
    {
        
        $cursos = $this->model->getCursosUsuario((int)$_SESSION['user_id']);
        $data = [
            'scope' => 'usuario',
            'page'  => 'dashboard',
            'cursos' => $cursos,
            'page_title' => 'Dashboard - Orion3D',
            'page_functions_js' => 'offcanvas-notificaciones.js'
        ];
        $this->view('Usuario/pages/dashboard', $data);

        
    }

    /** Página de preguntas del usuario */
    public function preguntas()
    {
        // --- Variables para el header global y layout de usuario ---
        $scope       = 'usuario';
        $WRAP_MAIN   = 'none';
        $pageTitle   = 'Mis preguntas - Orion3D';
        $page_title  = $pageTitle;

        // --- Render ---
        include BASE_PATH . 'Views/Templates/header.php';
        include BASE_PATH . 'Views/Usuario/layout/headerUser.php';
        include BASE_PATH . 'Views/Usuario/pages/preguntas.php';
        include BASE_PATH . 'Views/Usuario/layout/footerUser.php';
        include BASE_PATH . 'Views/Templates/footer.php';
    }

    /** Listado de cursos del usuario (con filtros) */
    public function cursos()
    {
        $uid        = (int)$_SESSION['user_id'];
        $filtro_cat = trim($_GET['cat'] ?? '');
        $busqueda   = trim($_GET['q']   ?? '');

        require_once BASE_PATH . 'Models/CursosModel.php';
        $m      = new CursosModel();
        $cursos = $m->misCursos($uid, $filtro_cat ?: null, $busqueda ?: null);

        // --- Variables para el header global y layout de usuario ---
        $scope       = 'usuario';
        $WRAP_MAIN   = 'none';
        $pageTitle   = 'Mis cursos - Orion3D';
        $page_title  = $pageTitle;

        // --- Render ---
        include BASE_PATH . 'Views/Templates/header.php';
        include BASE_PATH . 'Views/Usuario/layout/headerUser.php';
        include BASE_PATH . 'Views/Usuario/pages/cursos.php'; // usa $cursos, $filtro_cat, $busqueda
        include BASE_PATH . 'Views/Usuario/layout/footerUser.php';
        include BASE_PATH . 'Views/Templates/footer.php';
    }

    /* ==================== MÉTODOS AJAX (se quedan igual) ==================== */

    // Rellena select de lecciones por curso
    public function leccionesPorCurso()
    {
        header('Content-Type: application/json; charset=UTF-8');
        $cursoId = (int)($_GET['curso_id'] ?? 0);
        if ($cursoId <= 0) {
            echo json_encode(['exito' => false, 'items' => []]);
            return;
        }
        $this->model = new CursosModel();
        $items = $this->model->select_all($cursoId);

        echo json_encode(['exito' => true, 'items' => $items]);
    }

    // Crear pregunta
    public function crearPregunta()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        header('Content-Type: application/json; charset=UTF-8');

        if (empty($_POST['csrf']) || $_POST['csrf'] !== ($_SESSION['csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['exito' => false, 'msg' => 'CSRF']);
            return;
        }

        $uid       = (int)$_SESSION['user_id'];
        $cursoId   = (int)($_POST['curso_id'] ?? 0);
        $leccionId = (int)($_POST['leccion_id'] ?? 0);
        $html      = trim($_POST['contenido_html'] ?? '');

        if ($uid <= 0 || $cursoId <= 0 || $leccionId <= 0 || $html === '') {
            http_response_code(400);
            echo json_encode(['exito' => false, 'msg' => 'Datos incompletos']);
            return;
        }

        // Imagen opcional
        $rutaImagen = null;
        if (!empty($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['imagen']['tmp_name'];
            $mime = @mime_content_type($tmp) ?: '';
            $ok   = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
            $max  = 2 * 1024 * 1024;

            if (!$ok) {
                http_response_code(415);
                echo json_encode(['exito' => false, 'msg' => 'Formato no permitido']);
                return;
            }
            if ((int)$_FILES['imagen']['size'] > $max) {
                http_response_code(413);
                echo json_encode(['exito' => false, 'msg' => 'Imagen > 2MB']);
                return;
            }

            $ext = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp', 'image/gif' => '.gif'][$mime] ?? '.bin';
            $dirPublico = 'Assets/imagen/preguntas';
            $dirFisico  = rtrim(BASE_PATH ?? (__DIR__ . '/..'), '/\\') . '/' . $dirPublico;
            if (!is_dir($dirFisico)) @mkdir($dirFisico, 0775, true);

            $nombre = 'preg_' . $uid . '_' . time() . $ext;
            if (!@move_uploaded_file($tmp, $dirFisico . '/' . $nombre)) {
                http_response_code(500);
                echo json_encode(['exito' => false, 'msg' => 'Error guardando imagen']);
                return;
            }
            $rutaImagen = $dirPublico . '/' . $nombre;
        }

        require_once BASE_PATH . 'Models/PreguntaModel.php';
        $m  = new PreguntaModel();
        $id = $m->crearPregunta($uid, $cursoId, $leccionId, $html, $rutaImagen);
        echo ($id > 0)
            ? json_encode(['exito' => true, 'id' => $id])
            : (http_response_code(500) || print json_encode(['exito' => false, 'msg' => 'No se pudo crear']));
    }

    // Listado de preguntas (JSON)
    public function misPreguntas()
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['exito' => false, 'msg' => 'No autorizado']);
            exit;
        }

        header('Content-Type: application/json; charset=UTF-8');
        require_once BASE_PATH . 'Models/PreguntaModel.php';

        $m      = new PreguntaModel();
        $estado = $_GET['estado'] ?? null;
        $items  = $m->listarPorUsuario((int)$_SESSION['user_id'], $estado, 20);

        foreach ($items as &$p) {
            $p['avatar'] = !empty($_SESSION['user']['foto'])
                ? BASE_URL . 'Assets/imagen/users/' . $_SESSION['user']['foto']
                : BASE_URL . 'Assets/imagen/usuario.png';
        }

        echo json_encode(['exito' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function Dashboard()
    {


        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }
        $this->model = new UsuariosModel();
        // Resumen (ya lo tenías)
        $resumen = $this->model->obtenerResumenDashboard($usuario_id) ?: [
            'cursos_completados' => 0,
            'horas_dedicadas'    => 0,
            'distribucion'       => []
        ];

        // Extras que hicimos antes (si los usas)
        $racha      = $this->model->obtenerRachaEstudio($usuario_id);
        $semanal    = $this->model->obtenerEstudioSemanal($usuario_id);
        $topCursos  = $this->model->obtenerTopProgresoCursos($usuario_id, 5);

        // NUEVO: últimas lecciones vistas
        $ultimasLecciones = $this->model->obtenerUltimasLeccionesVistas($usuario_id, 6);
        $noticias = $this->model->obtenerUltimasNoticias(
            ['web', 'unity', 'blender'], // ← cambia si tus categorías tienen otros nombres
            6
        );

        // (Opcional) modelos 3D recientes — solo si creaste la tabla
        // $modelosRecientes = $this->model->obtenerModelosRecientes($usuario_id, 6);

        $data = [
            'pageTitle'        => 'Dashboard',
            'resumen'          => $resumen,
            'racha'            => $racha,
            'semanal'          => $semanal,
            'topCursos'        => $topCursos,
            'ultimasLecciones' => $ultimasLecciones,
            'noticias'         => $noticias,
            // 'modelosRecientes'  => $modelosRecientes ?? [],
            'scope'            => 'usuario',
            'WRAP_MAIN'        => 'container'
        ];

        $this->view('Usuario/pages/dashboard', $data);
    }
    public function NoticiasAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }

        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            http_response_code(401);
            exit;
        }
        $this->model = new UsuariosModel();
        $categoria = $_POST['categoria'] ?? 'todas';
        $limite    = (int)($_POST['limite'] ?? 6);
        if ($limite < 1 || $limite > 24) $limite = 6;

        // (opcional) validar CSRF si ya tienes helper
        // if (!verificar_csrf($_POST['csrf'] ?? '')) { http_response_code(419); exit; }

        $items = $this->model->obtenerNoticiasAjax($categoria, $limite, (int)$usuario_id);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'items' => $items]);
    }

    public function MarcarNoticiaLeida()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }

        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            http_response_code(401);
            exit;
        }
        $this->model = new UsuariosModel();
        $post_id = (int)($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msg' => 'post_id inválido']);
            exit;
        }

        $ok = $this->model->marcarNoticiaLeida((int)$usuario_id, $post_id);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok]);
    }



    public function ProgresoCursoAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }

        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            http_response_code(401);
            exit;
        }

        $this->model = new UsuariosModel();
        $curso_id = (int)($_POST['curso_id'] ?? 0);
        if ($curso_id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false]);
            exit;
        }

        $detalle = $this->model->obtenerDetalleProgresoCurso((int)$usuario_id, $curso_id);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'detalle' => $detalle]);
    }
    public function ExportarProgresosCSV()
    {
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        $this->model = new UsuariosModel();

        $categoria = $_GET['cat']  ?? 'todas';
        $orden    = $_GET['sort'] ?? 'curso';
        $dir      = $_GET['dir']  ?? 'asc';

        $rows = $this->model->obtenerProgresosUsuarioParaCSV((int)$usuario_id, $categoria, $orden, $dir);

        // Cabeceras CSV
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="mis_progresos.csv"');

        $out = fopen('php://output', 'w');

        // Encabezados
        fputcsv($out, ['Curso', 'Categoría', 'Nivel', 'Porcentaje', 'Lecciones', 'Horas', 'Último acceso'], ';');

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['curso_titulo'],
                $r['categoria'],
                $r['nivel'],
                $r['porcentaje'] . '%',
                $r['lecciones_completadas'] . '/' . $r['total_lecciones'],
                number_format((float)$r['horas_estudio'], 1, ',', '.') . ' h',
                !empty($r['ultimo_acceso']) ? date('d/m/Y H:i', strtotime($r['ultimo_acceso'])) : '-'
            ], ';');
        }
        fclose($out);
        exit;
    }
    // Ver una lección
    public function Leccion($leccion_id)
    {
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        $this->model = new UsuariosModel();

        $leccion_id = (int)$leccion_id;
        $detalle = $this->model->obtenerLeccionDetalle((int)$usuario_id, $leccion_id);
        if (!$detalle) {
            $_SESSION['alert'] = ['icon' => 'error', 'title' => 'Lección no encontrada', 'text' => 'La lección solicitada no existe.'];
            header("Location: " . BASE_URL . "Usuario/MisCursos");
            exit;
        }

        // marcar acceso (crea/actualiza fila lu)
        $this->model->tocarLeccionUsuario((int)$usuario_id, $leccion_id);

        $vecinas = $this->model->obtenerLeccionVecinas((int)$detalle['curso_id'], $leccion_id);

        $data = [
            'pageTitle' => $detalle['leccion_titulo'] . ' · ' . $detalle['curso_titulo'],
            'detalle'   => $detalle,
            'vecinas'   => $vecinas,
            'scope'     => 'usuario',
            'WRAP_MAIN' => 'container'
        ];
        $this->view('Usuario/leccion', $data);
    }

    // AJAX para marcar completada/desmarcar desde la vista lección
    public function ToggleLeccionAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            http_response_code(401);
            exit;
        }

        $leccion_id = (int)($_POST['leccion_id'] ?? 0);
        $estado     = (int)($_POST['estado'] ?? 0) === 1;

        $this->model = new UsuariosModel();
        $ok = $this->model->setLeccionCompletada((int)$usuario_id, $leccion_id, $estado);

        header('Content-Type: application/json');
        echo json_encode(['ok' => $ok]);
    }
    public function ProgresosJSON()
    {
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            http_response_code(401);
            exit;
        }

        $this->model  = new UsuariosModel();
        $categoria = $_GET['cat']  ?? 'todas';
        $orden     = $_GET['sort'] ?? 'curso';
        $dir       = $_GET['dir']  ?? 'asc';

        $rows = $this->model->obtenerProgresosUsuarioParaCSV((int)$usuario_id, $categoria, $orden, $dir);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'items' => $rows]);
    }
    public function ExportarProgresosExcel()
    {
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        $this->model  = new UsuariosModel();
        $categoria = $_GET['cat']  ?? 'todas';
        $orden     = $_GET['sort'] ?? 'curso';
        $dir       = $_GET['dir']  ?? 'asc';

        $rows = $this->model->obtenerProgresosUsuarioParaCSV((int)$usuario_id, $categoria, $orden, $dir);

        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=mis_progresos.xls");

        echo "<table border='1'>";
        echo "<tr><th>Curso</th><th>Categoría</th><th>Nivel</th><th>%</th><th>Lecciones</th><th>Horas</th><th>Último acceso</th></tr>";
        foreach ($rows as $r) {
            $ult = !empty($r['ultimo_acceso']) ? date('d/m/Y H:i', strtotime($r['ultimo_acceso'])) : '-';
            echo "<tr>";
            echo "<td>" . htmlspecialchars($r['curso_titulo']) . "</td>";
            echo "<td>" . htmlspecialchars($r['categoria']) . "</td>";
            echo "<td>" . htmlspecialchars($r['nivel']) . "</td>";
            echo "<td>" . (int)$r['porcentaje'] . "%</td>";
            echo "<td>" . (int)$r['lecciones_completadas'] . "/" . (int)$r['total_lecciones'] . "</td>";
            echo "<td>" . number_format((float)$r['horas_estudio'], 1, ',', '.') . "</td>";
            echo "<td>" . $ult . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        exit;
    }
    public function MisProgresos()
    {
        $usuario_id = $_SESSION['user']['id'] ?? null;
        if (!$usuario_id) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        $this->model = new UsuariosModel();
        $categoria = $_GET['cat']  ?? 'todas';
        $orden     = $_GET['sort'] ?? 'curso';
        $dir       = $_GET['dir']  ?? 'asc';
        $pagina    = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $porPag    = isset($_GET['per']) ? (int)$_GET['per']  : 10;

        $total   = $this->model->contarProgresosUsuario((int)$usuario_id, $categoria);
        $cursos  = $this->model->obtenerProgresosUsuarioPaginado((int)$usuario_id, $categoria, $orden, $dir, $pagina, $porPag);
        $resumen = $this->model->obtenerResumenAreasProgreso((int)$usuario_id);
        $totalPag = max(1, (int)ceil($total / max(1, $porPag)));
        $pagina   = min(max(1, $pagina), $totalPag);

        $logros = $this->model->obtenerLogrosUsuario((int)$usuario_id);

        $data = [
            'pageTitle' => 'Mis Progresos',
            'cursos'    => $cursos,
            'resumen'   => $resumen,
            'categoria' => $categoria,
            'orden'     => $orden,
            'dir'       => $dir,
            'pagina'    => $pagina,
            'total'     => $total,
            'porPag'    => $porPag,
            'totalPag'  => $totalPag,
            'logros'    => $logros,
            'scope'     => 'usuario',
            'WRAP_MAIN' => 'container'
        ];
        $this->view('Usuario/pages/mis-progresos', $data);
    }
    public function Perfil()
    {
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        $this->model = new UsuariosModel();
        $perfil   = $this->model->obtenerPerfil((int)$u['id']);
        $sesiones = $this->model->obtenerSesionesUsuario((int)$u['id'], 10);

        $data = [
            'pageTitle' => 'Mi perfil',
            'perfil'    => $perfil,
            'sesiones'  => $sesiones,
            'scope'     => 'usuario',
            'WRAP_MAIN' => 'container'
        ];
        $this->view('Usuario/pages/perfil', $data);
    }

    /** Datos personales + profesional */
    public function ActualizarPerfilAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $d = [
            'nombre'            => trim($_POST['nombre'] ?? ''),
            'apellido'          => trim($_POST['apellido'] ?? ''),
            'bio'               => trim($_POST['bio'] ?? ''),
            'rol_principal'     => $_POST['rol_principal'] ?? null,
            'experiencia_anios' => (int)($_POST['experiencia_anios'] ?? 0),
            'disponibilidad'    => $_POST['disponibilidad'] ?? null,
        ];

        $this->model = new UsuariosModel();
        $ok = $this->model->actualizarPerfilBasico((int)$u['id'], $d);

        // skills (coma-separado)
        $skills = array_filter(array_map('trim', explode(',', $_POST['skills'] ?? '')));
        if ($skills) $this->model->guardarSkills((int)$u['id'], $skills);

        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok]);
    }

    /** Links */
    public function GuardarLinksAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $this->model = new UsuariosModel();
        $tipos = ['github', 'gitlab', 'bitbucket', 'itch', 'artstation', 'behance', 'linkedin', 'web'];
        $ok = true;
        foreach ($tipos as $t) {
            $url = trim($_POST['link_' . $t] ?? '');
            if ($url === '') continue;
            $ok = $ok && $this->model->upsertLink((int)$u['id'], $t, $url);
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok]);
    }

    /** Preferencias */
    public function GuardarPreferenciasAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $p = [
            'idioma'        => $_POST['idioma'] ?? 'es',
            'zona_horaria'  => $_POST['zona_horaria'] ?? 'Europe/Madrid',
            'formato_fecha' => $_POST['formato_fecha'] ?? 'dmy',
            'tema'          => $_POST['tema'] ?? 'auto',
            'inicio_panel'  => $_POST['inicio_panel'] ?? 'dashboard',
        ];
        $this->model = new UsuariosModel();
        $ok = $this->model->upsertPreferencias((int)$u['id'], $p);

        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok]);
    }

    /** Notificaciones */
    public function GuardarNotificacionesAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $n = [
            'correo_respuestas'       => (int)!empty($_POST['correo_respuestas']),
            'correo_nuevas_lecciones' => (int)!empty($_POST['correo_nuevas_lecciones']),
            'correo_noticias_web'     => (int)!empty($_POST['correo_noticias_web']),
            'correo_noticias_unity'   => (int)!empty($_POST['correo_noticias_unity']),
            'correo_noticias_blender' => (int)!empty($_POST['correo_noticias_blender']),
            'avisos_racha'            => (int)!empty($_POST['avisos_racha']),
        ];
        $this->model = new UsuariosModel();
        $ok = $this->model->upsertNotificaciones((int)$u['id'], $n);

        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok]);
    }

    /** Cambiar contraseña */
    public function CambiarPasswordAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $actual = $_POST['actual'] ?? '';
        $nueva  = $_POST['nueva'] ?? '';
        $repetir = $_POST['repetir'] ?? '';
        if ($nueva === '' || $nueva !== $repetir) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'msg' => 'La nueva contraseña no coincide.']);
            return;
        }
        if (strlen($nueva) < 6) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'msg' => 'Mínimo 6 caracteres.']);
            return;
        }

        $this->model = new UsuariosModel();
        $res = $this->model->cambiarPassword((int)$u['id'], $actual, $nueva);
        header('Content-Type: application/json');
        echo json_encode($res);
    }

    /** Subir avatar */
    public function SubirAvatarAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        if (empty($_FILES['avatar']['tmp_name'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msg' => 'Sin archivo']);
            return;
        }

        $tmp  = $_FILES['avatar']['tmp_name'];
        $name = $_FILES['avatar']['name'];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'msg' => 'Formato no permitido']);
            return;
        }
        $destDir = BASE_PATH . 'Assets/imagen/users/';
        if (!is_dir($destDir)) @mkdir($destDir, 0777, true);
        $file = 'u' . $u['id'] . '_' . time() . '.' . $ext;
        $ok   = move_uploaded_file($tmp, $destDir . $file);
        if ($ok) {
            $this->model = new UsuariosModel();
            $this->model->update("UPDATE Users SET foto=? WHERE id=?", [$file, (int)$u['id']]);
            $_SESSION['user']['foto'] = $file;
        }
        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok, 'url' => BASE_URL . 'Assets/imagen/users/' . $file]);
    }
    public function NotificacionesResumenAjax()
    {
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }
        $this->model = new UsuariosModel();
        $res = [
            'mensajes' => $this->model->contarMensajesNoLeidos((int)$u),
            'avisos'   => $this->model->contarAvisosNoLeidos((int)$u)
        ];
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'resumen' => $res]);
    }

    public function NotificacionesListaAjax()
    {
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }
        $tipo = $_GET['tipo'] ?? 'mensajes'; // 'mensajes' | 'avisos'
        $lim  = isset($_GET['lim']) ? (int)$_GET['lim'] : 6;

        $this->model = new UsuariosModel();
        if ($tipo === 'avisos') {
            $items = $this->model->listarAvisosRecientes((int)$u, $lim);
        } else {
            $items = $this->model->listarMensajesRecientes((int)$u, $lim);
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'tipo' => $tipo, 'items' => $items]);
    }

    public function NotificacionesMarcarLeidasAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $tipo = $_POST['tipo'] ?? '';
        $ids  = $_POST['ids'] ?? [];
        if (!is_array($ids)) $ids = [];

        $this->model = new UsuariosModel();
        $ok = false;
        if ($tipo === 'mensajes') {
            $ok = $this->model->marcarHilosLeidos((int)$u, $ids);
        } elseif ($tipo === 'avisos') {
            $ok = $this->model->marcarAvisosLeidos((int)$u, $ids);
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)$ok]);
    }
    public function Mensajes()
    {
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            header("Location: " . BASE_URL . "Auth/login");
            exit;
        }

        // Hilo preseleccionado (opcional ?hilo=ID)
        $hiloId = isset($_GET['hilo']) ? (int)$_GET['hilo'] : 0;

        $data = [
            'pageTitle' => 'Mensajes',
            'scope'     => 'usuario',
            'WRAP_MAIN' => 'container',
            'hiloId'    => $hiloId
        ];
        $this->view('Usuario/pages/mensajes', $data);
    }

    /** Lista de hilos del usuario (con último mensaje y no leídos) */
    public function MensajesListaAjax()
    {
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }
        $this->model = new UsuariosModel();
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $per   = min(30, max(5, (int)($_GET['per'] ?? 10)));
        $offs  = ($page - 1) * $per;

        // total hilos
        $rowT = $this->model->select_one("SELECT COUNT(*) AS t FROM mensajes_hilos_part WHERE usuario_id=?", [(int)$u]);
        $total = (int)($rowT['t'] ?? 0);

        // lista paginada
        $hilos = $this->model->listarHilosUsuario((int)$u, $per, $offs);

        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'items' => $hilos, 'total' => $total, 'page' => $page, 'per' => $per]);
    }


    /** Enviar mensaje al hilo */
    public function EnviarMensajeAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $hiloId = (int)($_POST['hilo'] ?? 0);
        $cuerpo = trim($_POST['cuerpo'] ?? '');

        // ¿hay adjuntos múltiples o el legacy 'adjunto'?
        $tieneAdjuntos = !empty($_FILES['adjuntos']['tmp_name'][0] ?? null) || !empty($_FILES['adjunto']['tmp_name']);

        if ($hiloId <= 0 || ($cuerpo === '' && !$tieneAdjuntos)) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'msg' => 'Mensaje vacío']);
            return;
        }

        $this->model = new UsuariosModel();
        $part = $this->model->select_one("SELECT 1 FROM mensajes_hilos_part WHERE hilo_id=? AND usuario_id=?", [$hiloId, (int)$u]);
        if (!$part) {
            http_response_code(403);
            exit;
        }

        // 1) Inserta el mensaje (aunque solo sea adjuntos)
        $mensaje_id = (int)$this->model->insert(
            "INSERT INTO mensajes (hilo_id, remitente_id, cuerpo) VALUES (?,?,?)",
            [$hiloId, (int)$u, $cuerpo]
        );

        $adjuntosGuardados = [];

        // helper para guardar un fichero
        $guardarAdj = function ($tmp, $name) use ($mensaje_id, &$adjuntosGuardados) {
            $type = mime_content_type($tmp) ?: 'application/octet-stream';
            $size = filesize($tmp) ?: 0;
            $allow = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
            if (!in_array($type, $allow) || $size > 5 * 1024 * 1024) return false;

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $destDir = BASE_PATH . 'Assets/imagen/mensajes/';
            if (!is_dir($destDir)) @mkdir($destDir, 0777, true);
            $file = 'm_' . $mensaje_id . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (!move_uploaded_file($tmp, $destDir . $file)) return false;

            $this->model->insert(
                "INSERT INTO mensajes_adjuntos (mensaje_id, archivo, tipo, tamano) VALUES (?,?,?,?)",
                [$mensaje_id, $file, $type, (int)$size]
            );
            $adjuntosGuardados[] = [
                'url'   => BASE_URL . 'Assets/imagen/mensajes/' . $file,
                'tipo'  => $type,
                'tamano' => (int)$size
            ];
            return true;
        };

        // 2) Guardar múltiples adjuntos si vienen como adjuntos[]
        if (!empty($_FILES['adjuntos']['tmp_name'][0] ?? null)) {
            $count = count($_FILES['adjuntos']['tmp_name']);
            for ($i = 0; $i < $count; $i++) {
                if (empty($_FILES['adjuntos']['tmp_name'][$i])) continue;
                $guardarAdj($_FILES['adjuntos']['tmp_name'][$i], $_FILES['adjuntos']['name'][$i]);
            }
        } elseif (!empty($_FILES['adjunto']['tmp_name'])) { // compatibilidad con versión anterior
            $guardarAdj($_FILES['adjunto']['tmp_name'], $_FILES['adjunto']['name']);
        }

        // 3) Crear notificaciones a otros participantes (ver apartado B)
        $this->notificarParticipantesPorNuevoMensaje($hiloId, (int)$u, $cuerpo);

        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'mensaje_id' => $mensaje_id, 'adjuntos' => $adjuntosGuardados]);
    }

    private function notificarParticipantesPorNuevoMensaje(int $hiloId, int $remitenteId, string $cuerpo)
    {
        // resumen corto (sin HTML)
        $resumen = trim(preg_replace('~<[^>]+>~', '', $cuerpo));
        if ($resumen === '') $resumen = 'Nuevo mensaje';

        // destinatarios = todos los del hilo excepto el remitente
        $rows = $this->model->select(
            "SELECT usuario_id FROM mensajes_hilos_part WHERE hilo_id=? AND usuario_id<>?",
            [$hiloId, $remitenteId]
        );
        if (empty($rows)) return;

        // título con asunto del hilo
        $h = $this->model->select_one("SELECT asunto FROM mensajes_hilos WHERE id=?", [$hiloId]);
        $titulo = 'Respuesta en: ' . ($h['asunto'] ?? 'Conversación');

        $url = BASE_URL . 'Usuario/Mensajes?hilo=' . $hiloId;

        // Inserta notificaciones
        foreach ($rows as $r) {
            $uid = (int)$r['usuario_id'];
            $this->model->insert(
                "INSERT INTO notificaciones (usuario_id, tipo, titulo, resumen, url, leido)
             VALUES (?, 'sistema', ?, ?, ?, 0)",
                [$uid, $titulo, mb_substr($resumen, 0, 200), $url]
            );
        }
    }



    /** Crear hilo nuevo (asunto + participantes) */
    public function CrearHiloAjax()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }

        $asunto = trim($_POST['asunto'] ?? '');

        // 1) intenta leer 'para' estándar (comma-separated), luego otros nombres comunes, luego hidden
        $paraRaw = $_POST['para'] ?? '';
        if ($paraRaw === '' && isset($_POST['para_ids']))   $paraRaw = $_POST['para_ids'];
        if ($paraRaw === '' && isset($_POST['hidden_para'])) $paraRaw = $_POST['hidden_para'];
        if ($paraRaw === '' && isset($_POST['hiddenParaSel'])) $paraRaw = $_POST['hiddenParaSel']; // por si acaso

        // 2) parsea permitiendo comas y espacios
        $paraIds = array_values(array_unique(array_filter(array_map('intval', preg_split('/[,\s]+/', (string)$paraRaw)))));

        // 3) DEBUG: mira qué llegó realmente
        error_log('CrearHiloAjax asunto=' . $asunto . ' paraRaw=[' . $paraRaw . '] ids=' . json_encode($paraIds));

        if ($asunto === '' || empty($paraIds)) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'msg' => 'Faltan destinatarios o asunto', 'debug_para' => $paraRaw]);
            return;
        }


        $this->model = new UsuariosModel();
        $hiloId = (int)$this->model->insert("INSERT INTO mensajes_hilos (asunto) VALUES (?)", [$asunto]);
        if ($hiloId <= 0) {
            echo json_encode(['ok' => false]);
            return;
        }

        // Añadir participantes (incluye al remitente)
        $this->model->update("INSERT IGNORE INTO mensajes_hilos_part (hilo_id, usuario_id) VALUES (?,?)", [$hiloId, (int)$u]);
        foreach ($paraIds as $pid) {
            if ($pid > 0 && $pid !== (int)$u) {
                $this->model->update("INSERT IGNORE INTO mensajes_hilos_part (hilo_id, usuario_id) VALUES (?,?)", [$hiloId, $pid]);
            }
        }


        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'hilo' => $hiloId]);
    }
    public function BuscarUsuariosAjax()
    {
        $yo = $_SESSION['user']['id'] ?? null;
        if (!$yo) {
            http_response_code(401);
            exit;
        }

        $q    = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per  = min(30, max(5, (int)($_GET['per'] ?? 10)));
        $offs = ($page - 1) * $per;

        $like = '%' . $q . '%';
        $params = [$like, $like, $like, (int)$yo];

        $sql = "SELECT SQL_CALC_FOUND_ROWS id, nombre_usuario, nombre, apellido, foto
            FROM Users
            WHERE (nombre_usuario LIKE ? OR nombre LIKE ? OR apellido LIKE ?)
              AND id <> ?
            ORDER BY nombre_usuario ASC
            LIMIT $per OFFSET $offs";

        $this->model = new UsuariosModel();
        $rows = $this->model->select($sql, $params);
        $totalRow = $this->model->select_one("SELECT FOUND_ROWS() AS t");
        $total = (int)($totalRow['t'] ?? 0);
        $hasMore = ($offs + count($rows)) < $total;

        foreach ($rows as &$r) {
            $r['avatar'] = !empty($r['foto'])
                ? BASE_URL . 'Assets/imagen/users/' . $r['foto']
                : BASE_URL . 'Assets/imagen/usuario.png';
            unset($r['foto']);
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'items' => $rows, 'hasMore' => $hasMore, 'total' => $total, 'page' => $page]);
    }

    public function MensajesHiloAjax()
    {
        $u = $_SESSION['user']['id'] ?? null;
        if (!$u) {
            http_response_code(401);
            exit;
        }
        $hiloId = (int)($_GET['hilo'] ?? 0);
        if ($hiloId <= 0) {
            http_response_code(400);
            exit;
        }

        $this->model = new UsuariosModel();
        $part = $this->model->select_one("SELECT 1 FROM mensajes_hilos_part WHERE hilo_id=? AND usuario_id=?", [$hiloId, (int)$u]);
        if (!$part) {
            http_response_code(403);
            exit;
        }

        $msgs = $this->model->listarMensajesDeHilo($hiloId, 100);

        // Marca es_mio
        foreach ($msgs as &$m) $m['es_mio'] = ((int)$m['remitente_id'] === (int)$u);

        // Adjuntos
        $ids = array_map(fn($r) => (int)$r['id'], $msgs);
        $adjs = $this->model->listarAdjuntosPorMensajes($ids);
        $map = [];
        foreach ($adjs as $a) {
            $mid = (int)$a['mensaje_id'];
            $map[$mid][] = [
                'url'   => BASE_URL . 'Assets/imagen/mensajes/' . $a['archivo'],
                'tipo'  => $a['tipo'],
                'tamano' => (int)$a['tamano']
            ];
        }
        foreach ($msgs as &$m) $m['adjuntos'] = $map[(int)$m['id']] ?? [];

        // Marcar leído este hilo
        $this->model->marcarHilosLeidos((int)$u, [$hiloId]);
        $participantes = $this->model->listarParticipantesHilo($hiloId);
        // etiqueta “otros” (sin mí) para cabecera:
        $otros = array_values(array_filter($participantes, fn($p) => (int)$p['id'] !== (int)$u));
        header('Content-Type: application/json');
        echo json_encode([
            'ok' => true,
            'hilo' => $hiloId,
            'items' => $msgs,
            'participantes' => $participantes,
            'otros' => $otros
        ]);
    }
}
