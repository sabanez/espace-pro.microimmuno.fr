<?php
/**
 * Plugin Name: UMP – Excepción webhook Stripe Connect
 * Description: Permite que Stripe llegue a /?ihc_action=stripe_connect sin ser redirigido a /connexion/. El resto del sitio sigue siendo privado.
 * Version: 1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * ¿Es esta petición el webhook de Stripe Connect de Ultimate Membership Pro?
 * Solo POST y solo con ihc_action=stripe_connect.
 */
function lbl_is_ump_stripe_webhook() {
	return isset( $_GET['ihc_action'] )
		&& 'stripe_connect' === $_GET['ihc_action']
		&& 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
}

/**
 * Anula la redirección al login (la hace UMP para visitantes anónimos)
 * únicamente para la petición del webhook.
 */
add_filter( 'wp_redirect', function ( $location ) {
	if ( lbl_is_ump_stripe_webhook() && ! is_user_logged_in() ) {
		return false;
	}
	return $location;
}, PHP_INT_MAX );

/**
 * Red de seguridad: si el manejador del webhook no ha terminado la petición
 * antes de llegar aquí, no mostramos la página privada. Respondemos 400
 * para que Stripe marque el evento como fallido y lo reintente.
 */
add_action( 'template_redirect', function () {
	if ( lbl_is_ump_stripe_webhook() && ! is_user_logged_in() ) {
		status_header( 400 );
		nocache_headers();
		exit( 'Webhook not processed' );
	}
}, PHP_INT_MAX );
