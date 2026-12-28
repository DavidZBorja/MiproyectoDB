<?php
/** Auditoría técnica de un prospecto: sitio web, correo (MX) y mantenimiento, más el puntaje. */
declare(strict_types=1);

require_once __DIR__ . '/leads.php';

const TIEMPO_CURL = 5;      // segundos por petición
const TIEMPO_TOTAL = 32;    // segundos por prospecto, por debajo del límite del hosting

// Giros que suelen trabajar con varias computadoras
const GIROS_EQUIPO = ['contab', 'contador', 'despacho', 'abogad', 'juridic', 'notari', 'clinic', 'dental', 'dentist', 'hospital', 'laborator', 'escuela',
    'colegio', 'universidad', 'instituto', 'logistic', 'transport', 'paqueter', 'hotel', 'inmobiliari', 'arquitect', 'ingenier', 'consultor', 'agencia',
    'segur', 'financ', 'farmacia', 'imprenta', 'call center', 'oficina', 'constructora', 'veterinari', 'ciber'];

/* ---------- Red ---------- */

/** IPv4 pública del servidor; '' si no resuelve y null si apunta a una red interna (no se visita). */
function ip_publica(string $host): ?string
{
    $ips = @gethostbynamel($host);
    if (!$ips) {
        return '';
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
    }
    return $ips[0];
}

/** Una petición, sin seguir redirecciones. Solo interesa la respuesta, no descargar la página. */
function pedir(string $url): array
{
    $p = parse_url($url);
    $host = (string) ($p['host'] ?? '');
    $puerto = ($p['scheme'] ?? '') === 'https' ? 443 : 80;
    if ($host === '' || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || (isset($p['port']) && $p['port'] !== $puerto)) {
        return ['http' => 0, 'errno' => CURLE_URL_MALFORMAT, 'siguiente' => ''];
    }
    $ip = ip_publica($host);
    if (!$ip) {
        return ['http' => 0, 'errno' => $ip === null ? CURLE_URL_MALFORMAT : CURLE_COULDNT_RESOLVE_HOST, 'siguiente' => ''];
    }
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RESOLVE => ["$host:$puerto:$ip"],   // se visita la misma IP que se revisó
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => TIEMPO_CURL,
        CURLOPT_TIMEOUT => TIEMPO_CURL,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ProspectorTI/1.0)',
        CURLOPT_HTTPHEADER => ['Accept: text/html,*/*', 'Accept-Language: es-MX,es;q=0.9'],
        // Corta al llegar el contenido; en una redirección no, porque cURL perdería el destino
        CURLOPT_WRITEFUNCTION => static function ($c, string $trozo): int {
            $h = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            return $h >= 300 && $h < 400 ? strlen($trozo) : 0;
        },
    ]);
    curl_exec($c);
    $http = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $errno = curl_errno($c);
    return [
        'http' => $http,
        // El corte intencional no es un error; si ya hubo respuesta, el sitio contestó
        'errno' => $http > 0 ? 0 : $errno,
        'siguiente' => (string) curl_getinfo($c, CURLINFO_REDIRECT_URL),
    ];
}

/** Sigue hasta 5 redirecciones, revisando cada destino. */
function visitar(string $url, callable $pedir, float $limite): array
{
    for ($i = 0; $i < 6; $i++) {
        if (microtime(true) > $limite) {
            return ['http' => 0, 'errno' => CURLE_OPERATION_TIMEDOUT, 'final' => $url];
        }
        $r = $pedir($url);
        if ($r['errno'] || $r['http'] < 300 || $r['http'] >= 400 || $r['siguiente'] === '') {
            return ['http' => $r['http'], 'errno' => $r['errno'], 'final' => $url];
        }
        $url = $r['siguiente'];
    }
    return ['http' => 0, 'errno' => CURLE_TOO_MANY_REDIRECTS, 'final' => $url];
}

