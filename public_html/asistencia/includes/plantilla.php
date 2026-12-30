<?php
/** Piezas de las pantallas. */
declare(strict_types=1);
require_once __DIR__ . '/marca.php';

function cabeza(string $titulo, string $clase = '', string $app = '', ?array $marca = null): void
{
    encabezados_html(); ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($titulo) ?> · Asistencia</title>
<link rel="icon" href="<?= $marca && $marca['logo'] ? e(url_marca($marca, '192')) : '/assets/favicon.svg' ?>">
<link rel="stylesheet" href="/assets/app.css?v=10">
<?php if ($marca && $marca['color'] !== ''): ?><link rel="stylesheet" href="<?= e(url_marca($marca, 'css')) ?>">
<?php endif; ?>
<?php if ($app !== ''): ?>
<link rel="manifest" href="/manifest.php?e=<?= e($app) ?>">
<link rel="apple-touch-icon" href="<?= $marca && $marca['logo'] ? e(url_marca($marca, '180')) : '/assets/icono-180.png' ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e($marca['nombre'] ?? 'Asistencia') ?>">
<meta name="theme-color" content="#0f172a">
<?php endif; ?>
</head>
<body class="<?= e($clase) ?>">
<?php
}

function pie(string $script = 'app'): void
{
    echo '<script src="/assets/' . $script . '.js?v=6" defer></script></body></html>';
}

function avisos(): void
{
    foreach ($_SESSION['avisos'] ?? [] as [$clase, $m]) {
        echo '<p class="aviso ' . e($clase) . '" role="status">' . e($m) . '</p>';
    }
    unset($_SESSION['avisos']);
}

function token(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

/** Campo de texto con etiqueta. $attr son atributos fijos del código, no datos. */
function campo(string $nombre, string $etiqueta, string|int $valor = '', string $attr = '', string $ayuda = ''): string
{
    return '<label>' . e($etiqueta) . '<input name="' . e($nombre) . '" value="' . e($valor) . '" ' . $attr . '>'
        . ($ayuda !== '' ? '<small>' . e($ayuda) . '</small>' : '') . '</label>';
}

function lista(string $nombre, string $etiqueta, array $opciones, string|int $valor = '', string $attr = ''): string
{
    $h = '<label>' . e($etiqueta) . '<select name="' . e($nombre) . '" ' . $attr . '>';
    foreach ($opciones as $k => $v) {
        $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $valor ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $h . '</select></label>';
}

/** Botón que envía una acción; con $pregunta pide confirmación. */
function boton(string $accion, string $texto, array $datos = [], string $pregunta = '', string $clase = 'suave'): string
{
    $h = '<form method="post" class="enlinea"' . ($pregunta !== '' ? ' data-confirmar="' . e($pregunta) . '"' : '') . '>' . token() . '<input type="hidden" name="accion" value="' . e($accion) . '">';
    foreach ($datos as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $h . '<button class="' . e($clase) . '">' . e($texto) . '</button></form>';
}

function etiqueta_estado(string $estado): string
{
    $c = match ($estado) {
        'Completa', 'Trabajando', 'aceptada', 'justificada' => 'verde',
        'En comida', 'pendiente' => 'ambar',
        'Falta salida', 'Falta entrada', 'Revisar comida', 'rechazada', 'no justificada' => 'rojo',
        default => 'gris',
    };
    return '<span class="et ' . $c . '">' . e(mb_strtoupper(mb_substr($estado, 0, 1)) . mb_substr($estado, 1)) . '</span>';
}

/** Las correcciones se aceptan o rechazan; las incidencias se justifican o no. */
function estado_solicitud(array $s): string
{
    return etiqueta_estado($s['tipo'] === 'correccion' ? $s['estado'] : ['aceptada' => 'justificada', 'rechazada' => 'no justificada', 'pendiente' => 'pendiente'][$s['estado']]);
}

function tipo_solicitud(array $s): string
{
    return INCIDENCIAS[$s['tipo']] ?? 'Corrección de checada';
}

/** Pantalla con un solo formulario: acceso, instalación y activación del kiosco. */
function pantalla_acceso(string $titulo, string $error, array $campos, string $boton, string $nota = '', string $app = '', string $extra = '', ?array $marca = null): never
{
    cabeza($titulo, 'acceso', $app, $marca); ?>
<main class="tarjeta">
  <?= marca_html($marca) ?>
  <h1><?= e($titulo) ?></h1>
  <?php avisos();
    if ($error !== '') {
        echo '<p class="aviso mal" role="alert">' . e($error) . '</p>';
    } ?>
  <form method="post"><?= token() ?>
    <?php foreach ($campos as [$n, $et, $attr]) {
        echo campo($n, $et, '', $attr . ' required');
    }
    echo $extra; ?>
    <button class="ancho"><?= e($boton) ?></button>
  </form>
  <?php if ($nota !== ''): ?><p class="nota"><?= e($nota) ?></p><?php endif; ?>
  <?php if ($marca): ?><p class="firma">Sistema de BoranOS.py</p><?php endif; ?>
</main>
<?php
    pie($app !== '' ? 'empleado' : 'app');
    exit;
}
