<?php
/** Vigencia de los contratos de cada empresa. Los importes solo los ve el administrador general. */
declare(strict_types=1);

const PLANES = ['anual' => 'Licencia anual', 'mensual' => 'Soporte mensual'];
// Sin IVA. Una empresa puede tener uno de los planes o los dos.
const PRECIOS = ['anual' => 15000, 'mensual' => 1200];
const IVA = 0.16;
// Con cuántos días de anticipación se avisa
const AVISO_DIAS = ['anual' => 30, 'mensual' => 7];
const WHATSAPP_VENTAS = '525564359939';

function hoy_mx(): string
{
    return local(time(), 'America/Mexico_City', 'Y-m-d');
}

/** Último día del periodo. Un mes que empieza el 31 termina con el mes siguiente si este es más corto. */
function fin_periodo(string $inicio, string $plan): string
{
    [$a, $m, $d] = array_map('intval', explode('-', $inicio));
    $m += $plan === 'anual' ? 12 : 1;
    $a += intdiv($m - 1, 12);
    $m = ($m - 1) % 12 + 1;
    $dias = (int) date('t', mktime(0, 0, 0, $m, 1, $a));
    return $d > $dias ? sprintf('%04d-%02d-%02d', $a, $m, $dias) : sumar_dias(sprintf('%04d-%02d-%02d', $a, $m, $d), -1);
}

/** Contrato de ese plan que vence más tarde, o null si no tiene o ya no lo renueva. */
function contrato_de(int $empresa, string $plan): ?array
{
    return consulta('SELECT * FROM contratos WHERE empresa_id = ? AND plan = ? AND cerrado = 0 ORDER BY fin DESC LIMIT 1', [$empresa, $plan])->fetch() ?: null;
}

/** @return array{0: string, 1: int} Estado y días que faltan (negativo si ya venció). */
function situacion_contrato(?array $c): array
{
    if (!$c) {
        return ['Sin contrato', 0];
    }
    $dias = (int) (new DateTime(hoy_mx()))->diff(new DateTime($c['fin']))->format('%r%a');
    return [$dias < 0 ? 'Vencido' : ($dias <= AVISO_DIAS[$c['plan']] ? 'Por vencer' : 'Vigente'), $dias];
}

/** Un renglón por empresa y plan contratado; primero lo que urge. */
function empresas_con_contrato(): array
{
    $r = [];
    foreach (consulta('SELECT * FROM empresas ORDER BY nombre')->fetchAll() as $e) {
        $cs = array_filter(array_map(static fn (string $p): ?array => contrato_de((int) $e['id'], $p), array_keys(PLANES)));
        foreach ($cs ?: [null] as $c) {
            [$s, $dias] = situacion_contrato($c);
            $r[] = ['contrato' => $c, 'situacion' => $s, 'dias' => $dias] + $e;
        }
    }
    $orden = ['Vencido' => 0, 'Por vencer' => 1, 'Sin contrato' => 2, 'Vigente' => 3];
    usort($r, static fn (array $a, array $b): int => [$b['activa'], $orden[$a['situacion']], $a['dias']] <=> [$a['activa'], $orden[$b['situacion']], $b['dias']]);
    return $r;
}

function por_renovar(): int
{
    return count(array_filter(empresas_con_contrato(), static fn (array $e): bool => $e['activa'] && in_array($e['situacion'], ['Vencido', 'Por vencer'], true)));
}

function dinero(string|float|int $n): string
{
    return '$' . number_format((float) $n, 2);
}

function fecha_mx(string $f): string
{
    return date('d/m/Y', strtotime($f));
}

function plazo(int $dias): string
{
    return match (true) {
        $dias === 0 => 'vence hoy',
        $dias === 1 => 'vence mañana',
        $dias > 1 => "faltan $dias días",
        $dias === -1 => 'venció ayer',
        default => 'venció hace ' . -$dias . ' días',
    };
}

/** Aviso de vigencia para el administrador de la empresa. No muestra importes. */
function aviso_vigencia(array $empresa, bool $siempre = false): string
{
    $h = '';
    foreach (PLANES as $plan => $nombre) {
        $c = contrato_de((int) $empresa['id'], $plan);
        [$s, $dias] = situacion_contrato($c);
        if (!$c || (!$siempre && $s === 'Vigente')) {
            continue;
        }
        $nombre = mb_strtolower($nombre);
        $t = "Tu $nombre" . ($dias < 0 ? ' venció el ' : ' está vigente hasta el ') . fecha_mx($c['fin']) . ' (' . plazo($dias) . ').';
        $wa = 'https://wa.me/' . WHATSAPP_VENTAS . '?text=' . rawurlencode("Hola, quiero renovar: $nombre del control de asistencia de {$empresa['nombre']}. Vence el " . fecha_mx($c['fin']) . '.');
        $h .= '<p class="aviso ' . ['Vencido' => 'mal', 'Por vencer' => 'ambar', 'Vigente' => ''][$s] . '">' . e($t) . ($s === 'Vigente' ? '' : ' <a target="_blank" rel="noopener noreferrer" href="' . e($wa) . '">Pedir la renovación por WhatsApp</a>') . '</p>';
    }
    return $h;
}
