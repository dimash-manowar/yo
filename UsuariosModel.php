<?php
class UsuariosModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    public function getBadges(int $userId): array
    {
        $pend = $this->select_one("SELECT COUNT(*) c FROM lecciones_usuarios WHERE usuario_id = ? AND completada = 0", [$userId]);
        $fav  = $this->select_one("SELECT COUNT(*) c FROM favoritos WHERE usuario_id = ?", [$userId]);
        return ['pendientes' => (int)($pend['c'] ?? 0), 'favoritos' => (int)($fav['c'] ?? 0)];
    }

    public function isFavorite(int $userId, string $tipo, int $refId): bool
    {
        $row = $this->select_one(
            "SELECT 1 FROM favoritos WHERE usuario_id=? AND tipo=? AND ref_id=? LIMIT 1",
            [$userId, $tipo, $refId]
        );
        return (bool)$row;
    }

    public function addFavorite(int $userId, string $tipo, int $refId): bool
    {
        try {
            $this->insert(
                "INSERT INTO favoritos (usuario_id, tipo, ref_id) VALUES (?,?,?)",
                [$userId, $tipo, $refId]
            );
            return true;
        } catch (PDOException $e) {
            // Si existe UNIQUE, ignoramos duplicado
            return false;
        }
    }

    public function removeFavorite(int $userId, string $tipo, int $refId): bool
    {
        return $this->delete(
            "DELETE FROM favoritos WHERE usuario_id=? AND tipo=? AND ref_id=?",
            [$userId, $tipo, $refId]
        );
    }

    public function listFavoritos(int $userId): array
    {
        // Ajusta a tu esquema real de cursos/lecciones/posts si lo tienes.
        // De momento, devolvemos básico.
        return $this->select(
            "SELECT id, tipo, ref_id, created_at FROM favoritos WHERE usuario_id=? ORDER BY created_at DESC",
            [$userId]
        );
    }
    /* === Resumen global de progreso === */
    public function getResumenProgreso(int $userId): array
    {
        $cursos = $this->select_one("
          SELECT COUNT(DISTINCT m.curso_id) c
          FROM matriculas m
          WHERE m.usuario_id = ?", [$userId]);

        $tot = $this->select_one("
          SELECT COUNT(*) t
          FROM lecciones l
          INNER JOIN matriculas m ON m.curso_id = l.curso_id
          WHERE m.usuario_id = ?", [$userId]);

        $comp = $this->select_one("
          SELECT COUNT(*) c
          FROM lecciones_usuarios lu
          INNER JOIN lecciones l ON l.id = lu.leccion_id
          INNER JOIN matriculas m ON m.curso_id = l.curso_id
          WHERE lu.usuario_id = ? AND lu.completada = 1", [$userId]);

        $leccionesTot = (int)($tot['t'] ?? 0);
        $leccionesComp = (int)($comp['c'] ?? 0);
        $progresoPct  = $leccionesTot > 0 ? round(($leccionesComp / $leccionesTot) * 100) : 0;

        // horas de la última semana
        $horasSemana = $this->getActividadSemanal($userId)['horas'];

        return [
            'cursos'         => (int)($cursos['c'] ?? 0),
            'lecciones_tot'  => $leccionesTot,
            'lecciones_comp' => $leccionesComp,
            'progreso_pct'   => $progresoPct,
            'horas_semana'   => array_sum($horasSemana),
        ];
    }
    /* === Actividad por día (últimos 7) === */
    public function getActividadSemanal(int $userId): array
    {
        // Traer minutos por fecha (últimos 7 días)
        $rows = $this->select("
          SELECT fecha, SUM(minutos) min
          FROM sesiones_estudio
          WHERE usuario_id = ? AND fecha >= (CURDATE() - INTERVAL 6 DAY)
          GROUP BY fecha
          ORDER BY fecha ASC", [$userId]);

        // Mapa fecha -> horas
        $map = [];
        foreach ($rows as $r) {
            $map[$r['fecha']] = round(($r['min'] ?? 0) / 60, 2);
        }

        // Completar los 7 días
        $labels = [];
        $horas  = [];
        for ($i = 6; $i >= 0; $i--) {
            $f = date('Y-m-d', strtotime("-$i day"));
            // Etiquetas: L M X J V S D
            $dia = date('N', strtotime($f)); // 1..7
            $labels[] = ['', 'L', 'M', 'X', 'J', 'V', 'S', 'D'][$dia];
            $horas[]  = isset($map[$f]) ? (float)$map[$f] : 0.0;
        }
        return ['labels' => $labels, 'horas' => $horas];
    }

    // Lista cursos matriculados del usuario con progreso agregado
    public function listarCursosUsuario(int $userId, ?string $categoria = null, ?string $q = null): array
    {
        $params = [$userId, $userId];
        $where  = "";
        if ($categoria) {
            $where .= " AND c.categoria = ?";
            $params[] = $categoria;
        }
        if ($q) {
            $where .= " AND c.titulo LIKE ?";
            $params[] = "%$q%";
        }

        $sql = "SELECT 
                c.id, c.titulo, c.slug, c.categoria, c.nivel, c.portada,
                COUNT(DISTINCT l.id) AS total_lecciones,
                COALESCE(SUM(CASE WHEN lu.completada=1 THEN 1 ELSE 0 END),0) AS comp,
                ROUND( COALESCE(SUM(CASE WHEN lu.completada=1 THEN 1 ELSE 0 END),0) / NULLIF(COUNT(DISTINCT l.id),0) * 100 ) AS pct,
                MAX(lu.actualizado_at) AS last_at
            FROM cursos c
            JOIN matriculas m ON m.curso_id = c.id AND m.usuario_id = ?
            LEFT JOIN lecciones l ON l.curso_id = c.id
            LEFT JOIN lecciones_usuarios lu ON lu.leccion_id = l.id AND lu.usuario_id = ?
            WHERE 1=1 $where
            GROUP BY c.id
            ORDER BY c.categoria, c.titulo";
        return $this->select($sql, $params);
    }
    /* === Cursos del usuario con progreso por curso === */
    public function getCursosUsuario(int $userId): array
    {
        // Trae todos los cursos del usuario
        $cursos = $this->select("
          SELECT c.id, c.titulo
          FROM cursos c
          INNER JOIN matriculas m ON m.curso_id = c.id
          WHERE m.usuario_id = ?
          ORDER BY c.titulo ASC", [$userId]);

        // Para cada curso: total lecciones, completadas, último acceso (por lección)
        foreach ($cursos as &$c) {
            $tot = $this->select_one("SELECT COUNT(*) t FROM lecciones WHERE curso_id = ?", [$c['id']]);
            $comp = $this->select_one("
                SELECT COUNT(*) c
                FROM lecciones_usuarios lu
                INNER JOIN lecciones l ON l.id = lu.leccion_id
                WHERE lu.usuario_id = ? AND lu.completada=1 AND l.curso_id = ?", [$userId, $c['id']]);
            $last = $this->select_one("
                SELECT MAX(lu.updated_at) u
                FROM lecciones_usuarios lu
                INNER JOIN lecciones l ON l.id = lu.leccion_id
                WHERE lu.usuario_id = ? AND l.curso_id = ?", [$userId, $c['id']]);

            $lt = (int)($tot['t'] ?? 0);
            $lc = (int)($comp['c'] ?? 0);
            $c['lecciones_tot'] = $lt;
            $c['lecciones_comp'] = $lc;
            $c['progreso']      = $lt > 0 ? round(($lc / $lt) * 100) : 0;
            $c['ultimo_acceso'] = $last['u'] ?? null;
        }
        unset($c);
        return $cursos;
    }

    // Primera lección del curso (fallback)
    public function getPrimeraLeccion(int $cursoId): ?array
    {
        return $this->select_one("SELECT id, titulo FROM lecciones WHERE curso_id=? ORDER BY id ASC LIMIT 1", [$cursoId]);
    }

    // Siguiente lección pendiente para el usuario; si todo completado, primera
    public function getSiguienteLeccion(int $userId, int $cursoId): ?array
    {
        $pend = $this->select_one("
        SELECT l.id, l.titulo
        FROM lecciones l
        LEFT JOIN lecciones_usuarios lu
          ON lu.leccion_id=l.id AND lu.usuario_id=?
        WHERE l.curso_id=? AND COALESCE(lu.completada,0)=0
        ORDER BY l.id ASC
        LIMIT 1", [$userId, $cursoId]);
        if ($pend) return $pend;
        return $this->getPrimeraLeccion($cursoId);
    }


    // (por si tu controlador los usa también)
    public function getCursoById(int $id): ?array
    {
        return $this->select_one("SELECT * FROM cursos WHERE id = ?", [$id]);
    }
    public function getLeccionById(int $id): ?array
    {
        return $this->select_one("SELECT * FROM lecciones WHERE id = ?", [$id]);
    }
    public function resumenProgresoCurso(int $cursoId, int $userId): array
    {
        $tot  = $this->select_one("SELECT COUNT(*) t FROM lecciones WHERE curso_id=?", [$cursoId])['t'] ?? 0;
        $comp = $this->select_one("
        SELECT COUNT(*) c FROM lecciones_usuarios 
        WHERE usuario_id=? AND leccion_id IN (SELECT id FROM lecciones WHERE curso_id=?) 
          AND completada=1", [$userId, $cursoId])['c'] ?? 0;
        $pct = $tot > 0 ? round($comp / $tot * 100) : 0;
        return ['tot' => (int)$tot, 'comp' => (int)$comp, 'pct' => (int)$pct];
    }


    public function obtenerProgresos(int $usuarioId): array
    {
        $sql = "SELECT 
                    p.curso_id,
                    c.titulo,
                    c.slug,
                    c.portada,
                    c.nivel,
                    p.lecciones_completadas,
                    p.ultimo_acceso,
                    p.horas_estudio
                FROM progreso_usuario p
                JOIN cursos c ON c.id = p.curso_id
                WHERE p.usuario_id = ?";

        return $this->select($sql, [$usuarioId]);
    }
    public function obtenerTotalLecciones()
    {
        $sql = "SELECT COUNT(*) as total FROM lecciones WHERE publicado = 1";
        return $this->select_one($sql);
    }

    public function obtenerLeccionesCompletadas(int $usuarioId)
    {
        $sql = "SELECT COUNT(*) as total FROM lecciones_usuarios WHERE user_id = ?";
        return $this->select_one($sql, [$usuarioId]);
    }

    public function obtenerTiempoEstudioSemanal(int $usuarioId)
    {
        $sql = "SELECT DAYOFWEEK(fecha) AS dia, SUM(minutos) AS total 
                FROM tiempo_estudio 
                WHERE user_id = ? AND YEARWEEK(fecha, 1) = YEARWEEK(CURDATE(), 1)
                GROUP BY dia";
        return $this->select($sql, [$usuarioId]);
    }


    public function obtenerCursosRecientes(int $usuarioId)
    {
        $sql = "SELECT c.id, c.titulo, p.ultimo_acceso
            FROM progreso_usuario p
            JOIN cursos c ON c.id = p.curso_id
            WHERE p.usuario_id = ?
            ORDER BY p.ultimo_acceso DESC
            LIMIT 3";
        return $this->select($sql, [$usuarioId]);
    }
    public function obtenerResumenDashboard($usuario_id)
    {
        // Cursos completados (todos los módulos terminados)
        $sql1 = "SELECT COUNT(*) as total
             FROM progreso_usuario pu
             JOIN lecciones l ON l.curso_id = pu.curso_id
             WHERE pu.usuario_id = ?
             AND pu.lecciones_completadas >= (
               SELECT COUNT(*) FROM lecciones WHERE curso_id = pu.curso_id
             )";
        $completados = $this->select_one($sql1, [$usuario_id])['total'];

        // Horas totales (desde sesiones_estudio)
        $sql2 = "SELECT ROUND(SUM(minutos)/60, 1) as horas FROM sesiones_estudio WHERE usuario_id = ?";
        $horas = $this->select_one($sql2, [$usuario_id])['horas'] ?? 0;

        // Distribución de lecciones completadas por categoría
        $sql3 = "SELECT c.categoria, COUNT(lu.id) AS lecciones_vistas
             FROM lecciones_usuarios lu
             JOIN lecciones l ON l.id = lu.leccion_id
             JOIN cursos c ON c.id = l.curso_id
             WHERE lu.usuario_id = ? AND lu.completada = 1
             GROUP BY c.categoria";
        $distribucion = $this->select($sql3, [$usuario_id]);

        return [
            'cursos_completados' => $completados,
            'horas_dedicadas' => $horas,
            'distribucion' => $distribucion
        ];
    }
    public function obtenerUltimasLeccionesVistas(int $usuario_id, int $limite = 6): array
    {
        // Usamos updated_at de lecciones_usuario para saber la última interacción
        $sql = "SELECT 
                lu.id            AS id_registro,
                lu.actualizado_at    AS visto_en,
                lu.completada,
                l.id             AS leccion_id,
                l.titulo         AS leccion_titulo,
                l.video_url,
                c.id             AS curso_id,
                c.titulo         AS curso_titulo,
                c.categoria
            FROM lecciones_usuarios lu
            JOIN lecciones l ON l.id = lu.leccion_id
            JOIN cursos c    ON c.id = l.curso_id
            WHERE lu.usuario_id = ?
            ORDER BY lu.updated_at DESC
            LIMIT {$limite}";
        return $this->select($sql, [$usuario_id]);
    }
    public function obtenerModelosRecientes(int $usuario_id, int $limite = 6): array
    {
        $sql = "SELECT id, titulo, descripcion, preview_url, archivo_url, creado_en
            FROM modelos_3d
            WHERE usuario_id = ?
            ORDER BY creado_en DESC
            LIMIT {$limite}";
        return $this->select($sql, [$usuario_id]);
    }
    // Últimas noticias por categorías (opcional) y límite
    public function obtenerUltimasNoticias(array $categorias = [], int $limite = 6): array
    {
        // Asumo tabla: posts(id, titulo, slug, categoria, extracto, portada, publicado, creado_at)
        // Ajusta nombres si difieren en tu BD.

        $where = "publicado = 1";
        $params = [];

        if (!empty($categorias)) {
            // Construir IN seguro
            $placeholders = implode(',', array_fill(0, count($categorias), '?'));
            $where .= " AND categoria IN ($placeholders)";
            $params = array_merge($params, $categorias);
        }

        $sql = "SELECT id, titulo, slug, categoria, extracto, portada, creado_at
            FROM posts
            WHERE $where
            ORDER BY creado_at DESC
            LIMIT {$limite}";

        return $this->select($sql, $params);
    }
    public function obtenerNoticiasAjax(?string $categoria, int $limite, int $usuario_id): array
    {
        $params = [];
        $where  = "p.publicado = 1";

        if (!empty($categoria) && strtolower($categoria) !== 'todas') {
            $where .= " AND p.categoria = ?";
            $params[] = $categoria;
        }

        $sql = "SELECT 
              p.id, p.titulo, p.slug, p.categoria, p.extracto, p.portada, p.creado_at,
              CASE WHEN pl.post_id IS NULL THEN 0 ELSE 1 END AS leido
            FROM posts p
            LEFT JOIN posts_leidos pl 
              ON pl.post_id = p.id AND pl.usuario_id = ?
            WHERE $where
            ORDER BY p.creado_at DESC
            LIMIT {$limite}";
        array_unshift($params, $usuario_id); // usuario primero (para el LEFT JOIN)

        return $this->select($sql, $params);
    }
    public function marcarNoticiaLeida(int $usuario_id, int $post_id): bool
    {
        $sql = "INSERT IGNORE INTO posts_leidos (usuario_id, post_id) VALUES (?, ?)";
        return (bool)$this->update($sql, [$usuario_id, $post_id]);
    }
    // Resumen de progreso por curso para un usuario
    public function obtenerProgresosUsuario(int $usuario_id, ?string $categoria = null): array
    {
        $params = [$usuario_id];
        $filtroCat = '';

        if (!empty($categoria) && strtolower($categoria) !== 'todas') {
            $filtroCat = " AND c.categoria = ? ";
            $params[] = $categoria;
        }

        $sql = "SELECT 
                c.id AS curso_id,
                c.titulo AS curso_titulo,
                c.categoria,
                c.nivel,
                pu.lecciones_completadas,
                (SELECT COUNT(*) FROM lecciones l WHERE l.curso_id = c.id) AS total_lecciones,
                pu.ultimo_acceso,
                pu.horas_estudio
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            WHERE pu.usuario_id = ? {$filtroCat}
            ORDER BY c.titulo ASC";
        $rows = $this->select($sql, $params);

        foreach ($rows as &$r) {
            $total = max(1, (int)$r['total_lecciones']);
            $r['porcentaje'] = (int)round(($r['lecciones_completadas'] / $total) * 100);
        }
        return $rows;
    }

    // Resumen por áreas (para gráfico)
    public function obtenerResumenAreasProgreso(int $usuario_id): array
    {
        $sql = "SELECT c.categoria, 
                   SUM(pu.lecciones_completadas) AS lecciones,
                   SUM(pu.horas_estudio) AS horas
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            WHERE pu.usuario_id = ?
            GROUP BY c.categoria
            ORDER BY c.categoria";
        return $this->select($sql, [$usuario_id]);
    }


    public function obtenerRachaEstudio(int $usuario_id): int
    {
        $sql = "SELECT fecha 
                FROM sesiones_estudio 
                WHERE usuario_id = ? 
                ORDER BY fecha DESC";
        $rows = $this->select($sql, [$usuario_id]);

        $racha = 0;
        $ayer = new DateTime('today');

        foreach ($rows as $r) {
            $fecha = new DateTime($r['fecha']);
            if ($fecha->format('Y-m-d') === $ayer->format('Y-m-d')) {
                $racha++;
                $ayer->modify('-1 day');
            } elseif ($fecha < $ayer) {
                break;
            }
        }
        return $racha;
    }

    /**
     * 📌 Obtener minutos de estudio por día (últimos 7 días)
     */
    public function obtenerEstudioSemanal(int $usuario_id): array
    {
        $sql = "SELECT fecha, SUM(minutos) AS total 
                FROM sesiones_estudio 
                WHERE usuario_id = ? 
                GROUP BY fecha 
                ORDER BY fecha DESC 
                LIMIT 7";
        $rows = $this->select($sql, [$usuario_id]);

        // Normalizar: devolver siempre los últimos 7 días con 0 si no hay datos
        $data = [];
        for ($i = 6; $i >= 0; $i--) {
            $dia = (new DateTime())->modify("-$i day")->format('Y-m-d');
            $match = array_filter($rows, fn($r) => $r['fecha'] === $dia);
            $data[] = [
                'fecha' => $dia,
                'minutos' => $match ? (int)array_values($match)[0]['total'] : 0
            ];
        }
        return $data;
    }

    /**
     * 📌 Cursos con más progreso (TOP N)
     */
    public function obtenerTopProgresoCursos(int $usuario_id, int $limite = 5): array
    {
        // Limitar y sanear el límite
        $limite = max(1, min(50, (int)$limite));

        // Versión optimizada: precalculamos total_lecciones una sola vez
        $sql = "SELECT 
                c.id, c.titulo, c.categoria, c.nivel,
                pu.lecciones_completadas,
                tl.total_lecciones
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            JOIN (
                SELECT curso_id, COUNT(*) AS total_lecciones
                FROM lecciones
                GROUP BY curso_id
            ) tl ON tl.curso_id = c.id
            WHERE pu.usuario_id = ?
            ORDER BY (pu.lecciones_completadas / NULLIF(tl.total_lecciones, 0)) DESC
            LIMIT $limite"; // 👈 inyectamos entero ya validado

        $rows = $this->select($sql, [$usuario_id]);

        foreach ($rows as &$r) {
            $tot = max(1, (int)$r['total_lecciones']);
            $r['porcentaje'] = (int)round(($r['lecciones_completadas'] / $tot) * 100);
        }
        return $rows;
    }
    // Total de cursos con progreso (para paginación)
    public function contarProgresosUsuario(int $usuario_id, ?string $categoria = null): int
    {
        $params = [$usuario_id];
        $filtroCat = '';

        if (!empty($categoria) && strtolower($categoria) !== 'todas') {
            $filtroCat = " AND c.categoria = ? ";
            $params[] = $categoria;
        }

        $sql = "SELECT COUNT(*) AS total
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            WHERE pu.usuario_id = ? {$filtroCat}";
        $row = $this->select_one($sql, $params);
        return (int)($row['total'] ?? 0);
    }

    // Lista paginada + ordenada
    public function obtenerProgresosUsuarioPaginado(
        int $usuario_id,
        ?string $categoria = null,
        string $ordenCampo = 'curso',
        string $ordenDir = 'asc',
        int $pagina = 1,
        int $porPagina = 10
    ): array {
        $params = [$usuario_id];
        $filtroCat = '';

        if (!empty($categoria) && strtolower($categoria) !== 'todas') {
            $filtroCat = " AND c.categoria = ? ";
            $params[] = $categoria;
        }

        // Campos permitidos para ordenar
        $mapOrden = [
            'curso'     => 'c.titulo',
            'porcentaje' => '(pu.lecciones_completadas / NULLIF(tl.total_lecciones,0))',
            'horas'     => 'pu.horas_estudio',
            'ultimo'    => 'pu.ultimo_acceso',
            'categoria' => 'c.categoria',
            'nivel'     => 'c.nivel'
        ];
        $col = $mapOrden[strtolower($ordenCampo)] ?? 'c.titulo';
        $dir = strtolower($ordenDir) === 'desc' ? 'DESC' : 'ASC';

        // Saneamos límites
        $porPagina = max(5, min(50, (int)$porPagina));
        $pagina    = max(1, (int)$pagina);
        $offset    = ($pagina - 1) * $porPagina;

        // Precalcular total de lecciones por curso una sola vez
        $sql = "SELECT 
                c.id AS curso_id,
                c.titulo AS curso_titulo,
                c.categoria,
                c.nivel,
                pu.lecciones_completadas,
                tl.total_lecciones,
                pu.ultimo_acceso,
                pu.horas_estudio
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            JOIN (
                SELECT curso_id, COUNT(*) AS total_lecciones
                FROM lecciones
                GROUP BY curso_id
            ) tl ON tl.curso_id = c.id
            WHERE pu.usuario_id = ? {$filtroCat}
            ORDER BY {$col} {$dir}
            LIMIT {$porPagina} OFFSET {$offset}"; // inyectados como enteros

        $rows = $this->select($sql, $params);

        foreach ($rows as &$r) {
            $total = max(1, (int)$r['total_lecciones']);
            $r['porcentaje'] = (int)round(($r['lecciones_completadas'] / $total) * 100);
        }
        return $rows;
    }
    public function obtenerPrimeraLeccionPendiente(int $usuario_id, int $curso_id): ?array
    {
        // Busca 1ª lección del curso no completada por el usuario
        $sql = "SELECT l.id, l.titulo, l.video_url
            FROM lecciones l
            LEFT JOIN lecciones_usuarios lu
              ON lu.leccion_id = l.id AND lu.usuario_id = ?
            WHERE l.curso_id = ?
              AND COALESCE(lu.completada, 0) = 0
            ORDER BY l.id ASC
            LIMIT 1";
        $row = $this->select_one($sql, [$usuario_id, $curso_id]);
        return $row ?: null;
    }
    public function obtenerDetalleProgresoCurso(int $usuario_id, int $curso_id): array
    {
        $sqlCurso = "SELECT c.id, c.titulo, c.categoria, c.nivel
                 FROM cursos c WHERE c.id = ?";
        $curso = $this->select_one($sqlCurso, [$curso_id]) ?? [];

        $sqlProg = "SELECT pu.lecciones_completadas, pu.ultimo_acceso, pu.horas_estudio
                FROM progreso_usuario pu
                WHERE pu.usuario_id = ? AND pu.curso_id = ?";
        $prog = $this->select_one($sqlProg, [$usuario_id, $curso_id]) ?? [
            'lecciones_completadas' => 0,
            'ultimo_acceso' => null,
            'horas_estudio' => 0
        ];

        $sqlTot = "SELECT COUNT(*) AS total FROM lecciones WHERE curso_id = ?";
        $total = (int)($this->select_one($sqlTot, [$curso_id])['total'] ?? 0);

        $sqlLecciones = "SELECT l.id, l.titulo,
                            COALESCE(lu.completada,0) AS completada,
                            lu.updated_at AS actualizado
                     FROM lecciones l
                     LEFT JOIN lecciones_usuarios lu
                       ON lu.leccion_id = l.id AND lu.usuario_id = ?
                     WHERE l.curso_id = ?
                     ORDER BY l.id ASC";
        $lecciones = $this->select($sqlLecciones, [$usuario_id, $curso_id]);

        $pendiente = $this->obtenerPrimeraLeccionPendiente($usuario_id, $curso_id);
        $porcentaje = $total > 0 ? (int)round(($prog['lecciones_completadas'] / $total) * 100) : 0;

        return [
            'curso'      => $curso,
            'progreso'   => $prog + ['porcentaje' => $porcentaje, 'total_lecciones' => $total],
            'lecciones'  => $lecciones,
            'continuar'  => $pendiente // ['id','titulo','video_url'] o null
        ];
    }
    public function obtenerProgresosUsuarioParaCSV(
        int $usuario_id,
        ?string $categoria = null,
        string $ordenCampo = 'curso',
        string $ordenDir = 'asc'
    ): array {
        // Reutiliza la misma lógica de ordenar que en obtenerProgresosUsuarioPaginado
        $params = [$usuario_id];
        $filtroCat = '';

        if (!empty($categoria) && strtolower($categoria) !== 'todas') {
            $filtroCat = " AND c.categoria = ? ";
            $params[] = $categoria;
        }

        $mapOrden = [
            'curso'     => 'c.titulo',
            'porcentaje' => '(pu.lecciones_completadas / NULLIF(tl.total_lecciones,0))',
            'horas'     => 'pu.horas_estudio',
            'ultimo'    => 'pu.ultimo_acceso',
            'categoria' => 'c.categoria',
            'nivel'     => 'c.nivel'
        ];
        $col = $mapOrden[strtolower($ordenCampo)] ?? 'c.titulo';
        $dir = strtolower($ordenDir) === 'desc' ? 'DESC' : 'ASC';

        $sql = "SELECT 
                c.id AS curso_id,
                c.titulo AS curso_titulo,
                c.categoria,
                c.nivel,
                pu.lecciones_completadas,
                tl.total_lecciones,
                pu.ultimo_acceso,
                pu.horas_estudio
            FROM progreso_usuario pu
            JOIN cursos c ON c.id = pu.curso_id
            JOIN (
                SELECT curso_id, COUNT(*) AS total_lecciones
                FROM lecciones
                GROUP BY curso_id
            ) tl ON tl.curso_id = c.id
            WHERE pu.usuario_id = ? {$filtroCat}
            ORDER BY {$col} {$dir}";
        $rows = $this->select($sql, $params);

        foreach ($rows as &$r) {
            $total = max(1, (int)$r['total_lecciones']);
            $r['porcentaje'] = (int)round(($r['lecciones_completadas'] / $total) * 100);
        }
        return $rows;
    }
    // Información completa de una lección + curso + estado del usuario
    public function obtenerLeccionDetalle(int $usuario_id, int $leccion_id): ?array
    {
        $sql = "SELECT 
              l.id            AS leccion_id,
              l.titulo        AS leccion_titulo,
              l.video_url,
              l.descripcion,
              c.id            AS curso_id,
              c.titulo        AS curso_titulo,
              c.categoria,
              c.nivel,
              COALESCE(lu.completada,0) AS completada,
              lu.updated_at   AS visto_en
            FROM lecciones l
            JOIN cursos c ON c.id = l.curso_id
            LEFT JOIN lecciones_usuarios slu
              ON lu.leccion_id = l.id AND lu.usuario_id = ?
            WHERE l.id = ?";
        $row = $this->select_one($sql, [$usuario_id, $leccion_id]);
        return $row ?: null;
    }

    // Lección anterior y siguiente dentro del curso
    public function obtenerLeccionVecinas(int $curso_id, int $leccion_id): array
    {
        // anterior
        $sqlPrev = "SELECT id, titulo FROM lecciones 
                WHERE curso_id = ? AND id < ?
                ORDER BY id DESC
                LIMIT 1";
        $prev = $this->select_one($sqlPrev, [$curso_id, $leccion_id]) ?: null;

        // siguiente
        $sqlNext = "SELECT id, titulo FROM lecciones 
                WHERE curso_id = ? AND id > ?
                ORDER BY id ASC
                LIMIT 1";
        $next = $this->select_one($sqlNext, [$curso_id, $leccion_id]) ?: null;

        return ['prev' => $prev, 'next' => $next];
    }

    // Garantiza fila en lecciones_usuario y actualiza "visto_en"
    public function tocarLeccionUsuario(int $usuario_id, int $leccion_id): bool
    {
        $sql = "INSERT INTO lecciones_usuarios (usuario_id, leccion_id, completada, updated_at)
            VALUES (?, ?, 0, NOW())
            ON DUPLICATE KEY UPDATE updated_at = NOW()";
        return (bool)$this->update($sql, [$usuario_id, $leccion_id]);
    }

    // Marcar completada / desmarcar y refrescar progreso_usuario
    public function setLeccionCompletada(int $usuario_id, int $leccion_id, bool $estado): bool
    {
        // upsert leccion
        $sql = "INSERT INTO lecciones_usuarios (usuario_id, leccion_id, completada, updated_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE completada = VALUES(completada), updated_at = NOW()";
        $ok = $this->update($sql, [$usuario_id, $leccion_id, $estado ? 1 : 0]);
        if (!$ok) return false;

        // curso al que pertenece
        $curso_id = $this->select_one("SELECT curso_id FROM lecciones WHERE id = ?", [$leccion_id])['curso_id'] ?? null;
        if (!$curso_id) return true;

        // recálculo completadas
        $sqlC = "SELECT COUNT(*) AS completadas
             FROM lecciones_usuarios 
             WHERE usuario_id=? AND completada=1 
               AND leccion_id IN (SELECT id FROM lecciones WHERE curso_id=?)";
        $completadas = (int)($this->select_one($sqlC, [$usuario_id, $curso_id])['completadas'] ?? 0);

        // actualiza progreso
        $sqlU = "UPDATE progreso_usuario 
             SET lecciones_completadas=?, ultimo_acceso=NOW()
             WHERE usuario_id=? AND curso_id=?";
        $this->update($sqlU, [$completadas, $usuario_id, $curso_id]);

        return true;
    }
    public function obtenerLogrosUsuario(int $usuario_id): array
    {
        // Horas totales
        $rowHoras = $this->select_one("SELECT SUM(pu.horas_estudio) AS horas FROM progreso_usuario pu WHERE pu.usuario_id = ?", [$usuario_id]);
        $horas = (float)($rowHoras['horas'] ?? 0);

        // Cursos con >= 50% y cursos completados (100%)
        $sqlPct = "SELECT pu.curso_id, pu.lecciones_completadas, 
                      (SELECT COUNT(*) FROM lecciones WHERE curso_id = pu.curso_id) AS total
               FROM progreso_usuario pu WHERE pu.usuario_id = ?";
        $rows = $this->select($sqlPct, [$usuario_id]);

        $cursos50 = 0;
        $cursos100 = 0;
        $totalLecciones = 0;
        $totalCompletadas = 0;
        foreach ($rows as $r) {
            $tot = max(1, (int)$r['total']);
            $pct = ($r['lecciones_completadas'] / $tot) * 100;
            if ($pct >= 50) $cursos50++;
            if ($pct >= 100) $cursos100++;
            $totalLecciones += $tot;
            $totalCompletadas += (int)$r['lecciones_completadas'];
        }
        $pctGlobal = $totalLecciones > 0 ? round(($totalCompletadas / $totalLecciones) * 100) : 0;

        // Racha (si ya la tienes implementada)
        $racha = 0;
        if (method_exists($this, 'obtenerRachaEstudio')) {
            $racha = (int)$this->obtenerRachaEstudio($usuario_id);
        } else {
            // fallback si no existe
            $rowR = $this->select_one("SELECT COUNT(DISTINCT fecha) AS dias FROM sesiones_estudio WHERE usuario_id=? AND fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", [$usuario_id]);
            $racha = (int)($rowR['dias'] ?? 0);
        }

        // Reglas de logros
        $logros = [];
        if ($horas >= 10)  $logros[] = ['clave' => 'horas10',  'titulo' => 'Rodando',        'desc' => '10+ horas de estudio',          'icon' => 'bi-alarm'];
        if ($horas >= 50)  $logros[] = ['clave' => 'horas50',  'titulo' => 'Maratón',        'desc' => '50+ horas de estudio',          'icon' => 'bi-lightning-charge'];
        if ($cursos50 >= 3) $logros[] = ['clave' => '50en3',    'titulo' => 'Mitad de camino', 'desc' => '50% en 3 cursos',                'icon' => 'bi-flag'];
        if ($cursos100 >= 1) $logros[] = ['clave' => 'completo1', 'titulo' => '¡Primer fin!',   'desc' => 'Completaste un curso',           'icon' => 'bi-trophy'];
        if ($cursos100 >= 5) $logros[] = ['clave' => 'completo5', 'titulo' => 'Coleccionista',  'desc' => 'Completaste 5 cursos',           'icon' => 'bi-award'];
        if ($racha >= 7)   $logros[] = ['clave' => 'racha7',   'titulo' => 'Constancia',     'desc' => '7 días seguidos estudiando',     'icon' => 'bi-fire'];

        return [
            'horas_totales'   => $horas,
            'cursos_50'       => $cursos50,
            'cursos_100'      => $cursos100,
            'porcentaje_global' => $pctGlobal,
            'racha'           => $racha,
            'items'           => $logros
        ];
    }
    public function obtenerPerfil(int $usuario_id): array
    {
        $u = $this->select_one("SELECT id,nombre,apellido,nombre_usuario,email,foto,bio,rol_principal,experiencia_anios,disponibilidad FROM Users WHERE id=?", [$usuario_id]) ?? [];
        $p = $this->select_one("SELECT * FROM user_preferences WHERE usuario_id=?", [$usuario_id]) ?? [];
        $n = $this->select_one("SELECT * FROM user_notifications WHERE usuario_id=?", [$usuario_id]) ?? [];
        $links = $this->select("SELECT tipo,url FROM user_links WHERE usuario_id=?", [$usuario_id]) ?? [];
        $skills = $this->select("SELECT s.nombre FROM user_skills us JOIN skills s ON s.id=us.skill_id WHERE us.usuario_id=?", [$usuario_id]) ?? [];
        return compact('u', 'p', 'n', 'links', 'skills');
    }

    public function actualizarPerfilBasico(int $usuario_id, array $d): bool
    {
        $sql = "UPDATE Users SET nombre=?, apellido=?, bio=?, rol_principal=?, experiencia_anios=?, disponibilidad=? WHERE id=?";
        return $this->update($sql, [
            $d['nombre'],
            $d['apellido'],
            $d['bio'],
            $d['rol_principal'],
            (int)$d['experiencia_anios'],
            $d['disponibilidad'],
            $usuario_id
        ]);
    }

    public function upsertPreferencias(int $usuario_id, array $p): bool
    {
        $sql = "INSERT INTO user_preferences (usuario_id,idioma,zona_horaria,formato_fecha,tema,inicio_panel)
          VALUES (?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE idioma=VALUES(idioma), zona_horaria=VALUES(zona_horaria),
          formato_fecha=VALUES(formato_fecha), tema=VALUES(tema), inicio_panel=VALUES(inicio_panel)";
        return $this->update($sql, [$usuario_id, $p['idioma'], $p['zona_horaria'], $p['formato_fecha'], $p['tema'], $p['inicio_panel']]);
    }

    public function upsertNotificaciones(int $usuario_id, array $n): bool
    {
        $sql = "INSERT INTO user_notifications (usuario_id,correo_respuestas,correo_nuevas_lecciones,correo_noticias_web,correo_noticias_unity,correo_noticias_blender,avisos_racha)
          VALUES (?,?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE correo_respuestas=VALUES(correo_respuestas), correo_nuevas_lecciones=VALUES(correo_nuevas_lecciones),
          correo_noticias_web=VALUES(correo_noticias_web), correo_noticias_unity=VALUES(correo_noticias_unity),
          correo_noticias_blender=VALUES(correo_noticias_blender), avisos_racha=VALUES(avisos_racha)";
        return $this->update($sql, [
            $usuario_id,
            (int)$n['correo_respuestas'],
            (int)$n['correo_nuevas_lecciones'],
            (int)$n['correo_noticias_web'],
            (int)$n['correo_noticias_unity'],
            (int)$n['correo_noticias_blender'],
            (int)$n['avisos_racha']
        ]);
    }

    public function upsertLink(int $usuario_id, string $tipo, string $url): bool
    {
        $sql = "INSERT INTO user_links (usuario_id,tipo,url) VALUES (?,?,?)
          ON DUPLICATE KEY UPDATE url=VALUES(url)";
        return $this->update($sql, [$usuario_id, $tipo, $url]);
    }

    public function guardarSkills(int $usuario_id, array $nombresSkills): bool
    {
        // asegurar IDs en skills
        foreach ($nombresSkills as $s) {
            $s = trim($s);
            if (!$s) continue;
            $this->update("INSERT IGNORE INTO skills (nombre) VALUES (?)", [$s]);
            $row = $this->select_one("SELECT id FROM skills WHERE nombre=?", [$s]);
            if ($row) $this->update("INSERT IGNORE INTO user_skills (usuario_id, skill_id) VALUES (?,?)", [$usuario_id, (int)$row['id']]);
        }
        return true;
    }

    public function cambiarPassword(int $usuario_id, string $actual, string $nueva): array
    {
        $row = $this->select_one("SELECT password FROM Users WHERE id=?", [$usuario_id]);
        if (!$row || !password_verify($actual, $row['password'])) {
            return ['ok' => false, 'msg' => 'La contraseña actual no es correcta.'];
        }
        $hash = password_hash($nueva, PASSWORD_DEFAULT);
        $this->update("UPDATE Users SET password=? WHERE id=?", [$hash, $usuario_id]);
        return ['ok' => true];
    }
    // Guarda un registro al iniciar sesión
    public function registrarSesionUsuario(int $usuario_id, string $user_agent, string $ip): bool
    {
        $sql = "INSERT INTO user_sessions (usuario_id, user_agent, ip) VALUES (?, ?, ?)";
        return (bool)$this->update($sql, [$usuario_id, mb_substr($user_agent, 0, 255), $ip]);
    }

    // Últimos N accesos (logins) del usuario
    public function obtenerSesionesUsuario(int $usuario_id, int $limite = 10): array
    {
        $limite = max(1, (int)$limite); // primero casteamos

        $sql = "SELECT id, user_agent, ip, creado_en, ultimo_uso, valido
            FROM user_sessions
            WHERE usuario_id = ?
            ORDER BY creado_en DESC
            LIMIT $limite";  // se inyecta directo (ya validado como int)

        return $this->select($sql, [$usuario_id]);
    }
    /* ====== MENSAJES ====== */

    public function contarMensajesNoLeidos(int $usuario_id): int
    {
        $sql = "
    SELECT COUNT(*) AS c
    FROM mensajes m
    WHERE m.remitente_id <> ?
      AND EXISTS (
        SELECT 1
        FROM mensajes_hilos_part p
        WHERE p.hilo_id = m.hilo_id AND p.usuario_id = ?
      )
      AND (
        NOT EXISTS (
          SELECT 1 FROM mensajes_lecturas L
          WHERE L.hilo_id = m.hilo_id AND L.usuario_id = ?
        )
        OR m.creado_en > (
          SELECT L2.ultimo_leido_en FROM mensajes_lecturas L2
          WHERE L2.hilo_id = m.hilo_id AND L2.usuario_id = ?
        )
      )";
        $r = $this->select_one($sql, [$usuario_id, $usuario_id, $usuario_id, $usuario_id]);
        return (int)($r['c'] ?? 0);
    }


    public function listarMensajesRecientes(int $usuario_id, int $limite = 6): array
    {
        $limite = max(1, (int)$limite);
        $sql = "SELECT h.id AS hilo_id, h.asunto,
                 (SELECT cuerpo FROM mensajes WHERE hilo_id=h.id ORDER BY creado_en DESC LIMIT 1) AS ultimo_cuerpo,
                 (SELECT creado_en FROM mensajes WHERE hilo_id=h.id ORDER BY creado_en DESC LIMIT 1) AS ultimo_en,
                 EXISTS(
                   SELECT 1 FROM mensajes m
                   LEFT JOIN mensajes_lecturas L ON L.hilo_id=m.hilo_id AND L.usuario_id=?
                   WHERE m.hilo_id=h.id
                     AND m.remitente_id <> ?
                     AND (L.ultimo_leido_en IS NULL OR m.creado_en > L.ultimo_leido_en)
                 ) AS tiene_no_leidos
          FROM mensajes_hilos h
          JOIN mensajes_hilos_part p ON p.hilo_id=h.id AND p.usuario_id=?
          ORDER BY ultimo_en DESC
          LIMIT $limite";
        return $this->select($sql, [$usuario_id, $usuario_id, $usuario_id]);
    }

    public function marcarHilosLeidos(int $usuario_id, array $hilo_ids): bool
    {
        foreach ($hilo_ids as $hid) {
            $hid = (int)$hid;
            if ($hid <= 0) continue;
            $this->update(
                "INSERT INTO mensajes_lecturas (hilo_id, usuario_id, ultimo_leido_en)
       VALUES (?,?, NOW())
       ON DUPLICATE KEY UPDATE ultimo_leido_en=NOW()",
                [$hid, $usuario_id]
            );
        }
        return true;
    }

    /* ====== AVISOS ====== */

    public function contarAvisosNoLeidos(int $usuario_id): int
    {
        $r = $this->select_one("SELECT COUNT(*) AS c FROM notificaciones WHERE usuario_id=? AND leido=0", [$usuario_id]);
        return (int)($r['c'] ?? 0);
    }

    public function listarAvisosRecientes(int $usuario_id, int $limite = 6): array
    {
        $limite = max(1, (int)$limite);
        $sql = "SELECT id, tipo, titulo, resumen, url, leido, creado_en
          FROM notificaciones
          WHERE usuario_id=?
          ORDER BY creado_en DESC
          LIMIT $limite";
        return $this->select($sql, [$usuario_id]);
    }

    public function marcarAvisosLeidos(int $usuario_id, array $ids): bool
    {
        if (!$ids) return true;
        $ids = array_map('intval', $ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $params = $ids;
        array_unshift($params, $usuario_id);
        $sql = "UPDATE notificaciones SET leido=1 WHERE usuario_id=? AND id IN ($in)";
        return (bool)$this->update($sql, $params);
    }
    public function listarHilosUsuario(int $usuario_id, int $limite = 10, int $offset = 0): array
    {
        $limite  = max(1, (int)$limite);
        $offset  = max(0, (int)$offset);

        $sql = "SELECT h.id AS hilo_id, h.asunto,
                   (SELECT cuerpo FROM mensajes WHERE hilo_id=h.id ORDER BY creado_en DESC LIMIT 1) AS ultimo_cuerpo,
                   (SELECT creado_en FROM mensajes WHERE hilo_id=h.id ORDER BY creado_en DESC LIMIT 1) AS ultimo_en,
                   EXISTS(
                     SELECT 1 FROM mensajes m
                     LEFT JOIN mensajes_lecturas L ON L.hilo_id=m.hilo_id AND L.usuario_id=?
                     WHERE m.hilo_id=h.id
                       AND m.remitente_id <> ?
                       AND (L.ultimo_leido_en IS NULL OR m.creado_en > L.ultimo_leido_en)
                   ) AS tiene_no_leidos
            FROM mensajes_hilos h
            JOIN mensajes_hilos_part p ON p.hilo_id=h.id AND p.usuario_id=?
            ORDER BY ultimo_en DESC
            LIMIT $limite OFFSET $offset";

        return $this->select($sql, [$usuario_id, $usuario_id, $usuario_id]);
    }

    public function listarMensajesDeHilo(int $hilo_id, int $limite = 100): array
    {
        $limite = max(1, (int)$limite);
        $sql = "SELECT m.id, m.remitente_id, u.nombre_usuario, u.foto, m.cuerpo, m.creado_en
            FROM mensajes m
            JOIN Users u ON u.id = m.remitente_id
            WHERE m.hilo_id = ?
            ORDER BY m.creado_en ASC
            LIMIT $limite";
        return $this->select($sql, [$hilo_id]);
    }
    public function listarAdjuntosPorMensajes(array $ids): array
    {
        if (!$ids) return [];
        $ids = array_map('intval', $ids);
        $in  = implode(',', $ids);
        $sql = "SELECT mensaje_id, archivo, tipo, tamano
            FROM mensajes_adjuntos
            WHERE mensaje_id IN ($in)";
        return $this->select($sql);
    }
    public function listarParticipantesHilo(int $hilo_id): array
    {
        $sql = "SELECT u.id, u.nombre_usuario, u.nombre, u.apellido, u.foto
          FROM mensajes_hilos_part p
          JOIN Users u ON u.id = p.usuario_id
          WHERE p.hilo_id = ?";
        $rows = $this->select($sql, [$hilo_id]);
        foreach ($rows as &$r) {
            $r['avatar'] = !empty($r['foto'])
                ? BASE_URL . 'Assets/imagen/users/' . $r['foto']
                : BASE_URL . 'Assets/imagen/usuario.png';
            unset($r['foto']);
        }
        return $rows;
    }
    

}
