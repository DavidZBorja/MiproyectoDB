<?php
/** ISR, cuotas del IMSS e Infonavit estimados. Las tablas cambian cada año y se editan en "Tablas fiscales". */
declare(strict_types=1);

const DIAS_MES = 30.4;
const INFONAVIT = ['' => 'Sin crédito', 'porcentaje' => 'Porcentaje', 'cuota' => 'Cuota fija al mes', 'factor' => 'Factor (VSM o UMI)'];
// Hasta qué salario base aplica cada cuota patronal de cesantía y vejez, en veces la UMA; la primera es el salario mínimo
const RANGOS_CYV = ['Hasta 1 salario mínimo', 'Hasta 1.50 UMA', 'Hasta 2.00 UMA', 'Hasta 2.50 UMA', 'Hasta 3.00 UMA', 'Hasta 3.50 UMA', 'Hasta 4.00 UMA', 'Más de 4.00 UMA'];
const DATOS_TABLA = [
    'uma' => 'UMA diaria', 'sm' => 'Salario mínimo general', 'smf' => 'Salario mínimo en la frontera norte', 'umi' => 'UMI diaria (Infonavit)',
    'sub' => 'Subsidio para el empleo al mes', 'limite' => 'Ingreso mensual máximo para el subsidio', 'seguro' => 'Seguro de daños por bimestre',
];
// Límite inferior, cuota fija y porcentaje de la tarifa mensual (Anexo 8 de la RMF 2026)
const ISR_2026 = [[0.01, 0, 1.92], [844.60, 16.22, 6.40], [7168.52, 420.95, 10.88], [12598.03, 1011.68, 16], [14644.65, 1339.14, 17.92], [17533.65, 1856.84, 21.36], [35362.84, 5665.16, 23.52], [55736.69, 10457.09, 30], [106410.51, 25659.23, 32], [141880.67, 37009.69, 34], [425642.00, 133488.54, 35]];
const CYV_2026 = [3.150, 3.676, 4.851, 5.556, 6.026, 6.361, 6.613, 7.513];
const CYV_2027 = [3.150, 3.807, 5.276, 6.157, 6.745, 7.164, 7.479, 8.603];
// Desde qué día aplica cada tabla. En enero todavía rige la UMA del año anterior
const TABLAS_BASE = [
    '2026-01-01' => ['uma' => 113.14, 'sm' => 315.04, 'smf' => 440.87, 'umi' => 100.81, 'sub' => 536.21, 'limite' => 11492.66, 'seguro' => 15, 'isr' => ISR_2026, 'cyv' => CYV_2026],
    '2026-02-01' => ['uma' => 117.31, 'sm' => 315.04, 'smf' => 440.87, 'umi' => 100.81, 'sub' => 535.65, 'limite' => 11492.66, 'seguro' => 15, 'isr' => ISR_2026, 'cyv' => CYV_2026],
    '2027-01-01' => ['uma' => 117.31, 'sm' => 348.12, 'smf' => 462.91, 'umi' => 100.81, 'sub' => 635.50, 'limite' => 12699.39, 'seguro' => 15, 'isr' => ISR_2026, 'cyv' => CYV_2027],
];

/** Todas las tablas, de la más antigua a la más nueva: las guardadas sustituyen a las que trae el sistema. */
function tablas_fiscales(): array
{
    $r = [];
    foreach (TABLAS_BASE as $d => $t) {
        $r[$d] = $t + ['desde' => $d, 'revisada' => false, 'guardada' => false];
    }
    foreach (consulta('SELECT * FROM tablas_fiscales') as $x) {
        $r[$x['desde']] = ['desde' => $x['desde'], 'revisada' => (bool) $x['revisada'], 'guardada' => true] + json_decode($x['datos'], true);
    }
    ksort($r);
    return $r;
}

/** La que rige ese día. Antes de la primera se usa la primera, y se avisa. */
function tabla_vigente(string $fecha): array
{
    $ts = tablas_fiscales();
    $r = reset($ts);
    foreach ($ts as $d => $t) {
        $r = $d <= $fecha ? $t : $r;
    }
    return $r;
}

/** Qué le falta a esa tabla para usarse con confianza en esa fecha; '' si nada. */
function aviso_tabla(array $t, string $fecha): string
{
    $ano = substr($fecha, 0, 4);
    $debe = $fecha >= "$ano-02-01" ? "$ano-02-01" : "$ano-01-01";
    if ($t['desde'] > $fecha || $t['desde'] < $debe) {
        return 'Falta la tabla fiscal que rige desde el ' . date('d/m/Y', strtotime($debe)) . '; se usó la del ' . date('d/m/Y', strtotime($t['desde'])) . '.';
    }
    return $t['revisada'] ? '' : 'Las tablas fiscales del ' . date('d/m/Y', strtotime($t['desde'])) . ' están por confirmar con un contador.';
}

