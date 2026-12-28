<?php
/**
 * Plugin Name: BoranOS.py → Prospector TI
 * Description: Copia al panel api.boranos-py.com cada contacto que guarda "BoranOS.py Leads" (formularios y chat).
 * Version: 1.0.0
 *
 * Va en tienda/wp-content/mu-plugins/. Si el panel falla, el contacto ya quedó en WordPress y el aviso por correo se envía igual.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WordPress guarda los datos del lead antes de este aviso
add_action( 'save_post_bo_lead', function ( $id, $post, $update ) {
	$archivo = dirname( ABSPATH, 2 ) . '/prospector-data/config.local.php';
	if ( $update || ! is_readable( $archivo ) ) {
		return;
	}
	$config = include $archivo;
	if ( empty( $config['clave_web'] ) ) {
		return;
	}
	$datos = array();
	foreach ( array( 'servicio', 'tema', 'detalle', 'nombre', 'contacto', 'pagina', 'origen' ) as $campo ) {
		$datos[ $campo ] = (string) get_post_meta( $id, $campo, true );
	}
	if ( '' === $datos['nombre'] ) {
		return;
	}
	$r = wp_remote_post( 'https://api.boranos-py.com/api/lead_web.php', array(
		'timeout' => 5,
		'headers' => array( 'Content-Type' => 'application/json', 'X-Clave-Web' => $config['clave_web'] ),
		'body'    => wp_json_encode( $datos ),
	) );
	if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
		error_log( '[prospector] No se copió el lead ' . $id . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_response_code( $r ) ) );
	}
}, 10, 3 );
