<?php
class Admin extends Controller
{
    public function index()
    {
        $data = [
            'scope' => 'admin',
            'page'  => 'dashboard',
            'mensajes' => 0,
            'publicaciones' => 0,
            'usuariosActivos' => 0,
        ];
        $this->view('Admin/index', $data);
    }

    // GET Admin/mensajes  → vista
    public function mensajes()
    {
        // Solo admin/tutor (ajusta a tu middleware)
        if (empty($_SESSION['user_id']) || ($_SESSION['user']['rol'] ?? '') !== 'admin') {
            header('Location: ' . BASE_URL . 'Auth/login');
            exit;
        }

        // Puedes cargar listado inicial si quieres, o dejarlo al JS por AJAX:
        // require_once 'Models/PreguntasModelo.php';
        // $m = new PreguntasModelo();
        // $qna = $m->listarPendientes(20);
        $qna = []; // lo cargará el JS

        $data['page_title'] = 'Mensajes (Q&A) - Orion3D';
        $page = 'mensajes'; // para cargar mensajes.js en el footer admin
        include 'Views/Templates/header.php';
        include 'Views/Admin/headerAdmin.php';
        include 'Views/Admin/mensajes.php';
        include 'Views/Admin/footerAdmin.php';
        include 'Views/Templates/footer.php';
    }

