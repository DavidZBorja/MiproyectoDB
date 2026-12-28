<?php
/** Textos legibles de la auditoría y mensaje de WhatsApp según lo que se encontró. */
declare(strict_types=1);

const TEXTO_WEB = [
    '' => 'Sin auditar', 'no_aplica' => 'Sin sitio indicado', 'sin_web' => 'Sin sitio web', 'redes' => 'Solo redes o directorios', 'ok' => 'Sitio correcto',
    'sin_https' => 'Sin HTTPS', 'ssl_invalido' => 'Certificado con error', 'sin_redireccion' => 'HTTP no redirige a HTTPS', 'caida' => 'Sitio caído', 'no_verificado' => 'No se pudo verificar',
];
const TEXTO_CORREO = [
    '' => 'Sin auditar', 'no_aplica' => 'Sin dominio indicado', 'sin_dominio' => 'Sin dominio propio', 'sin_mx' => 'Dominio sin correo', 'm365' => 'Microsoft 365', 'google' => 'Google Workspace',
    'otro' => 'Correo en hosting u otro servidor', 'no_verificado' => 'No se pudo verificar',
];

function mensaje_whatsapp(array $l, string $firma): string
{
    $firma = $firma !== '' ? $firma : 'BoranOS.py';
    // Quien ya escribió desde el sitio espera respuesta, no una presentación
    if ($l['origen'] === 'web') {
        $tema = ['web' => 'tu sitio web o sistema', 'm365' => 'Microsoft 365 u Odoo', 'mantenimiento' => 'la reparación o mantenimiento de tu equipo'][$l['interes']] ?? 'tu solicitud';
        return "Hola {$l['nombre']}, soy $firma. Recibí tu mensaje desde boranos-py.com sobre $tema. ¿Me cuentas un poco más para ayudarte?";
    }

    $sitio = (string) preg_replace('/^www\./', '', (string) parse_url($l['url'], PHP_URL_HOST));
    $web = [
        'sin_web' => 'busqué el sitio web de su negocio y no lo encontré. Puedo ayudarles a tener una página propia para que más clientes los encuentren y les escriban',
        'redes' => 'vi que se anuncian en redes o directorios, pero no encontré un sitio web propio. Puedo ayudarles a tener uno para que más clientes los encuentren en Google',
        'caida' => "intenté entrar a su sitio $sitio y no cargó. Puedo ayudarles a revisarlo y dejarlo funcionando",
        'ssl_invalido' => "al revisar su sitio $sitio encontré un problema con el certificado de seguridad, y el navegador puede mostrar una advertencia a sus clientes. Puedo ayudarles a corregirlo",
        'sin_https' => "noté que su sitio $sitio abre sin conexión segura (HTTPS), y el navegador puede marcarlo como \"No seguro\". Puedo ayudarles a corregirlo",
        'sin_redireccion' => "noté que su sitio $sitio también abre en su versión sin conexión segura, sin pasar a HTTPS. Es un ajuste sencillo y puedo ayudarles",
    ][$l['web_estado']] ?? '';
    $correo = [
        'otro' => 'su correo no está en Microsoft 365. Puedo ayudarles a migrarlo sin perder mensajes, con más seguridad y herramientas como Teams y OneDrive',
        'sin_mx' => 'su dominio no tiene correo configurado. Puedo ayudarles a tener cuentas con el nombre de su empresa en Microsoft 365',
        'sin_dominio' => 'no encontré un correo con dominio propio. Puedo ayudarles a tener cuentas con el nombre de su empresa en Microsoft 365',
    ][$l['correo_estado']] ?? '';

    $oferta = '¿Les gustaría un diagnóstico sin costo?';
    if ($web !== '') {
        $cuerpo = ucfirst($web) . '.' . ($l['opp_m365'] ? ' También los puedo apoyar con su correo empresarial en Microsoft 365.' : '');
    } elseif ($l['opp_m365'] && $correo !== '') {
        $cuerpo = 'Noté que ' . $correo . '.';
    } elseif ($l['opp_mantenimiento']) {
        $oferta = '¿Les gustaría una cotización para sus equipos?';   // la revisión de equipos sí tiene costo
        $cuerpo = 'Ayudo a negocios como el suyo con el mantenimiento de sus computadoras: limpieza, equipos lentos, respaldos y soporte.';
    } else {
        $cuerpo = 'Ayudo a negocios con sitios web, Microsoft 365 y mantenimiento de equipos de cómputo.';
    }
    return "Hola, buen día. Soy $firma. Me dirijo a {$l['nombre']}.\n\n$cuerpo\n\n$oferta Si prefieren que no les escriba, díganme y con gusto los retiro de mi lista.";
}

/** Agrega a la fila lo que necesita la interfaz. */
function presentar(array $l, string $firma): array
{
    $l['web_texto'] = TEXTO_WEB[$l['web_estado']] ?? $l['web_estado'];
    $l['correo_texto'] = TEXTO_CORREO[$l['correo_estado']] ?? $l['correo_estado'];
    $n = numero_whatsapp($l['telefono']);
    $l['whatsapp'] = $n === '' ? '' : "https://wa.me/$n?text=" . rawurlencode(mensaje_whatsapp($l, $firma));
    unset($l['clave_nombre']);
    return $l;
}
