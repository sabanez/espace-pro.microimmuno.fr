<?php
/**
 * Plugin Name: UMP – Validación condicional de "otros_profesionales"
 * Description: Si "prefession" = "Thérapeute", el campo "otros_profesionales" debe tener un valor distinto de "---". Validación en cliente (UX) + guardia en servidor.
 * Version:     1.0.0
 * Author:      Labolife
 *
 * Instalar en: wp-content/mu-plugins/ump-otros-profesionales.php
 */

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------------------
 * Configuración
 * ------------------------------------------------------------------------- */
const LBL_UMP_CTRL_FIELD   = 'prefession';          // meta key EXACTA del select de control
const LBL_UMP_CTRL_VALUE   = 'Thérapeute';          // value EXACTO de la opción (no el label)
const LBL_UMP_TARGET_FIELD = 'otros_profesionales'; // meta key del select condicional
const LBL_UMP_EMPTY_VALUE  = '---';                 // valor de la opción por defecto
const LBL_UMP_ERROR_MSG    = 'Veuillez sélectionner une option dans le champ « Autres professionnels ».';

/* ---------------------------------------------------------------------------
 * Regla de validación (compartida)
 * ------------------------------------------------------------------------- */
function lbl_ump_otros_is_invalid( array $data ): bool {
	if ( ! isset( $data[ LBL_UMP_CTRL_FIELD ] ) ) {
		return false;
	}

	$ctrl = trim( sanitize_text_field( wp_unslash( $data[ LBL_UMP_CTRL_FIELD ] ) ) );
	if ( $ctrl !== LBL_UMP_CTRL_VALUE ) {
		return false;
	}

	$target = isset( $data[ LBL_UMP_TARGET_FIELD ] )
		? trim( sanitize_text_field( wp_unslash( $data[ LBL_UMP_TARGET_FIELD ] ) ) )
		: '';

	return ( '' === $target || LBL_UMP_EMPTY_VALUE === $target );
}

/* ---------------------------------------------------------------------------
 * Guardia en servidor
 * Se ejecuta antes de que UMP procese el formulario (plugins_loaded, prioridad 0;
 * los mu-plugins cargan antes que los plugins). Solo actúa en POST del frontend
 * que contengan el formulario completo, para no interferir con validaciones
 * AJAX campo a campo ni con wp-admin.
 * ------------------------------------------------------------------------- */
add_action( 'plugins_loaded', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( is_admin() && ! wp_doing_ajax() ) {
		return; // edición de usuarios en wp-admin: no bloquear al administrador
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- solo lectura para validar; UMP gestiona su nonce.
	$post = $_POST;

	// Solo envíos de formulario completo (evita romper checks AJAX de un único campo).
	$is_full_form = isset( $post[ LBL_UMP_TARGET_FIELD ] ) || isset( $post['user_email'] );
	if ( ! $is_full_form || ! lbl_ump_otros_is_invalid( $post ) ) {
		return;
	}

	if ( wp_doing_ajax() ) {
		wp_send_json_error( array( 'message' => LBL_UMP_ERROR_MSG ), 422 );
	}

	wp_die(
		esc_html( LBL_UMP_ERROR_MSG ),
		esc_html__( 'Error' ),
		array( 'response' => 422, 'back_link' => true )
	);
}, 0 );

/* ---------------------------------------------------------------------------
 * Validación en cliente (lo que verá el usuario en el 99 % de los casos)
 * Escucha en fase de captura para adelantarse a los handlers de UMP.
 * ------------------------------------------------------------------------- */
add_action( 'wp_footer', function () {
	$cfg = array(
		'ctrl'   => LBL_UMP_CTRL_FIELD,
		'val'    => LBL_UMP_CTRL_VALUE,
		'target' => LBL_UMP_TARGET_FIELD,
		'empty'  => LBL_UMP_EMPTY_VALUE,
		'msg'    => LBL_UMP_ERROR_MSG,
	);
	?>
<script>
(function () {
	var C = <?php echo wp_json_encode( $cfg ); ?>;
	var ERR_ID = 'lbl-otros-profesionales-error';

	function field(form, name) { return form.querySelector('[name="' + name + '"]'); }

	function isInvalid(form) {
		var c = field(form, C.ctrl), t = field(form, C.target);
		if (!c || !t) return false;
		if ((c.value || '').trim() !== C.val) return false;
		var v = (t.value || '').trim();
		return v === '' || v === C.empty;
	}

	function showError(form) {
		var t = field(form, C.target);
		var e = document.getElementById(ERR_ID);
		if (!e) {
			e = document.createElement('div');
			e.id = ERR_ID;
			e.setAttribute('role', 'alert');
			e.style.color = '#c00';
			e.style.marginTop = '4px';
			e.textContent = C.msg;
			t.parentNode.appendChild(e);
		}
		t.setAttribute('aria-invalid', 'true');
		t.scrollIntoView({ block: 'center' });
		t.focus();
	}

	function clearError(form) {
		var e = document.getElementById(ERR_ID);
		if (e) e.remove();
		var t = field(form, C.target);
		if (t) t.removeAttribute('aria-invalid');
	}

	function guard(ev) {
		var form = ev.target.closest && ev.target.closest('form');
		if (!form || !field(form, C.ctrl)) return;
		if (isInvalid(form)) {
			ev.preventDefault();
			ev.stopImmediatePropagation();
			showError(form);
		}
	}

	// Submit normal + clic en el botón (UMP puede enviar por JS con form.submit(),
	// que no dispara el evento submit).
	document.addEventListener('submit', guard, true);
	document.addEventListener('click', function (ev) {
		if (ev.target.closest && ev.target.closest('button[type="submit"], input[type="submit"]')) guard(ev);
	}, true);

	document.addEventListener('change', function (ev) {
		var n = ev.target && ev.target.name;
		if (n !== C.ctrl && n !== C.target) return;
		var form = ev.target.closest('form');
		if (form && !isInvalid(form)) clearError(form);
	});
})();
</script>
	<?php
}, 100 );
