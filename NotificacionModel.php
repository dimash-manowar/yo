<?php
class NotificacionModelo extends Mysql {
    private string $tabla = 'notificaciones';

    public function contarNoLeidas(int $usuarioId): int {
        $sql = "SELECT COUNT(*) c FROM {$this->tabla} WHERE usuario_id=? AND leido=0";
        $fila = $this->select_one($sql, [$usuarioId]);
        return (int)($fila['c'] ?? 0);
    }

    public function listarRecientes(int $usuarioId, int $limite = 10): array {
        $limite = max(1, min(50, (int)$limite));
        $sql = "SELECT id, titulo, cuerpo, link, leido, creado_at
                FROM {$this->tabla}
                WHERE usuario_id=?
                ORDER BY creado_at DESC
                LIMIT {$limite}";
        return $this->select($sql, [$usuarioId]) ?: [];
    }

    public function marcarLeida(int $id, int $usuarioId): int {
        $sql = "UPDATE {$this->tabla} SET leido=1 WHERE id=? AND usuario_id=?";
        return $this->update($sql, [$id, $usuarioId]); // filas afectadas
    }

    public function marcarTodasLeidas(int $usuarioId): int {
        $sql = "UPDATE {$this->tabla} SET leido=1 WHERE usuario_id=? AND leido=0";
        return $this->update($sql, [$usuarioId]);
    }
    public function crear(int $usuarioId, string $titulo, ?string $cuerpo, ?string $link): int {
        $sql = "INSERT INTO {$this->tabla} (usuario_id, titulo, cuerpo, link, leido)
                VALUES (?, ?, ?, ?, 0)";
        return $this->insert($sql, [$usuarioId, $titulo, $cuerpo, $link]); // devuelve insert_id
    }
}