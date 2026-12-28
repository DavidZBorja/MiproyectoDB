<?php
/**
 * Configuración de Prospector TI.
 *
 * Las contraseñas NO van en este archivo: se leen de un archivo privado fuera de public_html,
 *   domains/boranos-py.com/prospector-data/config.local.php
 * que devuelve un arreglo con los valores que cambian (ver config.ejemplo.php).
 */
declare(strict_types=1);

$privado = dirname(__DIR__, 2) . '/prospector-data/config.local.php';

return array_replace([
    'bd_host'     => '127.0.0.1',
    'bd_nombre'   => '',
    'bd_usuario'  => '',
    'bd_clave'    => '',
    // Código que pide instalar.php para crear el primer usuario
    'codigo_instalacion' => '',
    // Clave con la que el sitio web entrega sus contactos (api/lead_web.php)
    'clave_web'   => '',
    // La API Key de Google se guarda desde el panel (Ajustes); aquí es opcional
    'google_api_key' => '',
    // Tope de búsquedas al mes en Google Places, para no generar cargos por accidente
    'places_limite_mes' => 900,
    'zona_horaria' => 'America/Mexico_City',
], is_file($privado) ? (array) require $privado : []);
