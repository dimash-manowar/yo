<?php
class QnaModel extends Mysql {
    public function listarParaAdmin(int $limit = 50): array {
        $limit = max(1, min($limit, 200));
        $sql = "
        SELECT p.id,
               p.contenido_html,
               p.imagen,
               p.estado,
               p.creado_at,
               u.nombre        AS nombre_usuario,
               u.foto,
               l.titulo        AS leccion_titulo
          FROM preguntas p
          JOIN users u   ON u.id = p.usuario_id
     LEFT JOIN lecciones l  ON l.id = p.leccion_id
      ORDER BY p.creado_at DESC
         LIMIT {$limit}";
        $rows = $this->select($sql);
        return is_array($rows) ? $rows : [];
    }

    public function notificaciones(int $limit = 6): array {
        $limit = max(1, min($limit, 20));
        $sql = "
        SELECT p.id,
               u.nombre  AS nombre_usuario,
               c.nombre  AS curso,
               l.titulo  AS leccion,
               DATE_FORMAT(p.creado_at, '%d/%m/%Y %H:%i') AS creado_at
          FROM preguntas p
          JOIN users u  ON u.id = p.usuario_id
     LEFT JOIN cursos c    ON c.id = p.curso_id
     LEFT JOIN lecciones l ON l.id = p.leccion_id
      WHERE p.estado IN ('abierta','respondida')
      ORDER BY p.creado_at DESC
         LIMIT {$limit}";
        $rows = $this->select($sql);
        return is_array($rows) ? $rows : [];
    }
    public function notificacionesMin(int $limit = 6): array
    {
        $limit = max(1, min($limit, 20));
        // Ajusta nombres de tabla/columnas si difieren en tu DB
        $sql = "
            SELECT p.id,
                   u.nombre AS nombre_usuario,
                   ''       AS curso,
                   ''       AS leccion,
                   DATE_FORMAT(p.creado_at, '%d/%m/%Y %H:%i') AS creado_at
              FROM preguntas p
              JOIN users u ON u.id = p.usuario_id
             WHERE p.estado IN ('abierta','respondida')
             ORDER BY p.creado_at DESC
             LIMIT {$limit}";
        $rows = $this->select($sql);   // usa tu wrapper Mysql
        return is_array($rows) ? $rows : [];
    }

    // ===== VERSIÓN EXTENDIDA (si tienes cursos/lecciones) =====
    public function notificacionesFull(int $limit = 6): array
    {
        $limit = max(1, min($limit, 20));
        $sql = "
            SELECT p.id,
                   u.nombre  AS nombre_usuario,
                   c.nombre  AS curso,
                   l.titulo  AS leccion,
                   DATE_FORMAT(p.creado_at, '%d/%m/%Y %H:%i') AS creado_at
              FROM preguntas p
              JOIN users u  ON u.id = p.usuario_id
         LEFT JOIN cursos c    ON c.id = p.curso_id
         LEFT JOIN lecciones l ON l.id = p.leccion_id
             WHERE p.estado IN ('abierta','respondida')
             ORDER BY p.creado_at DESC
             LIMIT {$limit}";
        $rows = $this->select($sql);
        return is_array($rows) ? $rows : [];
    }
}
