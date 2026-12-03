<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Disparador (pago confirmado de UMP), email al médico y aviso discreto (banner) mientras hay regalo pendiente.
 */
class IFMIG_Trigger
{
    public static function init()
    {
        // Se dispara en altas Y renovaciones: UMP genera un pedido por cada pago.
        add_action('ihc_payment_completed', array(__CLASS__, 'on_payment_completed'), 20, 4);
        // Reembolso en UMP: se anula la solicitud si aún no se ha enviado (libera el stock).
        add_action('ihc_action_payments_after_refund', array(__CLASS__, 'on_refund'), 20, 2);
        add_action('wp_body_open', array(__CLASS__, 'render_banner'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'));
    }

    public static function on_payment_completed($uid, $lid, $level_data = null, $order_id = 0)
    {
        $uid = (int) $uid;
        $lid = (int) $lid;
        if (!$uid || !self::is_eligible($uid, $lid)) {
            return;
        }
        $id = IFMIG_DB::create_pending($uid, $lid, (int) $order_id);
        if ($id) { // solo si es nueva: evita emails duplicados si el hook se repite
            self::email_user($uid, $id);
        }
    }

    public static function on_refund($uid, $lid)
    {
        $row = IFMIG_DB::latest_for_user_level((int) $uid, (int) $lid);
        if (!$row) {
            return;
        }
        if (in_array($row->status, array('pending', 'chosen'), true)) {
            IFMIG_DB::set_status((int) $row->id, array('pending', 'chosen'), 'cancelled', array('cancelled_at' => current_time('mysql')));
            return;
        }
        // Ya enviado: no se puede anular; se avisa al equipo para que decida.
        IFMIG_Emails::send('refund', IFMIG_Emails::team(), IFMIG_Emails::vars((int) $uid, $row));
    }

    private static function is_eligible($uid, $lid)
    {
        $levels   = IFMIG_Settings::level_ids();
        $eligible = !$levels || in_array($lid, $levels, true);
        return (bool) apply_filters('ifmig_is_eligible', $eligible, $uid, $lid);
    }

    public static function email_user($uid, $request_id, $reminder = false)
    {
        $user = get_userdata($uid);
        $row  = IFMIG_DB::get($request_id);
        if (!$user || !$row || !IFMIG_Settings::form_url($request_id)) {
            return false;
        }
        return IFMIG_Emails::send($reminder ? 'reminder' : 'invite', $user->user_email, IFMIG_Emails::vars($uid, $row));
    }

    public static function enqueue()
    {
        if (is_user_logged_in() && IFMIG_DB::get_pending_for_user_cached(get_current_user_id())) {
            wp_enqueue_style('ifmig', IFMIG_URL . 'assets/style.css', array(), IFMIG_VERSION);
        }
    }

    public static function render_banner()
    {
        if (!is_user_logged_in()) {
            return;
        }
        $uid     = get_current_user_id();
        $pending = IFMIG_DB::get_pending_for_user_cached($uid);
        $url     = $pending ? IFMIG_Settings::form_url($pending->id) : '';
        if (!$url) {
            return;
        }
        $page_id = (int) IFMIG_Settings::get('form_page_id');
        if ($page_id && is_page($page_id)) {
            return;
        }
        printf(
            '<div class="ifmig-banner" role="status">Un cadeau vous attend ! <a href="%s">Choisir mon cadeau</a></div>',
            esc_url($url)
        );
    }
}