/* ---------- Sitio web ---------- */
function auditar_web(string $url, ?callable $pedir = null): array
{
    $pedir ??= 'pedir';
    $fin = static fn (string $estado, ?int $http, string $detalle): array => ['estado' => $estado, 'http' => $http ?: null, 'detalle' => mb_substr($detalle, 0, 255)];
    if ($url === '') {
        return $fin('sin_web', null, 'No se registró ningún sitio web.');
    }
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (en_lista($host, REDES)) {
        return $fin('redes', null, "Solo usa $host.");
    }
    $limite = microtime(true) + TIEMPO_TOTAL - 2 * TIEMPO_CURL;
    $ruta = preg_replace('~^https?://[^/]+~', '', $url) ?: '/';

    $s = visitar("https://$host$ruta", $pedir, $limite);
    // Un fallo de conexión puede ser pasajero: se intenta otra vez antes de darlo por caído
    if (in_array($s['errno'], [CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT, CURLE_SSL_CONNECT_ERROR, CURLE_GOT_NOTHING, CURLE_RECV_ERROR], true)) {
        $s = visitar("https://$host$ruta", $pedir, $limite);
    }
    // Muchos dominios solo funcionan bien con www, o solo sin www
    if ($s['errno'] && parse_url($s['final'], PHP_URL_HOST) === $host) {
        $otro = str_starts_with($host, 'www.') ? substr($host, 4) : "www.$host";
        $s2 = visitar("https://$otro$ruta", $pedir, $limite);
        if ($s2['errno'] === 0) {
            [$s, $host] = [$s2, $otro];
        }
    }

    // El certificado no es válido, venció o es de otro dominio
    if (in_array($s['errno'], [CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CACERT, 51], true)) {
        return $fin('ssl_invalido', null, 'El certificado SSL no pasó la verificación.');
    }
    $h = visitar("http://$host$ruta", $pedir, $limite);
    if ($s['errno']) {
        if ($h['errno'] === 0 && $h['http'] < 400 && str_starts_with($h['final'], 'http://')) {
            return $fin('sin_https', $h['http'], 'Responde por HTTP, pero no por HTTPS.');
        }
        if (in_array($s['errno'], [CURLE_TOO_MANY_REDIRECTS, CURLE_URL_MALFORMAT], true)) {
            return $fin('no_verificado', null, 'La dirección redirige de forma que no se pudo revisar.');
        }
        return $fin('caida', $h['http'], $s['errno'] === CURLE_COULDNT_RESOLVE_HOST ? 'El dominio no resuelve (no existe o venció).' : 'El servidor no respondió en ' . TIEMPO_CURL . ' segundos o rechazó la conexión.');
    }
    // 401, 403, 429 y 503 suelen ser bloqueos a robots: no se afirma que esté caído
    if (in_array($s['http'], [401, 403, 429, 503], true)) {
        return $fin('no_verificado', $s['http'], "El sitio respondió {$s['http']}; puede bloquear revisiones automáticas.");
    }
    if ($s['http'] >= 400) {
        return $fin('caida', $s['http'], "El sitio respondió con error {$s['http']}.");
    }
    if (str_starts_with($s['final'], 'http://')) {
        return $fin('sin_https', $s['http'], 'El sitio manda a la versión sin HTTPS.');
    }
    if ($h['errno'] === 0 && $h['http'] < 400 && str_starts_with($h['final'], 'http://')) {
        return $fin('sin_redireccion', $s['http'], 'Tiene HTTPS, pero la versión HTTP no redirige.');
    }
    return $fin('ok', $s['http'], 'HTTPS y certificado correctos.');
}

/* ---------- Correo ---------- */

/** Registros DNS, o null si la consulta falló (distinto de "no hay registros"). */
function consultar_dns(string $dominio, int $tipo): ?array
{
    $r = @dns_get_record($dominio, $tipo);
    return $r === false ? null : $r;
}

