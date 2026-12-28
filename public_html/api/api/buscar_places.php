<?php
/** Busca negocios en Google Places (Text Search, API nueva) y guarda los que no existan. Una página (hasta 20) por llamada. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
iniciar_api();

$d = entrada_json();
$giro = texto($d, 'giro', 100);
$zona = texto($d, 'zona', 120);
$pagina = texto($d, 'pagina', 2000);
if ($giro === '' || $zona === '') {
    fallar('Escribe el giro y la zona.');
}
$llave = ajuste('google_api_key') ?: (string) cfg('google_api_key');
if ($llave === '') {
    fallar('Falta la API Key de Google. Guárdala en Ajustes.');
}

// Tope mensual, para no generar cargos sin querer. Se aparta el uso antes de llamar
$mes = 'places_' . date('Y-m');
$tope = (int) cfg('places_limite_mes');
consulta("INSERT INTO configuracion (clave, valor) VALUES (?, '0') ON DUPLICATE KEY UPDATE valor = valor", [$mes]);
if (consulta('UPDATE configuracion SET valor = valor + 1 WHERE clave = ? AND CAST(valor AS UNSIGNED) < ?', [$mes, $tope])->rowCount() === 0) {
    fallar("Llegaste al tope de $tope búsquedas de este mes.", 429);
}

$cuerpo = ['textQuery' => "$giro en $zona", 'languageCode' => 'es', 'regionCode' => 'MX', 'pageSize' => 20];
if ($pagina !== '') {
    $cuerpo['pageToken'] = $pagina;
}
$c = curl_init('https://places.googleapis.com/v1/places:searchText');
curl_setopt_array($c, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Goog-Api-Key: ' . $llave,
        'X-Goog-FieldMask: nextPageToken,places.displayName,places.formattedAddress,places.nationalPhoneNumber,places.internationalPhoneNumber,places.websiteUri,places.rating,places.userRatingCount,places.businessStatus',
    ],
]);
$r = curl_exec($c);
$http = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
if ($r === false) {
    fallar('Google no respondió. Intenta de nuevo.', 502);
}
$j = json_decode((string) $r, true);
if ($http !== 200 || !is_array($j)) {
    $m = (string) ($j['error']['message'] ?? "respuesta $http");
    fallar('Google rechazó la búsqueda: ' . mb_substr($m, 0, 300), 502);
}

$ids = [];
$duplicados = 0;
foreach ($j['places'] ?? [] as $p) {
    $nombre = texto(['n' => $p['displayName']['text'] ?? ''], 'n', 160);
    if ($nombre === '' || ($p['businessStatus'] ?? '') === 'CLOSED_PERMANENTLY') {
        continue;
    }
    [$id, $nuevo] = insertar_lead([
        'nombre' => $nombre,
        'telefono' => texto(['t' => $p['internationalPhoneNumber'] ?? $p['nationalPhoneNumber'] ?? ''], 't', 40),
        'url' => normalizar_url((string) ($p['websiteUri'] ?? '')),
        'giro' => $giro,
        'zona' => $zona,
        'direccion' => texto(['d' => $p['formattedAddress'] ?? ''], 'd', 300),
        'calificacion' => isset($p['rating']) ? round((float) $p['rating'], 1) : null,
        'resenas' => (int) ($p['userRatingCount'] ?? 0),
        'origen' => 'places',
    ]);
    $nuevo ? $ids[] = $id : $duplicados++;
}
responder(['ok' => true, 'ids' => $ids, 'duplicados' => $duplicados, 'siguiente' => $j['nextPageToken'] ?? '']);