/** ISR del periodo antes del subsidio: se lleva a un mes de 30.4 días, se aplica la tarifa y se regresa. */
function isr_periodo(float $gravado, float $dias, array $t): float
{
    $m = $gravado * DIAS_MES / $dias;
    $isr = 0.0;
    foreach ($t['isr'] as [$li, $cuota, $pct]) {
        if ($m >= $li) {
            $isr = $cuota + ($m - $li) * $pct / 100;
        }
    }
    return round($isr * $dias / DIAS_MES, 2);
}

/** Salario base estimado: salario, 15 días de aguinaldo y prima vacacional del año en curso. */
function sbc_estimado(float $salario, ?string $ingreso, string $fecha, float $prima): float
{
    $anos = $ingreso && $ingreso <= $fecha ? (new DateTime($ingreso))->diff(new DateTime($fecha))->y : 0;
    return round($salario * (365 + 15 + derecho_vacaciones($anos + 1) * max(25, $prima) / 100) / 365, 2);
}

/**
 * Retenciones de una persona. $x: renglón ya calculado; $c: días de calendario contratados, faltas sin pago,
 * importes de extra doble y descansos por semana, y prima vacacional que ya se exentó en el año.
 */
function retenciones(array $emp, array $x, array $p, array $reg, array $t, array $c): array
{
    $sm = $reg['frontera'] ? $t['smf'] : $t['sm'];
    $uma = $t['uma'];
    $minimo = $x['salario'] <= $sm + 0.005;

    // Parte exenta (artículo 93 de la LISR). Las triples pagan completo
    $exento = $x['exentas'];
    foreach ($c['semanas'] as $s) {
        $exento += $minimo ? $s : min($s / 2, 5 * $uma);
    }
    $exento += min($x['imp_domingos'], $x['domingos'] * $uma);
    $prima = round(min($x['imp_vacaciones'], max(0, 15 * $uma - $c['prima_ya'])), 2);
    $exento = round($exento + $prima, 2);
    $gravado = round(max(0, $x['total'] + $x['descuentos'] - $exento), 2);

    $dias = $p['tipo'] === 'mensual' ? DIAS_MES : DIAS_PAGO[$p['tipo']];
    // A quien solo gana el salario mínimo no se le retiene
    $isr = $minimo && $gravado <= $x['sueldo'] + 0.01 ? 0.0 : isr_periodo($gravado, $dias, $t);
    $subsidio = 0.0;
    if ($gravado * DIAS_MES / $dias <= $t['limite']) {
        $n = $x['base'] < DIAS_PAGO[$p['tipo']] ? $x['base'] : $dias;
        $subsidio = min($isr, round($t['sub'] * $n / DIAS_MES, 2));
    }

    // IMSS: con faltas solo se cotiza enfermedades y maternidad esos días (artículo 31 de la LSS)
    $capturado = (float) $emp['sbc'];
    $sbc = $x['salario'] <= 0 ? 0.0 : min(25 * $uma, max($sm, $capturado ?: sbc_estimado($x['salario'], $emp['ingreso'], $p['hasta'], (float) $reg['prima_vac'])));
    $d = $c['dias'];
    $da = max(0, $d - min(7, $c['faltas']));
    $exc = max(0, $sbc - 3 * $uma);
    $obrero = round(($exc * 0.40 + $sbc * 0.625) / 100 * $d + $sbc * 1.75 / 100 * $da, 2);
    $i = 0;
    if ($sbc > $sm + 0.005) {
        for ($i = 1; $i < 7 && $sbc > $uma * (1 + $i / 2) + 0.005; $i++);
    }
    $patron = $sbc > 0 ? ($uma * 20.40 + $exc * 1.10 + $sbc * 1.75) / 100 * $d + $sbc * (1.75 + 1 + 2 + $reg['riesgo'] + $t['cyv'][$i]) / 100 * $da : 0;
    // Con salario mínimo, la empresa paga también la parte del trabajador (artículo 36 de la LSS)
    $imss = $minimo ? 0.0 : $obrero;
    $patron = round($patron + ($minimo ? $obrero : 0), 2);
    $vivienda = round($sbc * 0.05 * $da, 2);

    // Infonavit: las faltas no reducen el descuento (artículo 29 reformado en 2025)
    $avisos = [];
    $credito = 0.0;
    if ($emp['infonavit_tipo'] !== '' && $x['salario'] > 0) {
        $m = (int) substr($p['hasta'], 5, 2);
        $m -= 1 - $m % 2;
        $ini = substr($p['hasta'], 0, 5) . sprintf('%02d-01', $m);
        $bim = (int) (new DateTime($ini))->diff((new DateTime($ini))->modify('+2 months'))->days;
        $v = (float) $emp['infonavit_valor'];
        $credito = match ($emp['infonavit_tipo']) {
            'porcentaje' => $sbc * $v / 100 * $d,
            'cuota' => $v * 2 / $bim * $d,
            'factor' => $v * $t['umi'] * 2 / $bim * $d,
        };
        $credito = round($credito + ($d ? $t['seguro'] / $bim * $d : 0), 2);
        $tope = round(max(0, min($minimo ? $x['sueldo'] * 0.2 : INF, $x['total'] - ($isr - $subsidio) - $imss)), 2);
        if ($credito > $tope) {
            $avisos[] = 'Infonavit incompleto: tocaban ' . dinero($credito) . ' y solo alcanza ' . dinero($tope);
            $credito = $tope;
        }
    }
    if ($x['salario'] > 0 && $x['salario'] < $sm - 0.005 && $emp['jornada_min'] >= 480) {
        $avisos[] = 'Gana menos del salario mínimo';
    }
    if ($capturado && $capturado < $x['salario']) {
        $avisos[] = 'Su salario base (SBC) es menor que su salario diario';
    }
    $isr = round($isr - $subsidio, 2);
    return ['exento' => $exento, 'gravado' => $gravado, 'prima_exenta' => $prima, 'isr' => $isr, 'subsidio' => $subsidio, 'sbc' => $sbc, 'sbc_estimado' => !$capturado,
        'imss' => $imss, 'infonavit' => $credito, 'neto' => round($x['total'] - $isr - $imss - $credito, 2), 'imss_patron' => $patron, 'vivienda' => $vivienda, 'avisos' => $avisos];
}

