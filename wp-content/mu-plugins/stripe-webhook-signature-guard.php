<?php
/**
 * Plugin Name: Stripe Webhook – Verificación de firma (UMP)
 * Description: Ultimate Membership Pro 13.7.5.2 no verifica la firma de los webhooks de Stripe Connect. Este plugin rechaza cualquier petición a ihc_action=stripe_connect sin una firma válida de Stripe de menos de 5 minutos. Se ejecuta antes de que cargue UMP.
 * Version: 1.2
 *
 * Configuración (en wp-config.php, antes de "That's all, stop editing!"):
 *   define( 'STRIPE_UMP_WEBHOOK_SECRETS', 'whsec_xxxxxxxx' );
 * Varios secrets (p. ej. durante una rotación) separados por comas.
 */

defined( 'ABSPATH' ) || exit;

( function () {
	// UMP lee ihc_action de la query string (pasándolo por sanitize_text_field(), que quita
	// espacios, saltos de línea, etiquetas y octetos %xx) y, vía query vars de WordPress,
	// también de $_POST. Se normaliza igual y se activa ante cualquier valor que contenga
	// "stripe_connect", para que ninguna variante de la URL se salte la verificación.
	$is_webhook = false;
	foreach ( array( $_GET['ihc_action'] ?? null, $_POST['ihc_action'] ?? null ) as $value ) {
		if ( ! is_string( $value ) ) {
			continue;
		}
		$value = wp_unslash( $value );
		if ( false !== stripos( $value, 'stripe_connect' ) || false !== stripos( sanitize_text_field( $value ), 'stripe_connect' ) ) {
			$is_webhook = true;
			break;
		}
	}
	if ( ! $is_webhook ) {
		return;
	}

	$deny = function ( $reason ) {
		error_log( '[stripe-webhook-guard] Rechazado: ' . $reason . ' ip=' . ( $_SERVER['REMOTE_ADDR'] ?? '?' ) );
		if ( ! headers_sent() ) {
			http_response_code( 400 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: no-store' );
		}
		exit( 'Invalid webhook' );
	};

	// Stripe solo envía POST. Cualquier otro método se rechaza (UMP lee php://input sin mirar el método).
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$deny( 'método ' . ( $_SERVER['REQUEST_METHOD'] ?? '?' ) );
	}

	// Sin secret configurado se falla en cerrado: mejor que Stripe reintente
	// a aceptar peticiones sin verificar.
	if ( ! defined( 'STRIPE_UMP_WEBHOOK_SECRETS' ) || '' === trim( STRIPE_UMP_WEBHOOK_SECRETS ) ) {
		$deny( 'STRIPE_UMP_WEBHOOK_SECRETS no está definido en wp-config.php' );
	}
	$secrets = array_filter( array_map( 'trim', explode( ',', STRIPE_UMP_WEBHOOK_SECRETS ) ) );

	// Cabecera: Stripe-Signature: t=<timestamp>,v1=<firma>[,v1=<firma>...]
	$timestamp = null;
	$sigs      = array();
	foreach ( explode( ',', $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '' ) as $part ) {
		$kv = explode( '=', trim( $part ), 2 );
		if ( 2 !== count( $kv ) ) {
			continue;
		}
		if ( 't' === $kv[0] ) {
			$timestamp = $kv[1];
		} elseif ( 'v1' === $kv[0] ) {
			$sigs[] = $kv[1];
		}
	}
	if ( null === $timestamp || ! ctype_digit( $timestamp ) || ! $sigs ) {
		$deny( 'falta la cabecera Stripe-Signature o está mal formada' );
	}

	// Tolerancia de 5 minutos (la misma que usan las librerías oficiales de Stripe):
	// un evento capturado no se puede reenviar más tarde.
	if ( abs( time() - (int) $timestamp ) > 300 ) {
		$deny( 'firma caducada (timestamp fuera de tolerancia)' );
	}

	// php://input se puede volver a leer después, así que UMP sigue recibiendo el cuerpo intacto.
	$payload = file_get_contents( 'php://input' );
	foreach ( $secrets as $secret ) {
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return; // Firma válida: la petición sigue su curso hacia UMP.
			}
		}
	}

	$deny( 'firma no válida' );
} )();
