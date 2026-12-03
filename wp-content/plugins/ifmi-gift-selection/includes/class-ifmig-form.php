<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shortcode [ifmi_gift_form]: elección de regalo + dirección (autorrellenada desde la ficha del usuario).
 */
class IFMIG_Form
{
    const ACTION = 'ifmig_submit';

    public static function init()
    {
        add_shortcode('ifmi_gift_form', array(__CLASS__, 'render'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
        // No hay admin_post_nopriv_: solo usuarios logueados.
    }

    /** Campos del formulario: clave => [etiqueta, obligatorio, tipo] */
    public static function fields()
    {
        return array(
            'first_name' => array('Prénom', true, 'text'),
            'last_name'  => array('Nom', true, 'text'),
            'addr1'      => array('Adresse', true, 'text'),
            'addr2'      => array('Complément d\'adresse', false, 'text'),
            'zip'        => array('Code postal', true, 'text'),
            'city'       => array('Ville', true, 'text'),
            'country'    => array('Pays', true, 'text'),
            'phone'      => array('Téléphone (pour le transporteur)', false, 'text'),
        );
    }

    /** Valores iniciales: ficha del usuario (meta UMP/WP). */
    private static function prefill($uid)
    {
        $values = array();
        foreach (IFMIG_Settings::address_meta_map() as $field => $meta_key) {
            $v = $meta_key ? get_user_meta($uid, $meta_key, true) : '';
            $values[$field] = is_scalar($v) ? (string) $v : '';
        }
        // UMP guarda el país como código ISO: se muestra el nombre (editable por el usuario).
        if (!empty($values['country']) && function_exists('ihc_get_countries')) {
            $countries = ihc_get_countries();
            $code      = strtoupper($values['country']);
            if (isset($countries[$code])) {
                $values['country'] = $countries[$code];
            }
        }
        return $values;
    }

    public static function render()
    {
        if (!is_user_logged_in()) {
            return '<div class="ifmig-notice">Veuillez vous connecter pour choisir votre cadeau.</div>';
        }
        $uid     = get_current_user_id();
        $req_id  = isset($_GET['req']) ? absint($_GET['req']) : 0;
        $out     = '';
        $status  = isset($_GET['ifmig']) ? sanitize_key($_GET['ifmig']) : '';

        if ($status === 'ok') {
            return '<div class="ifmig-notice">Merci ! Votre choix a bien été enregistré, vous recevrez un email de confirmation.</div>';
        }

        $request = IFMIG_DB::get_pending_for_user($uid, $req_id);
        if (!$request && $req_id) {
            $request = IFMIG_DB::get_pending_for_user($uid); // el enlace era de otra solicitud: se usa la más antigua pendiente
        }
        if (!$request) {
            return '<div class="ifmig-notice">Vous n\'avez aucun cadeau en attente de choix.</div>';
        }

        wp_enqueue_style('ifmig', IFMIG_URL . 'assets/style.css', array(), IFMIG_VERSION);

        if ($status === 'stock') {
            $out .= '<div class="ifmig-notice ifmig-error">Ce cadeau n\'est malheureusement plus disponible. Veuillez en choisir un autre.</div>';
        } elseif ($status === 'error') {
            $out .= '<div class="ifmig-notice ifmig-error">Veuillez choisir un cadeau et compléter les champs obligatoires.</div>';
        }

        // Lo que el usuario escribió en un envío fallido tiene prioridad sobre la ficha.
        $values = self::prefill($uid);
        $flash  = get_transient('ifmig_flash_' . $uid);
        if (is_array($flash)) {
            $values = array_merge($values, $flash['values']);
            $chosen = $flash['gift'];
            delete_transient('ifmig_flash_' . $uid);
        } else {
            $chosen = '';
        }

        $out .= '<form class="ifmig-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        $out .= '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        $out .= '<input type="hidden" name="request_id" value="' . (int) $request->id . '">';
        $out .= wp_nonce_field(self::ACTION . $request->id, '_wpnonce', true, false);

        $out .= '<fieldset class="ifmig-gifts"><legend><strong>Votre cadeau</strong></legend><div class="ifmig-gift-grid">';
        $defs = IFMIG_Settings::gift_defs();
        foreach (IFMIG_Settings::gifts() as $key => $label) {
            $soldout = IFMIG_Settings::remaining($key) === 0;
            $img     = IFMIG_Settings::gift_image_url($key);
            $out    .= sprintf(
                '<label class="ifmig-gift%s"><input type="radio" name="gift" value="%s" required %s %s>%s<span class="ifmig-gift-name">%s%s</span>%s</label>',
                $soldout ? ' is-soldout' : '',
                esc_attr($key), checked($chosen, $key, false), disabled($soldout, true, false),
                $img ? '<img src="' . esc_url($img) . '" alt="">' : '',
                esc_html($label), $soldout ? ' <em>(épuisé)</em>' : '',
                $defs[$key]['desc'] !== '' ? '<span class="ifmig-gift-desc">' . esc_html($defs[$key]['desc']) . '</span>' : ''
            );
        }
        $out .= '</div></fieldset><fieldset><legend><strong>Adresse de livraison</strong></legend>';
        foreach (self::fields() as $key => $def) {
            $out .= sprintf(
                '<div class="ifmig-row"><label for="ifmig-%1$s">%2$s%3$s</label><input type="text" id="ifmig-%1$s" name="%1$s" value="%4$s" %5$s></div>',
                esc_attr($key), esc_html($def[0]), $def[1] ? ' *' : '', esc_attr($values[$key] ?? ''), $def[1] ? 'required' : ''
            );
        }
        $out .= '</fieldset>';
        $out .= '<p class="ifmig-row"><label><input type="checkbox" name="consent" value="1" required> J\'accepte que ces données soient utilisées uniquement pour l\'envoi de mon cadeau. *</label></p>';
        $out .= '<p><button type="submit">Valider mon choix</button></p></form>';
        return $out;
    }

    public static function handle()
    {
        if (!is_user_logged_in()) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        $uid = get_current_user_id();
        $id  = isset($_POST['request_id']) ? absint($_POST['request_id']) : 0;
        check_admin_referer(self::ACTION . $id);

        $back = IFMIG_Settings::form_url($id) ?: home_url('/');

        $gift  = isset($_POST['gift']) ? sanitize_key(wp_unslash($_POST['gift'])) : '';
        $data  = array();
        $valid = isset(IFMIG_Settings::gifts()[$gift]) && !empty($_POST['consent']);
        foreach (self::fields() as $key => $def) {
            $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
            if ($def[1] && $val === '') {
                $valid = false;
            }
            $data[$key] = $val;
        }

        if (!$valid) {
            set_transient('ifmig_flash_' . $uid, array('values' => $data, 'gift' => $gift), 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect(add_query_arg('ifmig', 'error', $back));
            exit;
        }

        $request = IFMIG_DB::get_pending_for_user($uid, $id);
        $result  = $request ? IFMIG_DB::save_choice($id, $uid, $data + array('gift_key' => $gift)) : 'fail';
        if ($result !== 'ok') {
            // Se conservan los datos escritos para no obligar a rellenar de nuevo.
            set_transient('ifmig_flash_' . $uid, array('values' => $data, 'gift' => ''), 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect(add_query_arg('ifmig', $result === 'stock' ? 'stock' : 'error', $back));
            exit;
        }

        self::notify($uid, IFMIG_DB::get($id));
        wp_safe_redirect(add_query_arg('ifmig', 'ok', remove_query_arg('req', $back)));
        exit;
    }

    private static function notify($uid, $row)
    {
        $user  = get_userdata($uid);
        $gifts = IFMIG_Settings::gift_labels_all();
        $label = $gifts[$row->gift_key] ?? $row->gift_key;
        $addr  = trim("{$row->first_name} {$row->last_name}\n{$row->addr1}\n{$row->addr2}\n{$row->zip} {$row->city}\n{$row->country}\n{$row->phone}");

        if ($user) {
            wp_mail($user->user_email, 'Votre choix de cadeau',
                "Bonjour,\n\nNous avons bien enregistré votre choix : {$label}\n\nAdresse de livraison :\n{$addr}\n\nCordialement,\nL'équipe IFMi");
        }
        $to = IFMIG_Settings::get('notify_to') ?: get_option('admin_email');
        wp_mail(array_map('trim', explode(',', $to)), 'Nouveau choix de cadeau IFMi',
            "Médecin : " . ($user ? $user->user_email : "#{$uid}") . "\nCadeau : {$label}\nAdhésion/renouvellement {$row->period_year} (niveau {$row->level_id}, commande {$row->order_id})\n\n{$addr}");
    }
}
