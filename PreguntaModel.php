<?php

declare(strict_types=1);

class PreguntaModel extends Mysql
{
    private string $tabla = 'qna_preguntas';

    /**
     * Devuelve una pregunta con datos del alumno, curso y lección.
     * Tablas/columnas esperadas:
     *   preguntas: id, usuario_id, curso_id, leccion_id, contenido_html, imagen, estado, creado_at
     *   usuarios : id, nombre, apellido|apellidos, nombre_usuario, foto
     *   cursos   : id, titulo
     *   lecciones: id, titulo
     * Ajusta los nombres si en tu BD difieren.
     */
    public function verPregunta(int $id): ?array
    {
        $sql = "SELECT
                    p.id,
                    p.usuario_id,
                    p.curso_id,
                    p.leccion_id,
                    p.contenido_html,
                    p.imagen,
                    p.estado,
                    p.creado_at,
                    u.nombre,
                    COALESCE(u.apellidos, u.apellido) AS apellidos,
                    u.nombre_usuario,
                    u.foto,
                    COALESCE(c.titulo, '') AS curso_titulo,
                    COALESCE(l.titulo, '') AS leccion_titulo
                FROM {$this->tabla} p
                LEFT JOIN users  u ON u.id = p.usuario_id
                LEFT JOIN cursos    c ON c.id = p.curso_id
                LEFT JOIN lecciones l ON l.id = p.leccion_id
                WHERE p.id = ?";
        $fila = $this->select_one($sql, [$id]);
        return $fila ?: null;
    }

    /**
     * Lista preguntas recientes (opcionalmente filtradas por estado).
     * $estado: 'abierta' | 'respondida' | 'cerrada' | null (todas)
     * $limite: 1..50
     */
    public function listar(?string $estado, int $limite = 12): array
    {
        $limite = max(1, min(50, (int)$limite));

        $params = [];
        $where  = '';
        if ($estado !== null && $estado !== '') {
            // fuerza valores válidos del ENUM para evitar sorpresas
            $estado = strtolower($estado);
            if (!in_array($estado, ['abierta', 'respondida', 'cerrada'], true)) {
                $estado = 'abierta';
            }
            $where = "WHERE p.estado = ?";
            $params[] = $estado;
        }

        $sql = "SELECT
                    p.id,
                    p.usuario_id,
                    p.curso_id,
                    p.leccion_id,
                    p.contenido_html,
                    p.imagen,
                    p.estado,
                    p.creado_at,
                    u.nombre,
                    COALESCE(u.apellidos, u.apellido) AS apellidos,
                    u.nombre_usuario,
                    u.foto,
                    COALESCE(c.titulo, '') AS curso_titulo,
                    COALESCE(l.titulo, '') AS leccion_titulo
                FROM {$this->tabla} p
                LEFT JOIN users  u ON u.id = p.usuario_id
                LEFT JOIN cursos    c ON c.id = p.curso_id
                LEFT JOIN lecciones l ON l.id = p.leccion_id
                $where
                ORDER BY p.creado_at DESC
                LIMIT {$limite}";
        return $this->select($sql, $params) ?: [];
    }

    /** Devuelve el ID del alumno dueño de la pregunta (o null si no existe). */
    public function obtenerUsuarioDePregunta(int $preguntaId): ?int
    {
        $row = $this->select_one("SELECT usuario_id FROM {$this->tabla} WHERE id = ?", [$preguntaId]);
        return isset($row['usuario_id']) ? (int)$row['usuario_id'] : null;
    }

    /** Cambia el estado de la pregunta (enum: abierta, respondida, cerrada). */
    public function marcarEstado(int $preguntaId, string $estado): int
    {
        $estado = strtolower($estado);
        if (!in_array($estado, ['abierta', 'respondida', 'cerrada'], true)) {
            $estado = 'abierta';
        }
        return $this->update("UPDATE {$this->tabla} SET estado = ? WHERE id = ?", [$estado, $preguntaId]);
    }

    /** Crea una nueva pregunta (lado alumno). */
    public function crearPregunta(int $usuarioId, int $cursoId, int $leccionId, string $html, ?string $imagen = null): int
    {
        $sql = "INSERT INTO {$this->tabla}
                (usuario_id, curso_id, leccion_id, contenido_html, imagen, estado)
                VALUES (?, ?, ?, ?, ?, 'abierta')";
        return $this->insert($sql, [$usuarioId, $cursoId, $leccionId, $html, $imagen]);
    }
    public function listarPorUsuario(int $usuarioId, ?string $estado, int $limite = 20): array
    {
        $limite = max(1, min(100, $limite));
        $params = [$usuarioId];
        $whereEstado = '';
        if ($estado !== null && $estado !== '') {
            $estado = strtolower($estado);
            if (!in_array($estado, ['abierta', 'respondida', 'cerrada'], true)) $estado = 'abierta';
            $whereEstado = " AND p.estado = ?";
            $params[] = $estado;
        }
        $sql = "SELECT p.id, p.curso_id, p.leccion_id, p.contenido_html, p.imagen, p.estado, p.creado_at,
                   COALESCE(c.titulo,'') AS curso_titulo, COALESCE(l.titulo,'') AS leccion_titulo
              FROM {$this->tabla} p
              LEFT JOIN cursos c ON c.id=p.curso_id
              LEFT JOIN lecciones l ON l.id=p.leccion_id
             WHERE p.usuario_id=? {$whereEstado}
          ORDER BY p.creado_at DESC
             LIMIT {$limite}";
        return $this->select($sql, $params) ?: [];
    }
}