function auditar_correo(?string $dominio, ?callable $dns = null): array
{
    $dns ??= 'consultar_dns';
    if ($dominio === null || $dominio === '') {
        return ['estado' => 'sin_dominio', 'detalle' => 'Sin dominio propio: probablemente usa un correo gratuito.'];
    }
    $mx = $dns($dominio, DNS_MX);
    if ($mx === null) {
        return ['estado' => 'no_verificado', 'detalle' => "No se pudo consultar el DNS de $dominio."];
    }
    usort($mx, static fn ($a, $b) => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));
    $destinos = array_values(array_filter(array_map(static fn ($r) => strtolower(rtrim((string) ($r['target'] ?? ''), '.')), $mx)));
    if (!$destinos) {
        return ['estado' => 'sin_mx', 'detalle' => "$dominio no tiene registros MX."];
    }
    $todos = implode(', ', $destinos);
    $detalle = mb_substr('MX: ' . $todos, 0, 255);
    if (str_contains($todos, 'protection.outlook.com') || str_contains($todos, '.mx.microsoft')) {
        return ['estado' => 'm365', 'detalle' => $detalle];
    }
    if (preg_match('/(?:^|[ .])google(?:mail)?\.com/', $todos)) {
        return ['estado' => 'google', 'detalle' => $detalle];
    }
    // Un filtro antispam puede ocultar a Microsoft 365: el SPF lo delata
    foreach ($dns($dominio, DNS_TXT) ?? [] as $t) {
        if (stripos((string) ($t['txt'] ?? ''), 'include:spf.protection.outlook.com') !== false) {
            return ['estado' => 'm365', 'detalle' => mb_substr($detalle . ' (SPF de Microsoft 365)', 0, 255)];
        }
    }
    return ['estado' => 'otro', 'detalle' => $detalle];
}

/* ---------- Mantenimiento y puntaje ---------- */
function calcular(array $l, string $web, string $correo): array
{
    $sinWeb = in_array($web, ['sin_web', 'redes'], true);
    $webMal = in_array($web, ['sin_https', 'ssl_invalido', 'caida'], true);
    $correoOpp = in_array($correo, ['otro', 'sin_dominio', 'sin_mx'], true);
    $activo = (int) $l['resenas'] > 15;
    $giro = sin_acentos($l['giro']);
    $conEquipos = array_filter(GIROS_EQUIPO, static fn ($g) => str_contains($giro, $g)) !== [];

    $p = ($sinWeb ? 3 : 0) + ($webMal ? 2 : 0) + ($correoOpp ? 3 : 0) + ($activo ? 2 : 0);
    $prioridad = $p >= 7 ? 'Alta' : ($p >= 4 ? 'Media' : 'Baja');
    return [
        'opp_web' => (int) ($sinWeb || $webMal || $web === 'sin_redireccion' || $l['interes'] === 'web'),
        'opp_m365' => (int) ($correoOpp || $l['interes'] === 'm365'),
        'opp_mantenimiento' => (int) ($activo || $conEquipos || $l['interes'] === 'mantenimiento'),
        'puntaje' => $p,
        // Quien pidió contacto desde el sitio siempre va primero
        'prioridad' => $l['origen'] === 'web' ? 'Alta' : $prioridad,
    ];
}

/** Audita un prospecto y devuelve las columnas a guardar. */
function auditar_lead(array $l, ?callable $pedir = null, ?callable $dns = null): array
{
    $dominio = dominio_propio($l['url']) ?? dominio_correo($l['correo']);
    // De un contacto del sitio sin página ni correo corporativo no se puede suponer nada
    $sinDatos = $l['origen'] === 'web';
    $web = $sinDatos && $l['url'] === '' ? ['estado' => 'no_aplica', 'http' => null, 'detalle' => ''] : auditar_web($l['url'], $pedir);
    $correo = $sinDatos && $dominio === null ? ['estado' => 'no_aplica', 'detalle' => ''] : auditar_correo($dominio, $dns);
    return [
        'web_estado' => $web['estado'], 'web_http' => $web['http'], 'web_detalle' => $web['detalle'],
        'correo_estado' => $correo['estado'], 'correo_detalle' => $correo['detalle'],
    ] + calcular($l, $web['estado'], $correo['estado']);
}

function guardar_auditoria(int $id, array $r): void
{
    $r['auditado'] = date('Y-m-d H:i:s');
    consulta('UPDATE leads SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($r))) . ' WHERE id = ?', [...array_values($r), $id]);
}