    // GET Admin/preguntaVer?id=123 → JSON de una pregunta concreta
    public function preguntaVer()
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id']) || ($_SESSION['user']['rol'] ?? '') !== 'admin') {
            http_response_code(401);
            echo json_encode(['exito' => false, 'msg' => 'No autorizado']);
            return;
        }
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['exito' => false, 'msg' => 'ID inválido']);
            return;
        }

        require_once 'Models/PreguntaModel.php';
        $m = new PreguntaModel();
        $p = $m->verPregunta($id);
        if (!$p) {
            http_response_code(404);
            echo json_encode(['exito' => false, 'msg' => 'No encontrada']);
            return;
        }

        $p['avatar'] = !empty($p['foto'])
            ? BASE_URL . 'Assets/imagen/users/' . $p['foto']
            : BASE_URL . 'Assets/imagen/usuario.png';

        echo json_encode(['exito' => true, 'pregunta' => $p]);
    }

    public function preguntasListado()
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id']) || ($_SESSION['user']['rol'] ?? '') !== 'admin') {
            http_response_code(401);
            echo json_encode(['exito' => false]);
            return;
        }
        $estado = $_GET['estado'] ?? null;
        $limite = (int)($_GET['limite'] ?? 12);

        require_once 'Models/PreguntaModel.php';
        $m = new PreguntaModel();
        $items = $m->listar($estado, $limite);

        foreach ($items as &$p) {
            $p['avatar'] = !empty($p['foto'])
                ? BASE_URL . 'Assets/imagen/users/' . $p['foto']
                : BASE_URL . 'Assets/imagen/usuario.png';
        }
        echo json_encode(['exito' => true, 'items' => $items]);
    }

    

    // POST Admin/responderPregunta → guarda respuesta + imagen (opcional)
    public function responderPregunta()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        header('Content-Type: application/json; charset=UTF-8');

        // Autorización básica
        if (empty($_SESSION['user_id']) || ($_SESSION['user']['rol'] ?? '') !== 'admin') {
            http_response_code(401);
            echo json_encode(['exito' => false, 'msg' => 'No autorizado']);
            return;
        }
        // CSRF
        if (empty($_POST['csrf']) || $_POST['csrf'] !== ($_SESSION['csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['exito' => false, 'msg' => 'CSRF']);
            return;
        }

        $preguntaId = (int)($_POST['pregunta_id'] ?? 0);
        $html       = trim($_POST['contenido_html'] ?? '');
        if ($preguntaId <= 0 || $html === '') {
            http_response_code(400);
            echo json_encode(['exito' => false, 'msg' => 'Datos incompletos']);
            return;
        }

        // Subida de imagen (opcional)
        $rutaImagen = null;
        if (!empty($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
            $tmp  = $_FILES['imagen']['tmp_name'];
            $mime = @mime_content_type($tmp) ?: '';
            $ok   = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
            $max  = 2 * 1024 * 1024; // 2MB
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

            $ext  = [
                'image/jpeg' => '.jpg',
                'image/png' => '.png',
                'image/webp' => '.webp',
                'image/gif' => '.gif'
            ][$mime] ?? '.bin';

            // Guarda en /Assets/imagen/respuestas
            $dirPublico = 'Assets/imagen/respuestas';
            $dirFisico  = rtrim(BASE_PATH ?? (__DIR__ . '/..'), '/\\') . '/' . $dirPublico;
            if (!is_dir($dirFisico)) {
                @mkdir($dirFisico, 0775, true);
            }

            $nombre = 'resp_' . $preguntaId . '_' . time() . $ext;
            $dest   = $dirFisico . '/' . $nombre;

            if (!@move_uploaded_file($tmp, $dest)) {
                http_response_code(500);
                echo json_encode(['exito' => false, 'msg' => 'Error guardando imagen']);
                return;
            }
            $rutaImagen = $dirPublico . '/' . $nombre; // relativa a BASE_URL
        }

        // Guarda la respuesta en la tabla RESPUESTAS
        require_once 'Models/RespuestaModel.php';
        $r = new RespuestaModel();
        $insertId = $r->crear($preguntaId, (int)$_SESSION['user_id'], $html, $rutaImagen);
        if ($insertId <= 0) {
            http_response_code(500);
            echo json_encode(['exito' => false, 'msg' => 'No se pudo guardar']);
            return;
        }

        // (Opcional) marcar la pregunta como respondida en su tabla, si la tienes
        // require_once 'Models/PreguntasModelo.php';
        // (new PreguntasModelo())->marcarEstado($preguntaId, 'respondida');

        // (Opcional) notificar al alumno
        // $alumnoId = (new PreguntasModelo())->obtenerUsuarioDePregunta($preguntaId);
        // if ($alumnoId) {
        //     require_once 'Models/NotificacionModelo.php';
        //     $n = new NotificacionModelo();
        //     $resumen = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, 160);
        //     $n->crear($alumnoId, '¡Tu pregunta tiene respuesta!', $resumen, BASE_URL.'Usuario/preguntas?focus='.$preguntaId);
        // }

        echo json_encode(['exito' => true, 'msg' => 'Respuesta enviada']);
    }

    public function respuestasDePregunta()
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id']) || ($_SESSION['user']['rol'] ?? '') !== 'admin') {
            http_response_code(401);
            echo json_encode(['exito' => false]);
            return;
        }
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['exito' => false]);
            return;
        }

        require_once 'Models/RespuestaModel.php';
        $m = new RespuestaModel();
        $items = $m->listarPorPregunta($id);
        echo json_encode(['exito' => true, 'items' => $items]);
    }


    public function notificaciones()
    { // GET Admin/notificaciones
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['exito' => false]);
            return;
        }

        require_once 'Models/NotificacionModel.php';
        $m   = new NotificacionModelo();
        $uid = (int)$_SESSION['user_id'];

        $items = $m->listarRecientes($uid, 10);
        $cuenta = $m->contarNoLeidas($uid);

        echo json_encode([
            'exito'  => true,
            'cuenta' => $cuenta,
            'items'  => array_map(function ($n) {
                return [
                    'id'        => (int)$n['id'],
                    'titulo'    => $n['titulo'],
                    'cuerpo'    => $n['cuerpo'],
                    'link'      => $n['link'] ?: (BASE_URL . 'Admin/mensajes'),
                    'leido'     => (int)$n['leido'],
                    'creado_at' => $n['creado_at'],
                ];
            }, $items),
        ]);
    }

    public function notificacionLeer()
    { // POST Admin/notificacionLeer
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['exito' => false]);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['exito' => false]);
            return;
        }

        require_once 'Models/NotificacionModel.php';
        $m   = new NotificacionModelo();
        $uid = (int)$_SESSION['user_id'];

        $ok = $m->marcarLeida($id, $uid) > 0;
        echo json_encode(['exito' => $ok]);
    }

    public function notificacionLeerTodas()
    { // POST Admin/notificacionLeerTodas
        header('Content-Type: application/json; charset=UTF-8');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['exito' => false]);
            return;
        }

        require_once 'Models/NotificacionModel.php';
        $m   = new NotificacionModelo();
        $uid = (int)$_SESSION['user_id'];

        $n = $m->marcarTodasLeidas($uid);
        echo json_encode(['exito' => true, 'marcadas' => $n]);
    }
}
