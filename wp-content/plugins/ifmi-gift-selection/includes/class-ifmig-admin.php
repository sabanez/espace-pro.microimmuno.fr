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
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_ifmig_export', array(__CLASS__, 'export_csv'));
        add_action('admin_post_ifmig_ship', array(__CLASS__, 'ship'));
        add_action('admin_post_ifmig_test_email', array(__CLASS__, 'test_email'));
        add_action('admin_post_ifmig_row', array(__CLASS__, 'row_action'));
        add_action('admin_post_ifmig_save', array(__CLASS__, 'save_edit'));
        add_action('admin_post_ifmig_create', array(__CLASS__, 'create_manual'));
        add_action('admin_notices', array(__CLASS__, 'config_notices'));
    }

    public static function assets()
    {
        if (!isset($_GET['page']) || $_GET['page'] !== 'ifmig-settings') {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style('ifmig-admin', IFMIG_URL . 'assets/admin.css', array(), IFMIG_VERSION);
        wp_enqueue_script('ifmig-admin', IFMIG_URL . 'assets/admin.js', array('jquery'), IFMIG_VERSION, true);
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
        return array(
            'pending'   => 'Pendiente de elección',
            'chosen'    => 'Elegido (por enviar)',
            'shipped'   => 'Enviado',
            'cancelled' => 'Anulado',
        );
    }

    public static function page_list()
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        if (isset($_GET['edit'])) {
            self::page_edit(absint($_GET['edit']));
            return;
        }
        $f      = self::filters();
        $paged  = max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
        $per    = 50;
        $total  = IFMIG_DB::count($f);
        $rows   = IFMIG_DB::query($f, $per, ($paged - 1) * $per);
        $gifts  = IFMIG_Settings::gift_labels_all();
        $labels = self::status_labels();
        cache_users(wp_list_pluck($rows, 'user_id')); // evita una consulta por fila

        echo '<div class="wrap"><h1>Cadeaux IFMi</h1>';
        $msgs = array('cancel' => 'Solicitud anulada (el stock queda liberado).', 'unship' => 'Envío deshecho: vuelve a "Elegido".',
            'reopen' => 'Solicitud reabierta: el médico puede volver a elegir.', 'saved' => 'Cambios guardados.', 'fail' => 'No se pudo aplicar la acción (estado no válido).',
            'nogift' => 'No se guardó: una solicitud elegida o enviada necesita un regalo.');
        if (isset($_GET['done'], $msgs[$_GET['done']])) {
            printf('<div class="notice notice-%s"><p>%s</p></div>', in_array($_GET['done'], array('fail', 'nogift'), true) ? 'error' : 'success', esc_html($msgs[$_GET['done']]));
        }
        if (isset($_GET['shipped'])) {
            printf('<div class="notice notice-success"><p>%d solicitud(es) marcadas como enviadas.</p></div>', absint($_GET['shipped']));
        }

        self::manual_ui();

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
        echo '<table class="widefat striped"><thead><tr><th></th><th>ID</th><th>Fecha</th><th>Médico</th><th>Año</th><th>Regalo</th><th>Dirección</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
        if (!$rows) {
            echo '<tr><td colspan="9">Sin resultados.</td></tr>';
        }
        foreach ($rows as $r) {
            $user = get_userdata($r->user_id);
            $addr = $r->addr1 ? esc_html(trim("{$r->first_name} {$r->last_name}, {$r->addr1} {$r->addr2}, {$r->zip} {$r->city}, {$r->country}")) : '—';
            printf(
                '<tr><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                $r->status === 'chosen' ? '<input type="checkbox" name="ids[]" value="' . (int) $r->id . '">' : '',
                (int) $r->id, esc_html($r->created_at),
                $user ? esc_html($user->user_email) : '#' . (int) $r->user_id,
                (int) $r->period_year, esc_html($gifts[$r->gift_key] ?? $r->gift_key ?: '—'), $addr,
                esc_html($labels[$r->status] ?? $r->status),
                self::row_links($r)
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

    private static function create_messages()
    {
        return array(
            'ok'       => 'Solicitud creada y email de invitación enviado.',
            'nomail'   => 'Solicitud creada, pero no se envió el email (revisa la página del formulario, el stock y el envío de correo).',
            'nouser'   => 'No hay ningún usuario con ese email.',
            'testmode' => 'Modo de prueba activo: ese email no está en la lista autorizada.',
            'inactive' => 'Ese usuario no tiene ninguna membresía activa que dé derecho a regalo.',
            'limit'    => 'No se creó: el usuario ya tiene una solicitud que agota su límite.',
        );
    }

    private static function manual_ui()
    {
        $msgs = self::create_messages();
        if (isset($_GET['created'], $msgs[$_GET['created']])) {
            printf('<div class="notice notice-%s"><p>%s</p></div>', $_GET['created'] === 'ok' ? 'success' : 'warning', esc_html($msgs[$_GET['created']]));
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:1em 0">';
        echo '<input type="hidden" name="action" value="ifmig_create">' . wp_nonce_field('ifmig_create', '_wpnonce', true, false);
        echo '<strong>Crear solicitud a mano:</strong> <input type="email" name="email" placeholder="Email del médico" class="regular-text" required> ';
        submit_button('Crear y enviar invitación', 'secondary', '', false);
        echo '</form>';
    }

    /** Para pagos que no disparan el hook (p. ej. pedidos completados a mano) y para probar sin pagar. */
    public static function create_manual()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        check_admin_referer('ifmig_create');
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'created' => self::create_for_email($email)), admin_url('admin.php')));
        exit;
    }

    /** @return string clave de create_messages() */
    private static function create_for_email($email)
    {
        $user = $email ? get_user_by('email', $email) : false;
        if (!$user) {
            return 'nouser';
        }
        if (!IFMIG_Settings::user_allowed($user->ID)) {
            return 'testmode';
        }
        $levels = IFMIG_Settings::active_level_ids($user->ID);
        if (!$levels) {
            return 'inactive';
        }
        $id = IFMIG_DB::create_pending($user->ID, $levels[0], 0, 'm' . $user->ID . '-' . wp_generate_password(12, false));
        if (!$id) {
            return 'limit';
        }
        return IFMIG_Trigger::email_user($user->ID, $id) ? 'ok' : 'nomail';
    }

    private static function row_links($r)
    {
        $op = function ($op, $label, $confirm = '') use ($r) {
            $url = wp_nonce_url(add_query_arg(array('action' => 'ifmig_row', 'op' => $op, 'id' => $r->id), admin_url('admin-post.php')), 'ifmig_row_' . $r->id);
            return sprintf('<a href="%s"%s>%s</a>', esc_url($url),
                $confirm ? ' onclick="return confirm(\'' . esc_js($confirm) . '\')"' : '', esc_html($label));
        };
        $links = array();
        if ($r->status !== 'cancelled') {
            $links[] = '<a href="' . esc_url(add_query_arg(array('page' => self::SLUG, 'edit' => $r->id), admin_url('admin.php'))) . '">Editar</a>';
        }
        if (in_array($r->status, array('pending', 'chosen'), true)) {
            $links[] = $op('cancel', 'Anular', '¿Anular esta solicitud? Se libera el stock.');
        } elseif ($r->status === 'shipped') {
            $links[] = $op('unship', 'Deshacer envío');
        } else {
            $links[] = $op('reopen', 'Reabrir');
        }
        return implode(' · ', $links);
    }

    /** Anular / deshacer envío / reabrir. El stock se recalcula solo (cuenta chosen + shipped). */
    public static function row_action()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        check_admin_referer('ifmig_row_' . $id);
        $op = isset($_GET['op']) ? sanitize_key($_GET['op']) : '';
        $ok = false;
        if ($op === 'cancel') {
            $ok = IFMIG_DB::set_status($id, array('pending', 'chosen'), 'cancelled', array('cancelled_at' => current_time('mysql')));
        } elseif ($op === 'unship') {
            $ok = IFMIG_DB::set_status($id, array('shipped'), 'chosen', array('shipped_at' => null));
        } elseif ($op === 'reopen') {
            $ok = IFMIG_DB::set_status($id, array('cancelled'), 'pending', array('cancelled_at' => null, 'gift_key' => '', 'chosen_at' => null));
        }
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'done' => $ok ? $op : 'fail'), admin_url('admin.php')));
        exit;
    }

    private static function page_edit($id)
    {
        $r = IFMIG_DB::get($id);
        if (!$r || $r->status === 'cancelled') {
            echo '<div class="wrap"><p>Solicitud no editable.</p></div>';
            return;
        }
        $user = get_userdata($r->user_id);
        echo '<div class="wrap"><h1>Editar solicitud #' . (int) $r->id . '</h1>';
        echo '<p>Médico: <strong>' . ($user ? esc_html($user->user_email) : '#' . (int) $r->user_id) . '</strong> · Año ' . (int) $r->period_year . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="ifmig_save"><input type="hidden" name="id" value="' . (int) $r->id . '">';
        wp_nonce_field('ifmig_save_' . $r->id);
        echo '<table class="form-table"><tr><th>Regalo</th><td><select name="gift_key"><option value="">—</option>';
        foreach (IFMIG_Settings::gift_defs() as $key => $d) {
            printf('<option value="%s" %s>%s</option>', esc_attr($key), selected($r->gift_key, $key, false),
                esc_html($d['label'] . ($d['active'] ? '' : ' (inactivo)')));
        }
        echo '</select><p class="description">Desde el admin no se comprueba el stock.</p></td></tr>';
        foreach (IFMIG_Form::fields() as $key => $def) {
            printf('<tr><th>%s</th><td><input type="text" name="%s" value="%s" class="regular-text" maxlength="255"></td></tr>',
                esc_html($def[0]), esc_attr($key), esc_attr($r->$key));
        }
        echo '</table>';
        submit_button('Guardar');
        echo '</form></div>';
    }

    public static function save_edit()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ifmig_save_' . $id);
        $gift = isset($_POST['gift_key']) ? sanitize_key(wp_unslash($_POST['gift_key'])) : '';
        if ($gift !== '' && !isset(IFMIG_Settings::gift_labels_all()[$gift])) {
            $gift = '';
        }
        $data = array('gift_key' => $gift);
        foreach (array_keys(IFMIG_Form::fields()) as $key) {
            $data[$key] = isset($_POST[$key]) ? mb_substr(sanitize_text_field(wp_unslash($_POST[$key])), 0, 255) : '';
        }
        $ok  = IFMIG_DB::admin_save($id, $data);
        $row = IFMIG_DB::get($id);
        $err = $row && $row->status !== 'pending' && $row->status !== 'cancelled' && $gift === '' ? 'nogift' : 'fail';
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'done' => $ok ? 'saved' : $err), admin_url('admin.php')));
        exit;
    }

    /** Avisos de configuración incompleta (solo en las pantallas del plugin y en Plugins). */
    public static function config_notices()
    {
        $screen = get_current_screen();
        if (!current_user_can(self::CAP) || !$screen || !(strpos($screen->id, 'ifmig') !== false || $screen->id === 'plugins')) {
            return;
        }
        $problems = array();
        $page_id  = (int) IFMIG_Settings::get('form_page_id');
        $page     = $page_id ? get_post($page_id) : null;
        if (!$page || $page->post_status !== 'publish') {
            $problems[] = 'No hay una página publicada para el formulario: los emails no se envían y el banner no aparece. Selecciónala en Ajustes.';
        } elseif (!has_shortcode($page->post_content, 'ifmi_gift_form')) {
            $problems[] = 'La página del formulario no contiene el shortcode [ifmi_gift_form].';
        }
        if (!IFMIG_Settings::gifts()) {
            $problems[] = 'No hay ningún regalo activo.';
        } elseif (!IFMIG_Settings::any_gift_available()) {
            $problems[] = 'Todos los regalos están agotados este año: no se envían invitaciones ni recordatorios.';
        }
        if (IFMIG_Settings::get('test_mode')) {
            $problems[] = IFMIG_Settings::test_emails()
                ? 'Modo de prueba activo: solo los emails autorizados en Ajustes generan solicitud. Los pagos del resto no dan regalo.'
                : 'Modo de prueba activo y sin emails autorizados: ningún pago genera regalo.';
        }
        foreach ($problems as $msg) {
            echo '<div class="notice notice-warning"><p><strong>Cadeaux IFMi:</strong> ' . esc_html($msg) . '</p></div>';
        }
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
        $gifts = IFMIG_Settings::gift_labels_all();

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

    /**
     * Normaliza las filas del repetidor. La clave de un regalo existente nunca cambia;
     * las nuevas se generan a partir del nombre. Un regalo borrado que ya tiene elecciones
     * se conserva como inactivo para no perder el histórico.
     */
    private static function sanitize_gifts($rows)
    {
        $out  = array();
        $used = array();
        // Claves que un regalo nuevo no puede tomar: las de las filas existentes y las que tienen histórico.
        $reserved = array();
        foreach ((array) $rows as $r) {
            $reserved[sanitize_key($r['key'] ?? '')] = true;
        }
        foreach (array_keys(IFMIG_Settings::gift_defs()) as $k) {
            if (IFMIG_DB::gift_has_history($k)) {
                $reserved[$k] = true;
            }
        }
        foreach ((array) $rows as $r) {
            $label = sanitize_text_field($r['label'] ?? '');
            if ($label === '') {
                continue;
            }
            $key = sanitize_key($r['key'] ?? '');
            if ($key === '') {
                $base = sanitize_title($label) ?: 'regalo';
                $key  = $base;
                for ($i = 2; isset($used[$key]) || isset($reserved[$key]); $i++) {
                    $key = $base . '-' . $i;
                }
            }
            if (isset($used[$key])) {
                continue;
            }
            $used[$key] = true;
            $stock = trim((string) ($r['stock'] ?? ''));
            $out[] = array(
                'key'    => $key,
                'label'  => $label,
                'desc'   => sanitize_textarea_field($r['desc'] ?? ''),
                'image'  => absint($r['image'] ?? 0),
                'stock'  => ctype_digit($stock) ? $stock : '',
                'active' => empty($r['active']) ? 0 : 1,
            );
        }
        // Conservar como inactivos los regalos borrados con histórico.
        foreach (IFMIG_Settings::gift_defs() as $key => $d) {
            if (!isset($used[$key]) && IFMIG_DB::gift_has_history($key)) {
                $out[] = array('key' => $key, 'label' => $d['label'], 'desc' => $d['desc'], 'image' => $d['image'],
                    'stock' => $d['stock'] === null ? '' : (string) $d['stock'], 'active' => 0);
            }
        }
        return $out;
    }

    /** Guarda solo lo que difiere de la plantilla de fábrica (vacío = seguir la de fábrica). */
    private static function sanitize_emails($in)
    {
        $out = array();
        foreach (IFMIG_Emails::defaults() as $id => $def) {
            $subject = sanitize_text_field($in[$id]['subject'] ?? '');
            $body    = str_replace("\r\n", "\n", sanitize_textarea_field($in[$id]['body'] ?? ''));
            $out[$id] = array(
                'subject' => $subject === $def['subject'] ? '' : $subject,
                'body'    => $body === $def['body'] ? '' : $body,
            );
        }
        return $out;
    }

    /** Envía la plantilla indicada al email del usuario actual con datos de ejemplo. */
    public static function test_email()
    {
        if (!current_user_can(self::CAP)) {
            wp_die('Accès refusé.', '', array('response' => 403));
        }
        check_admin_referer('ifmig_test_email');
        $id = isset($_POST['tpl']) ? sanitize_key($_POST['tpl']) : '';
        $ok = false;
        if (isset(IFMIG_Emails::templates()[$id])) {
            $vars = IFMIG_Emails::vars(get_current_user_id());
            $vars['{form_url}']   = IFMIG_Settings::form_url() ?: home_url('/');
            $vars['{gift}']       = 'Cadeau d\'exemple';
            $vars['{address}']    = "Jean Dupont\n1 rue de l'Exemple\n75001 Paris\nFrance";
            $vars['{request_id}'] = '0';
            $ok = IFMIG_Emails::send($id, wp_get_current_user()->user_email, $vars);
        }
        wp_safe_redirect(add_query_arg(array('page' => 'ifmig-settings', 'test' => $ok ? 'ok' : 'fail'), admin_url('admin.php')));
        exit;
    }

    private static function emails_ui($n)
    {
        $html = '<h2>Plantillas de email</h2><p>Texto plano. Marcadores disponibles en cada plantilla; si un marcador no tiene valor se deja vacío. '
            . 'Para volver a la plantilla de fábrica, deja el asunto y el cuerpo como estaban o vacíos.</p>';
        foreach (IFMIG_Emails::templates() as $id => $meta) {
            $tpl   = IFMIG_Emails::get($id);
            $html .= sprintf(
                '<details style="margin:0 0 10px;max-width:760px;background:#fff;border:1px solid #c3c4c7;padding:8px 12px"><summary><strong>%s</strong> <span style="color:#666">→ %s</span></summary>'
                . '<p><label>Asunto<br><input type="text" class="large-text" name="%s[emails][%s][subject]" value="%s"></label></p>'
                . '<p><label>Cuerpo<br><textarea class="large-text" rows="9" name="%s[emails][%s][body]">%s</textarea></label></p>'
                . '<p class="description">Marcadores: <code>%s</code></p></details>',
                esc_html($meta['label']), esc_html($meta['to']),
                esc_attr($n), esc_attr($id), esc_attr($tpl['subject']),
                esc_attr($n), esc_attr($id), esc_textarea($tpl['body']),
                esc_html($meta['vars'])
            );
        }
        return $html;
    }

    public static function sanitize($in)
    {
        return array(
            'gifts'        => self::sanitize_gifts($in['gifts'] ?? array()),
            'reminder_days' => absint($in['reminder_days'] ?? 0),
            'reminder_max'  => min(10, absint($in['reminder_max'] ?? 0)),
            'limit'        => in_array($in['limit'] ?? '', array('none', 'year', 'user'), true) ? $in['limit'] : 'year',
            'retention_days' => absint($in['retention_days'] ?? 0),
            'levels'       => preg_replace('/[^0-9,]/', '', (string) ($in['levels'] ?? '')),
            'form_page_id' => absint($in['form_page_id'] ?? 0),
            'emails'       => self::sanitize_emails($in['emails'] ?? array()),
            'notify_to'    => sanitize_text_field($in['notify_to'] ?? ''),
            'test_mode'    => empty($in['test_mode']) ? 0 : 1,
            'test_emails'  => sanitize_textarea_field($in['test_emails'] ?? ''),
        );
    }

    private static function gift_row($name, $i, array $g)
    {
        $img = !empty($g['image']) ? wp_get_attachment_image_url((int) $g['image'], 'thumbnail') : '';
        $p   = $name . '[gifts][' . $i . ']';
        ob_start(); ?>
        <div class="ifmig-gift-row">
            <input type="hidden" name="<?php echo esc_attr($p); ?>[key]" value="<?php echo esc_attr($g['key']); ?>">
            <div class="ifmig-gr-img">
                <img src="<?php echo esc_url($img); ?>" alt="" <?php echo $img ? '' : 'hidden'; ?>>
                <input type="hidden" class="ifmig-img-id" name="<?php echo esc_attr($p); ?>[image]" value="<?php echo (int) $g['image']; ?>">
                <button type="button" class="button ifmig-pick">Imagen</button>
                <button type="button" class="button-link ifmig-unpick" <?php echo $img ? '' : 'hidden'; ?>>Quitar</button>
            </div>
            <div class="ifmig-gr-main">
                <input type="text" name="<?php echo esc_attr($p); ?>[label]" value="<?php echo esc_attr($g['label']); ?>" placeholder="Nombre" class="regular-text">
                <textarea name="<?php echo esc_attr($p); ?>[desc]" rows="2" placeholder="Descripción corta (opcional)"><?php echo esc_textarea($g['desc']); ?></textarea>
            </div>
            <div class="ifmig-gr-side">
                <label>Stock <input type="number" min="0" name="<?php echo esc_attr($p); ?>[stock]" value="<?php echo esc_attr($g['stock']); ?>" placeholder="∞" style="width:80px"></label>
                <label><input type="checkbox" name="<?php echo esc_attr($p); ?>[active]" value="1" <?php checked(!empty($g['active'])); ?>> Activo</label>
                <span class="ifmig-gr-actions">
                    <button type="button" class="button-link ifmig-up" title="Subir">▲</button>
                    <button type="button" class="button-link ifmig-down" title="Bajar">▼</button>
                    <button type="button" class="button-link ifmig-del">Eliminar</button>
                </span>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function gifts_repeater($name)
    {
        $rows = array();
        foreach (IFMIG_Settings::gift_defs() as $key => $d) {
            $rows[] = array('key' => $key, 'label' => $d['label'], 'desc' => $d['desc'], 'image' => $d['image'],
                'stock' => $d['stock'] === null ? '' : $d['stock'], 'active' => $d['active']);
        }
        $blank = array('key' => '', 'label' => '', 'desc' => '', 'image' => 0, 'stock' => '', 'active' => 1);
        $html  = '<div id="ifmig-gifts" data-next="' . count($rows) . '">';
        foreach ($rows as $i => $g) {
            $html .= self::gift_row($name, $i, $g);
        }
        $html .= '</div><p><button type="button" class="button" id="ifmig-add">+ Añadir regalo</button></p>';
        $html .= '<script type="text/template" id="ifmig-tpl">' . self::gift_row($name, '__i__', $blank) . '</script>';
        $html .= '<p class="description">Stock = unidades por año natural; vacío = ilimitado. Un regalo inactivo no se ofrece pero conserva su histórico. Si eliminas uno que ya ha sido elegido, queda como inactivo.</p>';
        return $html;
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
        return $items ? '<p class="description"><strong>Stock restante en ' . esc_html(current_time('Y')) . ':</strong> ' . implode(' · ', $items) . '</p>' : '';
    }

    public static function page_settings()
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        $s = IFMIG_Settings::all();
        $n = IFMIG_Settings::OPTION;
        echo '<div class="wrap"><h1>Ajustes · Cadeaux IFMi</h1>';
        if (isset($_GET['test'])) {
            echo $_GET['test'] === 'ok'
                ? '<div class="notice notice-success"><p>Email de prueba enviado.</p></div>'
                : '<div class="notice notice-error"><p>No se pudo enviar el email de prueba.</p></div>';
        }
        echo '<form method="post" action="options.php">';
        settings_fields('ifmig');
        echo '<table class="form-table">';
        printf('<tr><th>Modo de prueba</th><td><label><input type="checkbox" name="%1$s[test_mode]" value="1" %2$s> Activado</label><p><textarea name="%1$s[test_emails]" rows="3" class="large-text" placeholder="Emails autorizados">%3$s</textarea></p><p class="description">Activado: solo estos emails (separados por comas o líneas) generan solicitud, ven el banner y reciben avisos. Desactívalo para abrirlo a todos; los pagos hechos mientras estaba activo no generan regalo solos.</p></td></tr>',
            esc_attr($n), checked(!empty($s['test_mode']), true, false), esc_textarea($s['test_emails']));
        echo '<tr><th>Regalos</th><td>' . self::gifts_repeater($n) . self::stock_summary() . '</td></tr>';
        printf('<tr><th>IDs de membresía</th><td><input name="%s[levels]" value="%s" class="regular-text"><p class="description">Separados por comas. Vacío = todas.</p></td></tr>', esc_attr($n), esc_attr($s['levels']));
        printf('<tr><th>Recordatorio</th><td>Cada <input type="number" min="0" name="%1$s[reminder_days]" value="%2$d" style="width:70px"> días (0 = desactivado), máximo <input type="number" min="0" max="10" name="%1$s[reminder_max]" value="%3$d" style="width:70px"> avisos por solicitud.</td></tr>', esc_attr($n), (int) $s['reminder_days'], (int) $s['reminder_max']);
        $opts = array('year' => 'Un regalo por usuario y año (aunque cambie de nivel o pague dos veces)', 'user' => 'Un único regalo por usuario en toda su vida', 'none' => 'Sin límite (un regalo por cada pago)');
        echo '<tr><th>Límite</th><td><select name="' . esc_attr($n) . '[limit]">';
        foreach ($opts as $k => $l) {
            printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($s['limit'], $k, false), esc_html($l));
        }
        echo '</select><p class="description">Las solicitudes anuladas (p. ej. por reembolso) no cuentan para el límite. Año = año natural.</p></td></tr>';
        printf('<tr><th>Retención de direcciones</th><td><input type="number" min="0" name="%s[retention_days]" value="%d" style="width:80px"> días tras el envío o la anulación (0 = no borrar). Se borran nombre, dirección y teléfono; se conserva el regalo y el estado.</td></tr>', esc_attr($n), (int) $s['retention_days']);
        echo '<tr><th>Página del formulario</th><td>' . wp_dropdown_pages(array(
            'name' => $n . '[form_page_id]', 'selected' => (int) $s['form_page_id'], 'show_option_none' => '— seleccionar —', 'echo' => 0,
        )) . '<p class="description">Página que contiene el shortcode <code>[ifmi_gift_form]</code>.</p></td></tr>';
        printf('<tr><th>Aviso interno a</th><td><input name="%s[notify_to]" value="%s" class="regular-text"><p class="description">Emails separados por comas. Vacío = admin del sitio.</p></td></tr>', esc_attr($n), esc_attr($s['notify_to']));
        echo '</table>';
        echo self::emails_ui($n);
        submit_button();
        echo '</form>';

        echo '<h2>Enviar email de prueba</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="ifmig_test_email">' . wp_nonce_field('ifmig_test_email', '_wpnonce', true, false);
        echo '<select name="tpl">';
        foreach (IFMIG_Emails::templates() as $id => $meta) {
            printf('<option value="%s">%s</option>', esc_attr($id), esc_html($meta['label']));
        }
        echo '</select> ';
        submit_button('Enviar a mi email', 'secondary', '', false);
        echo '<p class="description">Usa la plantilla guardada (guarda los cambios antes) con datos de ejemplo.</p></form></div>';
    }
}
