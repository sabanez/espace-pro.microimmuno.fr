<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ajustes del plugin (una sola option) y mapa de campos de la ficha de cliente.
 */
class IFMIG_Settings
{
    const OPTION = 'ifmig_settings';

    public static function defaults()
    {
        return array(
            // Lista de regalos (se edita en Ajustes). Cada uno: key, label, desc, image (ID adjunto),
            // stock ('' = ilimitado), active (1/0). La clave no cambia nunca una vez creada.
            'gifts'        => array(
                array('key' => 'regalo_1', 'label' => 'Cadeau 1', 'desc' => '', 'image' => 0, 'stock' => '', 'active' => 1),
                array('key' => 'regalo_2', 'label' => 'Cadeau 2', 'desc' => '', 'image' => 0, 'stock' => '', 'active' => 1),
                array('key' => 'regalo_3', 'label' => 'Cadeau 3', 'desc' => '', 'image' => 0, 'stock' => '', 'active' => 1),
            ),
            // IDs de membresía (UMP) que dan derecho a regalo, separados por comas. Vacío = todas.
            'levels'       => '',
            // Recordatorio: días sin elegir antes de cada aviso (0 = desactivado) y máximo de avisos.
            'reminder_days' => 7,
            'reminder_max'  => 2,
            // Límite de regalos: 'none' (uno por pago), 'year' (uno por usuario y año natural, aunque
            // cambie de nivel o pague dos veces) o 'user' (uno por usuario en toda su vida).
            'limit'        => 'year',
            // Días tras el envío (o anulación) tras los cuales se borra la dirección. 0 = no borrar.
            'retention_days' => 180,
            // Plantillas de email personalizadas: id => array(subject, body). Vacío = plantilla de fábrica.
            'emails'       => array(),
            // ID de la página que contiene el shortcode [ifmi_gift_form].
            'form_page_id' => 0,
            // Destinatarios del aviso interno (separados por comas). Vacío = email del administrador.
            'notify_to'    => '',
            // Modo de prueba: solo los emails de la lista generan solicitud, ven el banner y reciben avisos.
            // Activado por defecto para que instalar el plugin no afecte a médicos reales.
            'test_mode'    => 1,
            'test_emails'  => '',
        );
    }

    public static function all()
    {
        $stored = (array) get_option(self::OPTION, array());
        // Migración del ajuste antiguo (checkbox "un regalo por usuario").
        if (!isset($stored['limit']) && !empty($stored['one_per_user'])) {
            $stored['limit'] = 'user';
        }
        return wp_parse_args($stored, self::defaults());
    }

    public static function get($key)
    {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    /**
     * Regalos configurados (activos e inactivos), en orden.
     * @return array clave => array('label','desc','image','stock' (int|null),'active' (bool))
     */
    public static function gift_defs()
    {
        $raw = self::get('gifts');
        if (is_string($raw)) { // formato antiguo (v0.1/0.2): "clave|Etiqueta|stock" por línea
            $raw = self::parse_legacy($raw);
        }
        $out = array();
        foreach ((array) $raw as $g) {
            $key   = isset($g['key']) ? sanitize_key($g['key']) : '';
            $label = isset($g['label']) ? trim((string) $g['label']) : '';
            if ($key === '' || $label === '') {
                continue;
            }
            $stock = (isset($g['stock']) && $g['stock'] !== '' && ctype_digit((string) $g['stock'])) ? (int) $g['stock'] : null;
            $out[$key] = array(
                'label'  => $label,
                'desc'   => isset($g['desc']) ? (string) $g['desc'] : '',
                'image'  => isset($g['image']) ? (int) $g['image'] : 0,
                'stock'  => $stock,
                'active' => !isset($g['active']) || !empty($g['active']),
            );
        }
        return apply_filters('ifmig_gift_defs', $out);
    }

    private static function parse_legacy($text)
    {
        $rows = array();
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $p = array_map('trim', explode('|', $line, 3));
            if (count($p) >= 2 && $p[0] !== '' && $p[1] !== '') {
                $rows[] = array('key' => $p[0], 'label' => $p[1], 'stock' => $p[2] ?? '', 'active' => 1);
            }
        }
        return $rows;
    }

