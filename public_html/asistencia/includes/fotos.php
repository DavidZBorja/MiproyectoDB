<?php
/** Fotos de las checadas. Se guardan fuera de public_html y solo se ven con permiso. */
declare(strict_types=1);

function carpeta_fotos(int $empresa, string $momento = ''): string
{
    $base = getenv('ASISTENCIA_FOTOS') ?: dirname(__DIR__, 3) . '/asistencia-data/fotos';
    return $base . '/' . $empresa . ($momento !== '' ? '/' . substr($momento, 0, 10) : '');
}

/** Convierte lo recibido en un JPG propio: descarta lo que no sea imagen y sus datos ocultos. */
function leer_foto(?array $archivo): ?string
{
    if (!$archivo || !is_int($archivo['error'] ?? null) || $archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 3_000_000) {
        return null;
    }
    $i = @getimagesize($archivo['tmp_name']);
    if (!$i || $i[2] !== IMAGETYPE_JPEG || min($i[0], $i[1]) < 120 || max($i[0], $i[1]) > 2000) {
        return null;
    }
    $img = @imagecreatefromjpeg($archivo['tmp_name']);
    if (!$img) {
        return null;
    }
    ob_start();
    imagejpeg($img, null, 70);
    return (string) ob_get_clean();
}

function guardar_foto(int $empresa, int $checada, string $momento, string $jpg): void
{
    $d = carpeta_fotos($empresa, $momento);
    if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) {
        throw new RuntimeException('No se pudo crear la carpeta de fotos');
    }
    if (file_put_contents("$d/$checada.jpg", $jpg) !== strlen($jpg)) {
        throw new RuntimeException('No se pudo guardar la foto');
    }
}

function ruta_foto(array $c): ?string
{
    $f = carpeta_fotos((int) $c['empresa_id'], $c['momento']) . '/' . (int) $c['id'] . '.jpg';
    return $c['foto'] && is_file($f) ? $f : null;
}

/** Borra los días que pasaron del plazo de la empresa. Solo toca carpetas con nombre de fecha. */
function borrar_fotos_viejas(array $empresa): void
{
    $limite = gmdate('Y-m-d', time() - 86400 * max(1, (int) $empresa['fotos_dias']));
    foreach (glob(carpeta_fotos((int) $empresa['id']) . '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]', GLOB_ONLYDIR) ?: [] as $d) {
        if (basename($d) < $limite) {
            array_map('unlink', glob($d . '/*.jpg') ?: []);
            @rmdir($d);
        }
    }
}

/** Borra todas las fotos y el logo de una empresa eliminada. */
function borrar_archivos_empresa(int $empresa): void
{
    foreach (glob(carpeta_fotos($empresa) . '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]', GLOB_ONLYDIR) ?: [] as $d) {
        array_map('unlink', glob($d . '/*.jpg') ?: []);
        @rmdir($d);
    }
    @rmdir(carpeta_fotos($empresa));
    foreach ([0, 180, 192, 512] as $n) {
        @unlink(ruta_logo($empresa, $n));
    }
}

/** Foto, mapa y avisos de una checada, para el panel. */
function evidencia(array $c, array $empresa): string
{
    $h = '';
    if (ruta_foto($c)) {
        $h .= '<a href="/foto.php?id=' . (int) $c['id'] . '" target="_blank"><img class="mini" loading="lazy" src="/foto.php?id=' . (int) $c['id'] . '" alt="Foto de la checada"></a> ';
    } elseif ($c['foto']) {
        $h .= '<span class="et gris">Foto borrada por plazo</span> ';
    }
    if ($c['lat'] !== null) {
        $h .= '<a target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q=' . e($c['lat'] . ',' . $c['lng']) . '">Ver mapa</a> <span class="nota">±' . number_format((int) $c['precision_m']) . ' m</span> ';
        if ($c['precision_m'] > 200) {
            $h .= '<span class="et ambar">Ubicación aproximada</span> ';
        }
    }
    if ($c['falla'] !== '') {
        $h .= '<span class="et ambar">Con PIN: ' . e($c['falla']) . '</span> ';
    }
    return $h;
}
