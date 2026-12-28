<?php
/** Prospectos: limpieza de datos, duplicados, filtros y lectura. */
declare(strict_types=1);

const ESTADOS = ['Pendiente', 'Contactado', 'Cotizado', 'Cerrado', 'Descartado'];

// Perfiles y directorios: tener uno de estos no es tener sitio web propio
const REDES = ['facebook.com', 'fb.com', 'fb.me', 'instagram.com', 'linktr.ee', 'tiktok.com', 'twitter.com', 'x.com', 'youtube.com',
    'wa.me', 'whatsapp.com', 'wa.link', 'linkedin.com', 'pinterest.com', 'linkin.bio', 'beacons.ai', 'bio.link', 'doctoralia.com.mx',
    'seccionamarilla.com.mx', 'rappi.com.mx', 'ubereats.com', 'didi-food.com', 'maps.app.goo.gl', 'google.com', 'goo.gl', 'g.page'];

// Sitios hechos en una dirección prestada: hay página, pero no dominio propio
const PLATAFORMAS = ['wixsite.com', 'blogspot.com', 'negocio.site', 'business.site', 'wordpress.com', 'weebly.com', 'webnode.mx', 'webnode.es',
    'webnode.page', 'sites.google.com', 'mercadoshops.com.mx', 'mercadolibre.com.mx', 'myshopify.com', 'jimdosite.com', 'godaddysites.com',
    'hostingersite.com', 'netlify.app', 'vercel.app', 'github.io', 'ueniweb.com', 'canva.site', 'my.canva.site'];

const CORREOS_GRATIS = ['gmail.com', 'hotmail.com', 'hotmail.es', 'outlook.com', 'outlook.es', 'live.com', 'live.com.mx', 'yahoo.com',
    'yahoo.com.mx', 'icloud.com', 'me.com', 'msn.com', 'prodigy.net.mx', 'aol.com', 'proton.me', 'protonmail.com'];

function sin_acentos(string $t): string
{
    return strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}

/** Dirección web válida con esquema, o '' si el texto no es una dirección ("N/A", "no tiene"…). */
function normalizar_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || preg_match('/\s/', $url)) {
        return '';
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    $p = parse_url($url);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
        return '';
    }
    $host = strtolower(rtrim($p['host'], '.'));
    if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
        $host = (string) idn_to_ascii($host);
    }
    if (!preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $host)) {
        return '';
    }
    return mb_substr(strtolower($p['scheme']) . '://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : ''), 0, 500);
}

function en_lista(string $host, array $lista): bool
{
    foreach ($lista as $d) {
        if ($host === $d || str_ends_with($host, '.' . $d)) {
            return true;
        }
    }
    return false;
}

/** Dominio que se registra: tienda.empresa.com.mx -> empresa.com.mx */
function dominio_registrable(string $host): string
{
    $partes = explode('.', preg_replace('/^www\./', '', strtolower($host)));
    $n = count($partes);
    $doble = $n >= 3 && strlen($partes[$n - 1]) === 2 && in_array($partes[$n - 2], ['com', 'org', 'net', 'gob', 'edu', 'co', 'gov', 'ac'], true);
    return implode('.', array_slice($partes, $doble ? -3 : -2));
}

/** Dominio propio del negocio según su sitio, o null si usa redes o una plataforma. */
function dominio_propio(string $url): ?string
{
    $host = (string) parse_url($url, PHP_URL_HOST);
    if ($host === '' || en_lista($host, REDES) || en_lista($host, PLATAFORMAS)) {
        return null;
    }
    return dominio_registrable($host);
}

/** Dominio del correo si es corporativo; null si está vacío o es gratuito. */
function dominio_correo(string $correo): ?string
{
    $d = strtolower(substr((string) strrchr($correo, '@'), 1));
    return $d === '' || in_array($d, CORREOS_GRATIS, true) ? null : $d;
}

