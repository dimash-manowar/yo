<?php
class RespuestaModel extends Mysql {
    private string $tabla = 'respuestas';

    public function crear(int $preguntaId, ?int $adminId, string $html, ?string $rutaImagen): int {
        $sql = "INSERT INTO {$this->tabla} (pregunta_id, admin_id, contenido_html, imagen)
                VALUES (?, ?, ?, ?)";
        // Devuelve insert_id (tu clase Mysql debería hacerlo)
        return $this->insert($sql, [$preguntaId, $adminId, $html, $rutaImagen]);
    }

    public function listarPorPregunta(int $preguntaId): array {
        $sql = "SELECT id, admin_id, contenido_html, imagen, creado_at
                  FROM {$this->tabla}
                 WHERE pregunta_id=?
              ORDER BY creado_at ASC";
        return $this->select($sql, [$preguntaId]) ?: [];
    }
}