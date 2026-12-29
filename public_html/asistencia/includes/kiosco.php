<?php
/** Kiosco activado en este dispositivo, según su cookie. */
declare(strict_types=1);

function kiosco_actual(): ?array
{
    $t = $_COOKIE['kiosco'] ?? '';
    if (!is_string($t) || strlen($t) !== 64) {
        return null;
    }
    return consulta('SELECT k.id, k.nombre, k.empresa_id, e.nombre AS empresa, e.razon_social, e.zona, e.codigo, e.color, e.logo FROM kioscos k JOIN empresas e ON e.id = k.empresa_id WHERE k.token_hash = ? AND k.activo = 1 AND e.activa = 1 AND e.kiosco = 1', [hash('sha256', $t)])->fetch() ?: null;
}