/** Lee salario, SBC e Infonavit. Devuelve los valores a guardar o el motivo del error. $vacio: qué hacer con lo vacío, borrar o conservar. */
function leer_sueldo(array $d, array $emp, string $vacio): array|string
{
    $r = ['salario_diario' => $emp['salario_diario'], 'sbc' => $emp['sbc'], 'infonavit_tipo' => $emp['infonavit_tipo'], 'infonavit_valor' => $emp['infonavit_valor']];
    $fijo = static fn (float $n, int $dec = 2): string => number_format($n, $dec, '.', '');
    $mensual = leer_importe(texto($d, 'mensual', 30), 3000000);
    foreach (['salario_diario' => ['salario', 'el salario diario'], 'sbc' => ['sbc', 'el salario base (SBC)']] as $k => [$campo, $que]) {
        $v = leer_importe(texto($d, $campo, 30));
        if ($v === false || $mensual === false) {
            return "revisa $que; escríbelo como 450.50";
        }
        if ($v === null && $k === 'salario_diario' && $mensual) {
            $v = $mensual / 30;
        }
        $r[$k] = $v === null ? ($vacio === 'borrar' ? null : $r[$k]) : $fijo($v);
    }
    $t = strtr(mb_strtolower(texto($d, 'tipo', 40)), ['ó' => 'o', 'é' => 'e']);
    $valor = texto($d, 'valor', 30);
    if ($t === '' && $vacio === 'conservar') {
        return $valor === '' ? $r : 'escribe el tipo de descuento de Infonavit';
    }
    $tipo = match (true) {
        $t === '', str_starts_with($t, 'sin'), str_starts_with($t, 'ning'), $t === 'no' => '',
        str_contains($t, 'porc'), $t === '%' => 'porcentaje',
        str_contains($t, 'cuota'), str_contains($t, 'peso') => 'cuota',
        str_contains($t, 'factor'), str_contains($t, 'vsm'), str_contains($t, 'umi'), str_contains($t, 'veces') => 'factor',
        default => null,
    };
    if ($tipo === null) {
        return 'el tipo de Infonavit debe ser porcentaje, cuota, factor o ninguno';
    }
    [$r['infonavit_tipo'], $r['infonavit_valor']] = [$tipo, null];
    if ($tipo !== '') {
        $n = str_replace(['$', '%', ' '], '', $valor);
        $n = preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $n) ? str_replace(',', '', $n) : $n;
        $n = preg_match('/^\d{1,6}(\.\d+)?$/', $n) ? (float) $n : 0.0;
        // Una celda de Excel con formato de porcentaje llega como 0.2
        $n = $tipo === 'porcentaje' && $n > 0 && $n < 1 ? $n * 100 : $n;
        if ($n <= 0 || $n > ['porcentaje' => 50, 'cuota' => 100000, 'factor' => 500][$tipo]) {
            return 'revisa el valor del descuento de Infonavit';
        }
        $r['infonavit_valor'] = $fijo($n, 4);
    }
    return $r;
}

/** Guarda solo si algo cambió. La bitácora dice qué cambió, sin importes. */
function guardar_sueldo(array $emp, array $x): bool
{
    $c = array_keys(array_diff_assoc(array_map('strval', $x), array_map('strval', array_intersect_key($emp, $x))));
    if (!$c) {
        return false;
    }
    consulta('UPDATE empleados SET salario_diario = ?, sbc = ?, infonavit_tipo = ?, infonavit_valor = ? WHERE id = ?', [$x['salario_diario'], $x['sbc'], $x['infonavit_tipo'], $x['infonavit_valor'], $emp['id']]);
    $que = array_unique(array_map(static fn (string $k): string => ['salario_diario' => 'el salario', 'sbc' => 'el SBC'][$k] ?? 'el Infonavit', $c));
    anotar('Cambió ' . implode(', ', $que) . ' de ' . $emp['nombre']);
    return true;
}
