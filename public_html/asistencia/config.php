<?php
/**
 * Configuración del control de asistencia.
 * Las contraseñas NO van aquí: se leen de un archivo privado fuera de public_html,
 *   domains/boranos-py.com/asistencia-data/config.local.php   (ver config.ejemplo.php)
 */
declare(strict_types=1);

$privado = getenv('ASISTENCIA_CONFIG') ?: dirname(__DIR__, 2) . '/asistencia-data/config.local.php';

return array_replace([
    'bd_host'    => '127.0.0.1',
    'bd_nombre'  => '',
    'bd_usuario' => '',
    'bd_clave'   => '',
    // Código que pide instalar.php para crear el primer usuario
    'codigo_instalacion' => '',
], is_file($privado) ? (array) require $privado : []);
