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
            // Un regalo por línea con formato "clave|Etiqueta". La clave no debe cambiar una vez en uso.
            'gifts'        => "regalo_1|Cadeau 1\nregalo_2|Cadeau 2\nregalo_3|Cadeau 3",
            // IDs de membresía (UMP) que dan derecho a regalo, separados por comas. Vacío = todas.
            'levels'       => '',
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

    /** @return array clave => etiqueta */
    public static function gifts()
    {
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get('gifts')) as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                $out[sanitize_key($parts[0])] = $parts[1];
            }
        }
        return apply_filters('ifmig_gifts', $out);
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
