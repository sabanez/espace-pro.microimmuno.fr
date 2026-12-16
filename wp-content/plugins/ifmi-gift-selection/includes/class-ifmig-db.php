<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tabla {prefix}ifmig_requests: una fila por adhesión/renovación con derecho a regalo.
 *
 * status: pending (esperando elección) -> chosen (elegido, pendiente de envío) -> shipped
 * ref:    clave única de idempotencia. "o{order_id}" si hay pedido; si no, "u{uid}-l{lid}-{año}".
 */
class IFMIG_DB
{
    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ifmig_requests';
    }

    public static function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ref varchar(64) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            level_id bigint(20) unsigned NOT NULL DEFAULT 0,
            period_year smallint(5) unsigned NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'pending',
            gift_key varchar(64) NOT NULL DEFAULT '',
            first_name varchar(100) NOT NULL DEFAULT '',
            last_name varchar(100) NOT NULL DEFAULT '',
            addr1 varchar(255) NOT NULL DEFAULT '',
            addr2 varchar(255) NOT NULL DEFAULT '',
            zip varchar(20) NOT NULL DEFAULT '',
            city varchar(100) NOT NULL DEFAULT '',
            country varchar(100) NOT NULL DEFAULT '',
            phone varchar(40) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            chosen_at datetime DEFAULT NULL,
            shipped_at datetime DEFAULT NULL,
            reminder_count tinyint(3) unsigned NOT NULL DEFAULT 0,
            last_reminder_at datetime DEFAULT NULL,
            cancelled_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY ref (ref),
            KEY user_status (user_id,status),
            KEY status_year (status,period_year)
        ) {$charset};");
        update_option('ifmig_db_version', IFMIG_DB_VERSION);
    }

    public static function maybe_upgrade()
    {
        if (get_option('ifmig_db_version') !== IFMIG_DB_VERSION) {
            self::install();
        }
    }

    /**
     * El bloqueo por usuario hace atómicos "comprobar el límite" + "insertar": dos pagos
     * simultáneos no generan dos regalos.
     *
     * @return int|false id de la nueva solicitud, o false si ya existía o se alcanzó el límite.
     */
    public static function create_pending($uid, $lid, $order_id, $ref = '')
    {
        global $wpdb;
        $lock = $wpdb->prefix . 'ifmig_u' . (int) $uid;
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock))) {
            error_log('[ifmi-gift-selection] verrou indisponible, demande non créée (user ' . (int) $uid . ')');
            return false;
        }
        try {
            $year = (int) current_time('Y');
            if (self::limit_reached($uid)) {
                return false;
            }
            if ($ref === '') {
                $ref = $order_id > 0 ? 'o' . (int) $order_id : sprintf('u%d-l%d-%d', $uid, $lid, $year);
            }
            $rows = $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO ' . self::table() . ' (ref, user_id, order_id, level_id, period_year, status, created_at)
                 VALUES (%s, %d, %d, %d, %d, %s, %s)',
                $ref, $uid, $order_id, $lid, $year, 'pending', current_time('mysql')
            ));
            return $rows ? (int) $wpdb->insert_id : false;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** ¿Impide el ajuste "límite" crear otra solicitud para este usuario? */
    public static function limit_reached($uid)
    {
        $limit = IFMIG_Settings::get('limit');
        return ($limit === 'user' && self::user_has_request($uid))
            || ($limit === 'year' && self::user_has_request($uid, (int) current_time('Y')));
    }

    /** ¿Tiene el usuario una solicitud vigente (las anuladas no cuentan)? Con $year, solo de ese año. */
    public static function user_has_request($uid, $year = 0)
    {
        global $wpdb;
        $sql  = 'SELECT 1 FROM ' . self::table() . " WHERE user_id = %d AND status <> 'cancelled'";
        $args = array($uid);
        if ($year) {
            $sql   .= ' AND period_year = %d';
            $args[] = $year;
        }
        return (bool) $wpdb->get_var($wpdb->prepare($sql . ' LIMIT 1', $args));
    }

    public static function get($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id));
    }

    /** Solicitud pendiente más antigua del usuario (o la indicada, si es suya y está pendiente). */
    public static function get_pending_for_user($uid, $request_id = 0)
    {
        global $wpdb;
        if ($request_id) {
            return $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM ' . self::table() . " WHERE id = %d AND user_id = %d AND status = 'pending'",
                $request_id, $uid
            ));
        }
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::table() . " WHERE user_id = %d AND status = 'pending' ORDER BY id ASC LIMIT 1",
            $uid
        ));
    }

    /** Una sola consulta por petición aunque se llame varias veces. */
    public static function get_pending_for_user_cached($uid)
    {
        static $cache = array();
        if (!array_key_exists($uid, $cache)) {
            $cache[$uid] = self::get_pending_for_user($uid);
        }
        return $cache[$uid];
    }

    public static function has_pending($uid)
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM ' . self::table() . " WHERE user_id = %d AND status = 'pending' LIMIT 1",
            $uid
        ));
    }

    /** Unidades comprometidas (elegidas o enviadas) de un regalo en un año natural: el stock es anual. */
    public static function count_gift($key, $year = 0)
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . " WHERE gift_key = %s AND status IN ('chosen','shipped') AND YEAR(chosen_at) = %d",
            $key, $year ?: (int) current_time('Y')
        ));
    }

    /** ¿Alguna solicitud, de cualquier año, apunta a este regalo? (para no perder el histórico) */
    public static function gift_has_history($key)
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . self::table() . ' WHERE gift_key = %s LIMIT 1', $key));
    }

    /**
     * Guarda la elección solo si sigue pendiente (evita doble envío) y hay stock.
     * El bloqueo serializa comprobación de stock + escritura para que dos médicos
     * no se lleven la última unidad a la vez.
     *
     * @return string 'ok' | 'stock' | 'fail'
     */
    public static function save_choice($id, $uid, array $data)
    {
        global $wpdb;
        $locked = (bool) $wpdb->get_var("SELECT GET_LOCK('ifmig_stock', 5)");
        if (!$locked) {
            return 'fail';
        }
        try {
            $remaining = IFMIG_Settings::remaining($data['gift_key']);
            if ($remaining !== null && $remaining < 1) {
                return 'stock';
            }
            $data['status']    = 'chosen';
            $data['chosen_at'] = current_time('mysql');
            $updated = $wpdb->update(
                self::table(),
                $data,
                array('id' => $id, 'user_id' => $uid, 'status' => 'pending')
            );
            return $updated ? 'ok' : 'fail';
        } finally {
            $wpdb->query("SELECT RELEASE_LOCK('ifmig_stock')");
        }
    }

    /** Pendientes que toca recordar: sin elegir desde hace $days días y con menos de $max avisos. */
    public static function due_for_reminder($days, $max, $limit = 100)
    {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - $days * DAY_IN_SECONDS);
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . "
             WHERE status = 'pending' AND reminder_count < %d AND COALESCE(last_reminder_at, created_at) <= %s
             ORDER BY id ASC LIMIT %d",
            $max, $cutoff, $limit
        ));
    }

    public static function mark_reminded($id)
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . ' SET reminder_count = reminder_count + 1, last_reminder_at = %s WHERE id = %d',
            current_time('mysql'), $id
        ));
    }

    /** Aplaza el recordatorio sin consumir un aviso (sin membresía activa, fuera del modo de prueba...). */
    public static function postpone_reminder($id)
    {
        global $wpdb;
        $wpdb->update(self::table(), array('last_reminder_at' => current_time('mysql')), array('id' => $id));
    }

    public static function mark_shipped(array $ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('absint', $ids));
        if (!$ids) {
            return 0;
        }
        $in = implode(',', $ids);
        return (int) $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . " SET status = 'shipped', shipped_at = %s WHERE status = 'chosen' AND id IN ({$in})",
            current_time('mysql')
        ));
    }

    /** Filtros: status, gift, year. */
    public static function query(array $f, $limit = 50, $offset = 0)
    {
        global $wpdb;
        list($where, $args) = self::where($f);
        $sql = 'SELECT * FROM ' . self::table() . " WHERE {$where} ORDER BY id DESC";
        if ($limit > 0) {
            $sql   .= ' LIMIT %d OFFSET %d';
            $args[] = $limit;
            $args[] = $offset;
        }
        return $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    }

    public static function count(array $f)
    {
        global $wpdb;
        list($where, $args) = self::where($f);
        $sql = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$where}";
        return (int) $wpdb->get_var($args ? $wpdb->prepare($sql, $args) : $sql);
    }

    private static function where(array $f)
    {
        $where = array('1=1');
        $args  = array();
        if (!empty($f['status'])) {
            $where[] = 'status = %s';
            $args[]  = $f['status'];
        }
        if (!empty($f['gift'])) {
            $where[] = 'gift_key = %s';
            $args[]  = $f['gift'];
        }
        if (!empty($f['year'])) {
            $where[] = 'period_year = %d';
            $args[]  = (int) $f['year'];
        }
        return array(implode(' AND ', $where), $args);
    }

    /** Cambia el estado de una solicitud si su estado actual está en $from. */
    public static function set_status($id, array $from, $to, array $extra = array())
    {
        global $wpdb;
        $row = self::get($id);
        if (!$row || !in_array($row->status, $from, true)) {
            return false;
        }
        return (bool) $wpdb->update(self::table(), array('status' => $to) + $extra, array('id' => $id, 'status' => $row->status));
    }

    /** Última solicitud vigente de un usuario para un nivel. */
    public static function latest_for_user_level($uid, $lid)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::table() . " WHERE user_id = %d AND level_id = %d AND status <> 'cancelled' ORDER BY id DESC LIMIT 1",
            $uid, $lid
        ));
    }

    public static function for_user($uid)
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id ASC', $uid));
    }

    /** Edición manual desde el admin. Una solicitud pendiente pasa a "elegida". */
    public static function admin_save($id, array $data)
    {
        global $wpdb;
        $row = self::get($id);
        if (!$row || $row->status === 'cancelled') {
            return false;
        }
        // Una solicitud elegida o enviada no puede quedarse sin regalo.
        if ($row->status !== 'pending' && $data['gift_key'] === '') {
            return false;
        }
        if ($row->status === 'pending' && $data['gift_key'] !== '') {
            $data['status']    = 'chosen';
            $data['chosen_at'] = current_time('mysql');
        }
        $wpdb->update(self::table(), $data, array('id' => $id));
        return true;
    }

    private static function personal_wipe_sql()
    {
        return "first_name = '', last_name = '', addr1 = '', addr2 = '', zip = '', city = '', country = '', phone = ''";
    }

    /** RGPD: borra los datos personales de un usuario y anula lo que no se había enviado. */
    public static function anonymize_user($uid)
    {
        global $wpdb;
        // El orden importa: MySQL evalúa las asignaciones de izquierda a derecha.
        return (int) $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . " SET
                cancelled_at = CASE WHEN status IN ('pending','chosen') THEN %s ELSE cancelled_at END,
                status = CASE WHEN status IN ('pending','chosen') THEN 'cancelled' ELSE status END,
                " . self::personal_wipe_sql() . ' WHERE user_id = %d',
            current_time('mysql'), $uid
        ));
    }

    /** RGPD: retención. Borra la dirección de solicitudes enviadas/anuladas hace más de $days días. */
    public static function purge_old($days)
    {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - $days * DAY_IN_SECONDS);
        return (int) $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . ' SET ' . self::personal_wipe_sql() . "
             WHERE ((status = 'shipped' AND shipped_at < %s) OR (status = 'cancelled' AND cancelled_at < %s))
               AND (addr1 <> '' OR last_name <> '' OR phone <> '')",
            $cutoff, $cutoff
        ));
    }
}