/** Número para wa.me (solo dígitos con clave de país) o '' si no parece válido. */
function numero_whatsapp(string $tel): string
{
    $internacional = str_starts_with(trim($tel), '+');
    $d = (string) preg_replace('/\D/', '', $tel);
    if ($internacional && !str_starts_with($d, '52')) {
        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : '';
    }
    if (strlen($d) === 10) {
        return '52' . $d;
    }
    // Formas antiguas de marcar en México: 52, 521, 01, 044 y 045
    return preg_match('/^(?:52|521|01|044|045)(\d{10})$/', $d, $m) ? '52' . $m[1] : '';
}

/**
 * Guarda un prospecto si no existe.
 * Duplicado = mismo dominio propio, o mismo nombre y zona. Devuelve [id, es_nuevo].
 */
function insertar_lead(array $d): array
{
    $dominio = dominio_propio($d['url'] ?? '');
    $unico = $d['unico'] ?? ($d['zona'] ?? '');
    $clave = sha1(preg_replace('/[^a-z0-9]+/', '', sin_acentos($d['nombre'])) . '|' . preg_replace('/[^a-z0-9]+/', '', sin_acentos($unico)));

    $buscar = static fn () => consulta('SELECT id FROM leads WHERE clave_nombre = ? OR (dominio IS NOT NULL AND dominio = ?) LIMIT 1', [$clave, $dominio])->fetchColumn();
    if ($id = $buscar()) {
        return [(int) $id, false];
    }
    $campos = [
        'nombre' => $d['nombre'], 'telefono' => $d['telefono'] ?? '', 'correo' => $d['correo'] ?? '', 'url' => $d['url'] ?? '',
        'giro' => $d['giro'] ?? '', 'zona' => $d['zona'] ?? '', 'direccion' => $d['direccion'] ?? '',
        'calificacion' => $d['calificacion'] ?? null, 'resenas' => $d['resenas'] ?? 0, 'origen' => $d['origen'] ?? 'manual',
        'interes' => $d['interes'] ?? '', 'dominio' => $dominio, 'clave_nombre' => $clave, 'notas' => $d['notas'] ?? '',
    ];
    try {
        consulta('INSERT INTO leads (' . implode(', ', array_keys($campos)) . ') VALUES (' . implode(', ', array_fill(0, count($campos), '?')) . ')', array_values($campos));
        return [(int) bd()->lastInsertId(), true];
    } catch (PDOException $x) {
        // Otra petición lo guardó al mismo tiempo
        if ($x->getCode() === '23000' && ($id = $buscar())) {
            return [(int) $id, false];
        }
        throw $x;
    }
}

/** Filtros de la lista y de la exportación: devuelve [condición SQL, valores]. */
function filtros(array $q): array
{
    $si = ['1 = 1'];
    $v = [];
    $opp = ['web' => 'opp_web', 'm365' => 'opp_m365', 'mantenimiento' => 'opp_mantenimiento'][texto($q, 'oportunidad', 20)] ?? null;
    if ($opp) {
        $si[] = "$opp = 1";
    }
    if (in_array($p = texto($q, 'prioridad', 10), ['Alta', 'Media', 'Baja'], true)) {
        $si[] = 'prioridad = ?';
        $v[] = $p;
    }
    if (in_array($s = texto($q, 'estado', 12), ESTADOS, true)) {
        $si[] = 'estado = ?';
        $v[] = $s;
    }
    if (in_array($o = texto($q, 'origen', 10), ['places', 'csv', 'manual', 'web'], true)) {
        $si[] = 'origen = ?';
        $v[] = $o;
    }
    if (texto($q, 'seguimiento', 1) === '1') {
        $si[] = "proximo_contacto <= ? AND estado NOT IN ('Cerrado', 'Descartado')";
        $v[] = date('Y-m-d');
    }
    if (($t = texto($q, 'texto', 80)) !== '') {
        $si[] = '(nombre LIKE ? OR giro LIKE ? OR zona LIKE ? OR url LIKE ? OR telefono LIKE ? OR correo LIKE ? OR notas LIKE ?)';
        array_push($v, ...array_fill(0, 7, '%' . addcslashes($t, '%_\\') . '%'));
    }
    return [implode(' AND ', $si), $v];
}

// Primero quien ya escribió desde el sitio y sigue pendiente; después, por puntaje
const ORDEN = "(origen = 'web' AND estado = 'Pendiente') DESC, puntaje DESC, id DESC";
