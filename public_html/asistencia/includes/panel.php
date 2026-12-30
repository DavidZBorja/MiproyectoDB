<?php
/** Contexto del panel: usuario ($U), empresa ($EMP), permisos y consultas compartidas. */
declare(strict_types=1);
require __DIR__ . '/inicio.php';
require __DIR__ . '/plantilla.php';
require __DIR__ . '/fotos.php';
require __DIR__ . '/contratos.php';
require __DIR__ . '/nomina.php';
require __DIR__ . '/impuestos.php';
iniciar_sesion();

$U = empty($_SESSION['uid']) ? false : consulta('SELECT u.*, e.activa FROM usuarios u LEFT JOIN empresas e ON e.id = u.empresa_id WHERE u.id = ? AND u.activo = 1', [$_SESSION['uid']])->fetch();
if (!$U || (int) $U['version'] !== ($_SESSION['version'] ?? 0) || ($U['empresa_id'] !== null && !$U['activa'])) {
    unset($_SESSION['uid']);
    ir('/login.php');
}
// El administrador general elige la empresa; los demás solo ven la suya
$idEmpresa = $U['rol'] === 'general' ? ($_SESSION['empresa'] ?? 0) : $U['empresa_id'];
$EMP = consulta('SELECT * FROM empresas WHERE id = ?', [$idEmpresa])->fetch() ?: null;
$ADMIN = in_array($U['rol'], ['general', 'admin'], true);
// El responsable de RH ve toda la empresa, salvo que se le asigne solo un área
$AREA = $ADMIN ? '' : $U['area'];
// Los salarios solo los ve quien administra o lleva la nómina de toda la empresa
$NOMINA = $AREA === '';

/** Empleados visibles: con área asignada, solo los de esa área. */
function empleados(bool $soloActivos = true, int $id = 0): array
{
    global $AREA, $EMP;
    $sql = 'SELECT * FROM empleados WHERE empresa_id = ?';
    $v = [$EMP['id']];
    if ($AREA !== '') {
        $sql .= ' AND area = ?';
        $v[] = $AREA;
    }
    if ($soloActivos) {
        $sql .= ' AND activo = 1';
    }
    if ($id) {
        $sql .= ' AND id = ?';
        $v[] = $id;
    }
    return consulta($sql . ' ORDER BY numero', $v)->fetchAll();
}

function empleado(int $id): array
{
    $e = $id ? empleados(false, $id) : [];
    if (!$e) {
        avisar('No se encontró a ese empleado.', 'mal');
        ir('/?p=hoy');
    }
    return $e[0];
}

function anotar(string $accion, string $motivo = ''): void
{
    global $U, $EMP;
    bitacora($EMP['id'] ?? null, $U['usuario'], $accion, $motivo);
}

/** Incidencias avisadas por los empleados: [empleado][fecha] => lista. */
function incidencias(string $desde, string $hasta): array
{
    global $EMP;
    $r = [];
    foreach (consulta("SELECT * FROM solicitudes WHERE empresa_id = ? AND tipo <> 'correccion' AND fecha >= ? AND fecha <= ? ORDER BY id", [$EMP['id'], $desde, $hasta]) as $s) {
        $r[$s['empleado_id']][$s['fecha']][] = $s;
    }
    return $r;
}

function chips_incidencias(array $lista): string
{
    $h = '';
    foreach ($lista as $s) {
        $h .= ' <a class="et ' . ['pendiente' => 'ambar', 'aceptada' => 'verde', 'rechazada' => 'rojo'][$s['estado']] . '" href="/?p=solicitudes" title="' . e($s['detalle']) . '">' . e(tipo_solicitud($s)) . '</a>';
    }
    return $h;
}

/** Rango de fechas pedido, con un máximo de días. */
function rango(int $max = 93): array
{
    global $EMP;
    $hoy = local(time(), $EMP['zona'], 'Y-m-d');
    $h = fecha_valida(texto($_GET, 'hasta', 10)) ? $_GET['hasta'] : $hoy;
    $d = fecha_valida(texto($_GET, 'desde', 10)) ? $_GET['desde'] : sumar_dias($h, -6);
    if ($d > $h) {
        [$d, $h] = [$h, $d];
    }
    if ($d < sumar_dias($h, 1 - $max)) {
        $d = sumar_dias($h, 1 - $max);
        avisar("El periodo máximo es de $max días. Se ajustó la fecha inicial.", 'mal');
    }
    return [$d, $h];
}
