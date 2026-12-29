<?php
/** Imagen de cada empresa: logo, color e icono de la app. Los archivos viven fuera de public_html. */
declare(strict_types=1);

const COLOR_BASE = '#1d4ed8';

function ruta_logo(int $empresa, int $icono = 0): string
{
    $base = dirname(getenv('ASISTENCIA_FOTOS') ?: dirname(__DIR__, 3) . '/asistencia-data/fotos') . '/logos';
    return "$base/$empresa" . ($icono ? "-$icono" : '') . '.png';
}

/** Oscurece el color hasta que el texto blanco se lea bien encima. */
function color_legible(string $hex): string
{
    if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
        return COLOR_BASE;
    }
    $c = array_map('hexdec', str_split(substr($hex, 1), 2));
    $luz = static function (array $c): float {
        [$r, $g, $b] = array_map(static fn (float|int $v): float => $v / 255 <= 0.03928 ? $v / 255 / 12.92 : (($v / 255 + 0.055) / 1.055) ** 2.4, $c);
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };
    while (1.05 / ($luz($c) + 0.05) < 4.6) {
        $c = array_map(static fn (float|int $v): float => $v * 0.94, $c);
    }
    return vsprintf('#%02x%02x%02x', array_map('intval', $c));
}

/** Guarda el logo y los iconos. Devuelve el color principal ('' si es blanco, negro o gris), o null si la imagen no sirve. */
function guardar_logo(int $empresa, array $archivo): ?string
{
    if (($archivo['error'] ?? null) !== UPLOAD_ERR_OK || $archivo['size'] > 5_000_000) {
        return null;
    }
    $i = @getimagesize($archivo['tmp_name']);
    if (!$i || min($i[0], $i[1]) < 32 || $i[0] * $i[1] > 25_000_000) {
        return null;
    }
    $img = match ($i[2]) {
        IMAGETYPE_PNG => @imagecreatefrompng($archivo['tmp_name']),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($archivo['tmp_name']),
        IMAGETYPE_WEBP => @imagecreatefromwebp($archivo['tmp_name']),
        default => false,
    };
    if (!$img) {
        return null;
    }
    imagepalettetotruecolor($img);
    [$color, $claro] = analizar_logo($img);
    // Un logo blanco sobre transparente no se vería en fondo blanco: se le pone fondo oscuro
    $fondo = $claro ? [15, 23, 42] : [255, 255, 255];
    $f = min(1, 640 / imagesx($img), 320 / imagesy($img));
    $w = max(1, (int) round(imagesx($img) * $f));
    $h = max(1, (int) round(imagesy($img) * $f));
    $m = $claro ? (int) round($h * 0.15) : 0;
    $logo = imagecreatetruecolor($w + 2 * $m, $h + 2 * $m);
    imagealphablending($logo, false);
    imagefill($logo, 0, 0, imagecolorallocatealpha($logo, $fondo[0], $fondo[1], $fondo[2], $claro ? 0 : 127));
    imagealphablending($logo, $claro);
    imagesavealpha($logo, true);
    imagecopyresampled($logo, $img, $m, $m, 0, 0, $w, $h, imagesx($img), imagesy($img));
    $d = dirname(ruta_logo($empresa));
    if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) {
        throw new RuntimeException('No se pudo crear la carpeta de logos');
    }
    $bien = imagepng($logo, ruta_logo($empresa), 9);
    foreach ([180, 192, 512] as $n) {
        $ico = imagecreatetruecolor($n, $n);
        imagefill($ico, 0, 0, imagecolorallocate($ico, ...$fondo));
        $f = 0.74 * $n / max(imagesx($img), imagesy($img));
        $a = max(1, (int) round(imagesx($img) * $f));
        $b = max(1, (int) round(imagesy($img) * $f));
        imagecopyresampled($ico, $img, intdiv($n - $a, 2), intdiv($n - $b, 2), 0, 0, $a, $b, imagesx($img), imagesy($img));
        $bien = imagepng($ico, ruta_logo($empresa, $n), 9) && $bien;
    }
    if (!$bien) {
        throw new RuntimeException('No se pudo guardar el logo');
    }
    return $color;
}

/** Color con más presencia (sin contar blancos, negros y grises) y si el logo es claro sobre transparente. */
function analizar_logo(GdImage $img): array
{
    $n = 64;
    $s = imagecreatetruecolor($n, $n);
    imagealphablending($s, false);
    imagecopyresampled($s, $img, 0, 0, 0, 0, $n, $n, imagesx($img), imagesy($img));
    $tonos = [];
    $visibles = $luz = 0;
    for ($p = 0; $p < $n * $n; $p++) {
        $c = imagecolorat($s, $p % $n, intdiv($p, $n));
        if (($c >> 24 & 127) > 63) {
            continue;
        }
        $rgb = [$c >> 16 & 255, $c >> 8 & 255, $c & 255];
        [$max, $min] = [max($rgb), min($rgb)];
        $visibles++;
        $luz += ($max + $min) / 510;
        $dif = $max - $min;
        if ($max < 40 || $dif < 45) {
            continue;
        }
        [$r, $g, $b] = $rgb;
        $h = 60 * match ($max) { $r => fmod(($g - $b) / $dif + 6, 6), $g => ($b - $r) / $dif + 2, default => ($r - $g) / $dif + 4 };
        $k = (int) ($h / 20);
        $tonos[$k] ??= [0, 0, 0, 0];
        foreach ([$r * $dif, $g * $dif, $b * $dif, $dif] as $j => $v) {
            $tonos[$k][$j] += $v;
        }
    }
    $claro = $visibles > 0 && $visibles < $n * $n * 0.97 && $luz / $visibles > 0.88;
    if (!$tonos) {
        return ['', $claro];
    }
    usort($tonos, static fn (array $a, array $b): int => $b[3] <=> $a[3]);
    [$r, $g, $b, $t] = $tonos[0];
    return [sprintf('#%02x%02x%02x', (int) ($r / $t), (int) ($g / $t), (int) ($b / $t)), $claro];
}

/** Dirección del logo, los iconos o el estilo; cambia con cada versión para no mostrar una copia vieja. */
function url_marca(array $e, string $que): string
{
    return '/marca.php?e=' . rawurlencode($e['codigo']) . '&q=' . $que . '&v=' . (int) $e['logo'] . ltrim($e['color'], '#');
}

/** Encabezado con el logo de la empresa, o la marca del sistema si no hay empresa. */
function marca_html(?array $e): string
{
    if (!$e) {
        return '<p class="marca">Boran<span>OS</span>.py <small>Asistencia</small></p>';
    }
    return '<p class="marca empresa">' . ($e['logo'] ? '<img src="' . e(url_marca($e, 'logo')) . '" alt="Logo de ' . e($e['nombre']) . '"> ' : '') . '<b>' . e($e['nombre']) . '</b></p>';
}
