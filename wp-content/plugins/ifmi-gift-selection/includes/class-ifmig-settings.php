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
            // Un regalo por línea: "clave|Etiqueta" o "clave|Etiqueta|stock". Sin stock = ilimitado.
            // La clave no debe cambiar una vez en uso.
            'gifts'        => "regalo_1|Cadeau 1\nregalo_2|Cadeau 2\nregalo_3|Cadeau 3",
            // IDs de membresía (UMP) que dan derecho a regalo, separados por comas. Vacío = todas.
            'levels'       => '',
            // Recordatorio: días sin elegir antes de cada aviso (0 = desactivado) y máximo de avisos.
            'reminder_days' => 7,
            'reminder_max'  => 2,
            // 1 = un único regalo por usuario en toda su vida (las renovaciones no generan otro).
            'one_per_user' => 0,
            // ID de la página que contiene el shortcode [ifmi_gift_form].
            'form_page_id' => 0,
            // Destinatarios del aviso interno (separados por comas). Vacío = email del administrador.
            'notify_to'    => '',
        );
    }

    public static function all()
    {
        return wp_parse_args((array) get_option(self::OPTION, array()), self::defaults());
    }

    public static function get($key)
    {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    /** @return array clave => array('label' => string, 'stock' => int|null)  (null = ilimitado) */
    public static function gift_defs()
    {
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get('gifts')) as $line) {
            $parts = array_map('trim', explode('|', $line, 3));
            if (count($parts) >= 2 && $parts[0] !== '' && $parts[1] !== '') {
                $stock = (isset($parts[2]) && $parts[2] !== '' && ctype_digit($parts[2])) ? (int) $parts[2] : null;
                $out[sanitize_key($parts[0])] = array('label' => $parts[1], 'stock' => $stock);
            }
        }
        return apply_filters('ifmig_gift_defs', $out);
    }

    /** @return array clave => etiqueta */
    public static function gifts()
    {
        return wp_list_pluck(self::gift_defs(), 'label');
    }

    /** Unidades restantes de un regalo (null = ilimitado). */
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
