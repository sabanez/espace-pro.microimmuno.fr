<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin: listado con filtros, marcar como enviado, exportación CSV y ajustes.
 */
class IFMIG_Admin
{
    const CAP  = 'manage_options';
    const SLUG = 'ifmig';

    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('admin_post_ifmig_export', array(__CLASS__, 'export_csv'));
        add_action('admin_post_ifmig_ship', array(__CLASS__, 'ship'));
    }

    public static function menu()
    {
        add_menu_page('Cadeaux IFMi', 'Cadeaux IFMi', self::CAP, self::SLUG, array(__CLASS__, 'page_list'), 'dashicons-heart', 58);
        add_submenu_page(self::SLUG, 'Solicitudes', 'Solicitudes', self::CAP, self::SLUG, array(__CLASS__, 'page_list'));
        add_submenu_page(self::SLUG, 'Ajustes', 'Ajustes', self::CAP, 'ifmig-settings', array(__CLASS__, 'page_settings'));
    }

    private static function filters()
    {
        return array(
            'status' => isset($_GET['status']) ? sanitize_key($_GET['status']) : '',
            'gift'   => isset($_GET['gift']) ? sanitize_key($_GET['gift']) : '',
            'year'   => isset($_GET['year']) ? absint($_GET['year']) : 0,
        );
    }

    private static function status_labels()
    {
        return array('pending' => 'Pendiente de elección', 'chosen' => 'Elegido (por enviar)', 'shipped' => 'Enviado');
    }

    public static function page_list()
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        $f      = self::filters();
        $paged  = max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
        $per    = 50;
        $total  = IFMIG_DB::count($f);
        $rows   = IFMIG_DB::query($f, $per, ($paged - 1) * $per);
        $gifts  = IFMIG_Settings::gifts();
        $labels = self::status_labels();

        echo '<div class="wrap"><h1>Cadeaux IFMi</h1>';
        if (isset($_GET['shipped'])) {
            printf('<div class="notice notice-success"><p>%d solicitud(es) marcadas como enviadas.</p></div>', absint($_GET['shipped']));
        }

        // Filtros + exportación (la exportación respeta los filtros).
        echo '<form method="get" style="margin:1em 0"><input type="hidden" name="page" value="' . esc_attr(self::SLUG) . '">';
        echo '<select name="status"><option value="">Todos los estados</option>';
        foreach ($labels as $k => $l) {
            printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($f['status'], $k, false), esc_html($l));
        }
        echo '</select> <select name="gift"><option value="">Todos los regalos</option>';
        foreach ($gifts as $k => $l) {
            printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($f['gift'], $k, false), esc_html($l));
        }
        echo '</select> <input type="number" name="year" placeholder="Año" value="' . esc_attr($f['year'] ?: '') . '" style="width:90px"> ';
        submit_button('Filtrar', 'secondary', '', false);
        $export = wp_nonce_url(add_query_arg(array_merge(array('action' => 'ifmig_export'), array_filter($f)), admin_url('admin-post.php')), 'ifmig_export');
        echo ' <a class="button" href="' . esc_url($export) . '">Exportar CSV</a></form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="ifmig_ship">' . wp_nonce_field('ifmig_ship', '_wpnonce', true, false);
        echo '<table class="widefat striped"><thead><tr><th></th><th>ID</th><th>Fecha</th><th>Médico</th><th>Año</th><th>Regalo</th><th>Dirección</th><th>Estado</th></tr></thead><tbody>';
        if (!$rows) {
            echo '<tr><td colspan="8">Sin resultados.</td></tr>';
        }
        foreach ($rows as $r) {
            $user = get_userdata($r->user_id);
            $addr = $r->addr1 ? esc_html(trim("{$r->first_name} {$r->last_name}, {$r->addr1} {$r->addr2}, {$r->zip} {$r->city}, {$r->country}")) : '—';
            printf(
                '<tr><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                $r->status === 'chosen' ? '<input type="checkbox" name="ids[]" value="' . (int) $r->id . '">' : '',
                (int) $r->id, esc_html($r->created_at),
                $user ? esc_html($user->user_email) : '#' . (int) $r->user_id,
                (int) $r->period_year, esc_html($gifts[$r->gift_key] ?? $r->gift_key ?: '—'), $addr,
                esc_html($labels[$r->status] ?? $r->status)
            );
        }
        echo '</tbody></table><p>';
        submit_button('Marcar seleccionadas como enviadas', 'primary', '', false);
        echo '</p></form>';

        $pages = (int) ceil($total / $per);
        if ($pages > 1) {
            echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(array(
                'base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $pages,
            ))) . '</div></div>';
        }
        echo '</div>';
    }

    public static function ship()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        check_admin_referer('ifmig_ship');
        $ids = isset($_POST['ids']) ? array_map('absint', (array) $_POST['ids']) : array();
        $n   = IFMIG_DB::mark_shipped($ids);
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'shipped' => $n), admin_url('admin.php')));
        exit;
    }

    public static function export_csv()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        check_admin_referer('ifmig_export');
        $rows  = IFMIG_DB::query(self::filters(), 0);
        $gifts = IFMIG_Settings::gifts();

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cadeaux-ifmi-' . gmdate('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel lee bien los acentos
        // Separador ";" porque Excel en configuración francesa/española lo espera.
        fputcsv($out, array('id', 'email', 'prenom', 'nom', 'cadeau', 'adresse', 'complement', 'cp', 'ville', 'pays', 'telephone', 'annee', 'niveau', 'commande', 'statut', 'date_choix', 'date_envoi'), ';');
        foreach ($rows as $r) {
            $user = get_userdata($r->user_id);
            fputcsv($out, array_map(array(__CLASS__, 'csv_cell'), array(
                $r->id, $user ? $user->user_email : '', $r->first_name, $r->last_name,
                $gifts[$r->gift_key] ?? $r->gift_key, $r->addr1, $r->addr2, $r->zip, $r->city, $r->country, $r->phone,
                $r->period_year, $r->level_id, $r->order_id, $r->status, $r->chosen_at, $r->shipped_at,
            )), ';');
        }
        fclose($out);
        exit;
    }

    /** Neutraliza inyección de fórmulas en Excel (=, +, -, @ al inicio). */
    public static function csv_cell($v)
    {
        $v = (string) $v;
        return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
    }

    public static function register_settings()
    {
        register_setting('ifmig', IFMIG_Settings::OPTION, array('sanitize_callback' => array(__CLASS__, 'sanitize')));
    }

    public static function sanitize($in)
    {
        return array(
            'gifts'        => sanitize_textarea_field($in['gifts'] ?? ''),
            'reminder_days' => absint($in['reminder_days'] ?? 0),
            'reminder_max'  => min(10, absint($in['reminder_max'] ?? 0)),
            'one_per_user' => empty($in['one_per_user']) ? 0 : 1,
            'levels'       => preg_replace('/[^0-9,]/', '', (string) ($in['levels'] ?? '')),
            'form_page_id' => absint($in['form_page_id'] ?? 0),
            'notify_to'    => sanitize_text_field($in['notify_to'] ?? ''),
        );
    }

    /** Resumen de stock restante bajo el textarea de regalos. */
    private static function stock_summary()
    {
        $items = array();
        foreach (IFMIG_Settings::gift_defs() as $key => $def) {
            if ($def['stock'] !== null) {
                $items[] = sprintf('%s: %d/%d', esc_html($def['label']), IFMIG_Settings::remaining($key), $def['stock']);
            }
        }
        return $items ? '<p class="description"><strong>Stock restante:</strong> ' . implode(' · ', $items) . '</p>' : '';
    }

    public static function page_settings()
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        $s = IFMIG_Settings::all();
        $n = IFMIG_Settings::OPTION;
        echo '<div class="wrap"><h1>Ajustes · Cadeaux IFMi</h1><form method="post" action="options.php">';
        settings_fields('ifmig');
        echo '<table class="form-table">';
        printf('<tr><th>Regalos</th><td><textarea name="%s[gifts]" rows="5" cols="50">%s</textarea><p class="description">Uno por línea: <code>clave|Etiqueta</code> o <code>clave|Etiqueta|stock</code> (sin stock = ilimitado). No cambies la clave una vez en uso.</p>%s</td></tr>', esc_attr($n), esc_textarea($s['gifts']), self::stock_summary());
        printf('<tr><th>IDs de membresía</th><td><input name="%s[levels]" value="%s" class="regular-text"><p class="description">Separados por comas. Vacío = todas.</p></td></tr>', esc_attr($n), esc_attr($s['levels']));
        printf('<tr><th>Recordatorio</th><td>Cada <input type="number" min="0" name="%1$s[reminder_days]" value="%2$d" style="width:70px"> días (0 = desactivado), máximo <input type="number" min="0" max="10" name="%1$s[reminder_max]" value="%3$d" style="width:70px"> avisos por solicitud.</td></tr>', esc_attr($n), (int) $s['reminder_days'], (int) $s['reminder_max']);
        printf('<tr><th>Límite</th><td><label><input type="checkbox" name="%s[one_per_user]" value="1" %s> Un único regalo por usuario (las renovaciones no generan otro)</label></td></tr>', esc_attr($n), checked(!empty($s['one_per_user']), true, false));
        echo '<tr><th>Página del formulario</th><td>' . wp_dropdown_pages(array(
            'name' => $n . '[form_page_id]', 'selected' => (int) $s['form_page_id'], 'show_option_none' => '— seleccionar —', 'echo' => 0,
        )) . '<p class="description">Página que contiene el shortcode <code>[ifmi_gift_form]</code>.</p></td></tr>';
        printf('<tr><th>Aviso interno a</th><td><input name="%s[notify_to]" value="%s" class="regular-text"><p class="description">Emails separados por comas. Vacío = admin del sitio.</p></td></tr>', esc_attr($n), esc_attr($s['notify_to']));
        echo '</table>';
        submit_button();
        echo '</form></div>';
    }
}