    /** Regalos que se pueden elegir ahora: clave => etiqueta. */
    public static function gifts()
    {
        $out = array();
        foreach (self::gift_defs() as $key => $d) {
            if ($d['active']) {
                $out[$key] = $d['label'];
            }
        }
        return $out;
    }

    /** Etiquetas de todos los regalos, también inactivos (histórico, admin y CSV). */
    public static function gift_labels_all()
    {
        return wp_list_pluck(self::gift_defs(), 'label');
    }

    public static function gift_image_url($key, $size = 'medium')
    {
        $defs = self::gift_defs();
        return !empty($defs[$key]['image']) ? (string) wp_get_attachment_image_url($defs[$key]['image'], $size) : '';
    }

    /** @return string[] emails autorizados en modo de prueba, en minúsculas */
    public static function test_emails()
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', strtolower((string) self::get('test_emails'))))));
    }

    /** Fuera del modo de prueba, todos. Dentro, solo los emails de la lista. */
    public static function user_allowed($uid)
    {
        if (!self::get('test_mode')) {
            return true;
        }
        $user = get_userdata($uid);
        return $user && in_array(strtolower($user->user_email), self::test_emails(), true);
    }

    /**
     * Membresías activas (según las fechas de UMP) que dan derecho a regalo.
     * @return int[]
     */
    public static function active_level_ids($uid)
    {
        if (!class_exists('\Indeed\Ihc\UserSubscriptions')) {
            return array();
        }
        $ids      = array_map('intval', array_keys((array) \Indeed\Ihc\UserSubscriptions::getAllForUser($uid, true)));
        $eligible = self::level_ids();
        return array_values($eligible ? array_intersect($ids, $eligible) : $ids);
    }

    /** ¿Puede este usuario elegir un regalo ahora? (modo de prueba + membresía activa) */
    public static function can_choose($uid)
    {
        return self::user_allowed($uid)
            && (bool) apply_filters('ifmig_has_active_membership', (bool) self::active_level_ids($uid), $uid);
    }

    /** ¿Queda al menos un regalo activo con unidades? */
    public static function any_gift_available()
    {
        foreach (array_keys(self::gifts()) as $key) {
            if (self::remaining($key) !== 0) {
                return true;
            }
        }
        return false;
    }

    /** Unidades restantes de un regalo este año (null = ilimitado). */
    public static function remaining($key)
    {
        $defs = self::gift_defs();
        if (!isset($defs[$key]) || $defs[$key]['stock'] === null) {
            return null;
        }
        return max(0, $defs[$key]['stock'] - IFMIG_DB::count_gift($key));
    }

    /** @return int[] vacío = todas las membresías */
    public static function level_ids()
    {
        $ids = array_filter(array_map('absint', explode(',', (string) self::get('levels'))));
        return array_values($ids);
    }

    /**
     * Campos de dirección: clave del formulario => meta key del usuario en UMP
     * (slugs de los campos de Ultimate Membership → Register Fields). Se pueden
     * ajustar con el filtro 'ifmig_address_meta_map'.
     */
    public static function address_meta_map()
    {
        return apply_filters('ifmig_address_meta_map', array(
            'first_name' => 'first_name',
            'last_name'  => 'last_name',
            'addr1'      => 'address',
            'addr2'      => '', // sin campo equivalente en UMP: queda vacío y editable
            'zip'        => 'zip',
            'city'       => 'city',
            'country'    => 'ihc_country', // UMP guarda el código ISO (p. ej. FR); el formulario lo convierte a nombre
            'phone'      => 'Numero_de_telephone',
        ));
    }

    public static function form_url($request_id = 0)
    {
        $page_id = (int) self::get('form_page_id');
        $url     = $page_id ? get_permalink($page_id) : '';
        if (!$url) {
            return '';
        }
        return $request_id ? add_query_arg('req', (int) $request_id, $url) : $url;
    }
}
