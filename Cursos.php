<?php
class Cursos extends Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->requiereLogin();

        $this->loadModel('CursosModel'); // usamos este modelo para progreso/lecciones
    }
    private function requiereLogin(): void
    {
        if (empty($_SESSION['user'])) {
            header('Location: ' . BASE_URL . 'Auth');
            exit;
        }
    }
    public function index()
    {
        $this->loadModel('CursosModel');

        $cat  = isset($_GET['cat'])  ? trim($_GET['cat'])  : null;
        $lvl  = isset($_GET['lvl'])  ? trim($_GET['lvl'])  : null;
        $q    = isset($_GET['q'])    ? trim($_GET['q'])    : null;
        $sort = $_GET['sort'] ?? 'recientes';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per  = (int)($_GET['per'] ?? 9);
        if (!in_array($per, [6, 9, 12, 18], true)) $per = 9;

        $res = $this->model->listarPublicadosPaged($cat ?: null, $lvl ?: null, $q ?: null, $sort, $page, $per);

        $data = [
            'page_title'   => 'Catálogo de cursos - Orion3D',
            'cursos'       => $res['items'],
            'total'        => $res['total'],
            'page'         => $res['page'],
            'per'          => $res['perPage'],
            'total_pages'  => max(1, (int)ceil(($res['total'] ?: 0) / $res['perPage'])),
            'categorias'   => $this->model->categorias(),
            'niveles'      => $this->model->niveles(),
            'filtro_cat'   => $cat,
            'filtro_lvl'   => $lvl,
            'busqueda'     => $q,
            'sort'         => $sort,
            'page_functions_js' => 'catalogoCursos.js'
        ];
        $this->view('Cursos/index', $data); // catálogo no usa panel de usuario
    }

    // Listado de lecciones del curso
    public function ver($cursoId)
    {
        if (empty($_SESSION['user'])) {
            header('Location: ' . BASE_URL . 'Auth');
            exit;
        }

        $uid = (int)$_SESSION['user']['id'];
        $this->loadModel('CursosModel');

        $curso     = $this->model->getCursoById((int)$cursoId);
        $lecciones = $this->model->listarLeccionesConEstado((int)$cursoId, $uid);
        $progreso  = $this->model->resumenProgresoCurso((int)$cursoId, $uid);

        // --- variables para el header global + layout usuario ---
        $scope      = 'usuario';
        $WRAP_MAIN  = 'none';
        $page_title = ($curso['titulo'] ?? 'Curso') . ' - Índice';
        $page_functions_js = 'cursoVer.js';

        // --- render con layout del panel ---
        include BASE_PATH . 'Views/Templates/header.php';
        include BASE_PATH . 'Views/Usuario/layout/headerUser.php';
        include BASE_PATH . 'Views/Cursos/ver.php';      // usa $cursoId, $lecciones, $progreso, etc.
        include BASE_PATH . 'Views/Usuario/layout/footerUser.php';
        include BASE_PATH . 'Views/Templates/footer.php';
    }




    // Marcar/desmarcar lección como completada (AJAX)
    public function toggleLeccion()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        if (empty($_SESSION['user'])) {
            http_response_code(401);
            exit;
        }
        if (!csrf_verify($_POST['csrf'] ?? '')) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'CSRF']);
            return;
        }

        $userId    = (int)$_SESSION['user']['id'];
        $leccionId = (int)($_POST['leccion_id'] ?? 0);
        $estado    = (int)($_POST['estado'] ?? 0);

        if ($leccionId <= 0 || ($estado !== 0 && $estado !== 1)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Parámetros inválidos']);
            return;
        }
        // antes de setLeccionEstado():
        $prev = $this->model->getLeccionEstado($userId, $leccionId);
        $ok = $this->model->setLeccionEstado($userId, $leccionId, $estado);
        // si pasó de NO→SÍ, sumamos 10 min; si SÍ→NO, restamos 10 min (opcional)
        if ($ok) {
            if ($prev === 0 && $estado === 1) {
                $this->model->addStudyMinutes($userId, 10);
            }
            if ($prev === 1 && $estado === 0) {
                $this->model->subStudyMinutes($userId, 10);
            }
        }

        $cursoId = $this->model->getCursoIdByLeccion($leccionId);
        $curso   = $cursoId ? $this->model->getProgresoCurso($userId, $cursoId) : ['tot' => 0, 'comp' => 0, 'pct' => 0];
        $resumen = $this->model->getResumenProgreso($userId);
        $badges  = $this->model->getBadges($userId); // pendientes/favoritos

        header('Content-Type: application/json');
        echo json_encode([
            'success' => (bool)$ok,
            'curso'   => $curso,
            'resumen' => $resumen,
            'badges'  => $badges
        ]);
        exit;
    }

    public function preguntar()
    {
        // Solo POST y usuario autenticado (el Middleware ya lo comprueba, pero reforzamos)
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user']['id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'auth']);
            return;
        }

        // CSRF
        if (!csrf_verify($_POST['csrf'] ?? '')) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'CSRF']);
            return;
        }

        // Datos
        $userId    = (int)$_SESSION['user']['id'];
        $cursoId   = (int)($_POST['curso_id'] ?? 0);
        $leccionId = (int)($_POST['leccion_id'] ?? 0);
        $htmlIn    = trim($_POST['contenido_html'] ?? '');

        if ($cursoId <= 0 || $leccionId <= 0 || $htmlIn === '') {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'bad']);
            return;
        }

        // Sanitizar: mantener etiquetas seguras
        $safeHtml = strip_tags($htmlIn, '<p><b><strong><i><em><u><ul><ol><li><br><a><code><pre><img>');
        $safeHtml = preg_replace('/on\w+="[^"]*"/i', '', $safeHtml);                           // quitar onClick/onLoad/...
        $safeHtml = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $safeHtml);         // quitar <script>

        // Imagen opcional
        $imgPath = null;
        if (!empty($_FILES['imagen']['name']) && $_FILES['imagen']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']) && $_FILES['imagen']['size'] <= 2 * 1024 * 1024) {
                $dir = 'Assets/imagen/qna/';
                if (!is_dir($dir)) @mkdir($dir, 0777, true);
                $fname = 'q_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                $dest  = $dir . $fname;
                if (move_uploaded_file($_FILES['imagen']['tmp_name'], $dest)) {
                    $imgPath = $dest;
                }
            }
        }

        // Modelos: usa instancias dedicadas, NO pises $this->model
        require_once BASE_PATH . 'Models/CursosModel.php';
        $cursosModel = new CursosModel();

        $id = $cursosModel->insertPregunta($userId, $cursoId, $leccionId, $safeHtml, $imgPath);
        if ($id <= 0) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'db']);
            return;
        }

        // Notificar admins
        require_once BASE_PATH . 'Models/UserModel.php';
        $userModel = new UserModel();
        $admins    = $userModel->getAdmins();  // asegúrate de que existe este método en UserModel

        require_once BASE_PATH . 'Models/AdminModel.php';
        $notifModel = new AdminModel();

        $autorNombre = $_SESSION['user']['nombre'] ?? ($_SESSION['user']['nombre_usuario'] ?? 'Alumno');
        $link        = BASE_URL . 'Admin/preguntas?focus=' . $id;

        foreach ($admins as $a) {
            // Notificación interna
            $notifModel->crear((int)$a['id'], "Nueva pregunta de $autorNombre", "Revisa la nueva duda.", $link);

            // Email
            if (!empty($a['email'])) {
                $emailBody = "<h3>Nueva pregunta</h3>
                <p><b>Alumno:</b> " . htmlspecialchars($autorNombre) . "</p>
                <p><b>Curso/Lección:</b> #{$cursoId} / #{$leccionId}</p>
                <p><b>Contenido:</b></p>{$safeHtml}";
                send_mail($a['email'], $a['nombre'] ?? ($a['nombre_usuario'] ?? 'Admin'), "Nueva pregunta en Orion3D", $emailBody);
            }
        }

        // Respuesta JSON para el front
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'item' => [
                'id'             => $id,
                'contenido_html' => $safeHtml,
                'imagen'         => $imgPath
            ]
        ]);
        exit;
    }

    public function leccion($cursoId, $leccionId)
    {
        if (empty($_SESSION['user'])) {
            header('Location: ' . BASE_URL . 'Auth');
            exit;
        }

        $uid       = (int)$_SESSION['user']['id'];
        $cursoId   = (int)$cursoId;
        $leccionId = (int)$leccionId;

        $curso   = $this->model->getCursoById($cursoId);
        $leccion = $this->model->getLeccionDeCurso($cursoId, $leccionId);
        if (!$curso || !$leccion) {
            $_SESSION['alert'] = ['icon' => 'error', 'title' => 'No encontrada', 'text' => 'Esa lección no existe en este curso.'];
            header('Location: ' . BASE_URL . 'Cursos/ver/' . $cursoId);
            exit;
        }

        $lecciones = $this->model->listarLeccionesConEstado($cursoId, $uid);
        $prog      = $this->model->resumenProgresoCurso($cursoId, $uid);
        $preguntas = $this->model->getPreguntasLeccion($leccionId);

        $page_title        = $curso['titulo'] . ' - ' . $leccion['titulo'];
        $page_functions_js = 'usuario/leccion.js';

        // Layout del panel
        $scope     = 'usuario';
        $WRAP_MAIN = 'none';

        // Si quieres pantalla amplia para la lectura:
        $MOSTRAR_SIDEBAR = false; // <-- usa esto si tu headerUser.php lo respeta
        $MOSTRAR_TOPBAR  = false;  // puedes poner false si quieres modo "lectura total"

        include BASE_PATH . 'Views/Templates/header.php';
        include BASE_PATH . 'Views/Usuario/layout/headerUser.php';
        include BASE_PATH . 'Views/Usuario/pages/leccion.php';
        include BASE_PATH . 'Views/Usuario/layout/footerUser.php';
        include BASE_PATH . 'Views/Templates/footer.php';
    }
    
    // GET Cursos/hiloLeccion?leccion_id=123 → JSON: preguntas + respuestas
    public function hiloLeccion()
    {
        if (empty($_GET['leccion_id'])) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['exito' => false, 'msg' => 'id']);
            return;
        }
        if (empty($_SESSION['user'])) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['exito' => false, 'msg' => 'auth']);
            return;
        }

        $leccionId = (int)$_GET['leccion_id'];
        require_once BASE_PATH . 'Models/CursosModel.php';
        $m = new CursosModel();
        $hilo = $m->getHiloLeccion($leccionId); // 👈 nuevo método de modelo

        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['exito' => true, 'items' => $hilo], JSON_UNESCAPED_UNICODE);
    }
}
