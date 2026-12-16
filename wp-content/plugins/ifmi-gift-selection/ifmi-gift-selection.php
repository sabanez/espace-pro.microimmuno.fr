<?php
/**
 * Plugin Name: IFMi Gift Selection
 * Description: Cadeau de adhesión/renovación para Ultimate Membership Pro: al confirmarse un pago se crea una solicitud pendiente, el médico elige 1 de N regalos e indica la dirección de envío (autorrellenada desde su ficha). Incluye listado de admin y exportación CSV.
 * Version: 0.6.1
 * Text Domain: ifmi-gift
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('IFMIG_VERSION', '0.6.1');
define('IFMIG_DB_VERSION', '3');
define('IFMIG_PATH', plugin_dir_path(__FILE__));
define('IFMIG_URL', plugin_dir_url(__FILE__));

require_once IFMIG_PATH . 'includes/class-ifmig-settings.php';
require_once IFMIG_PATH . 'includes/class-ifmig-db.php';
require_once IFMIG_PATH . 'includes/class-ifmig-emails.php';
require_once IFMIG_PATH . 'includes/class-ifmig-trigger.php';
require_once IFMIG_PATH . 'includes/class-ifmig-reminder.php';
require_once IFMIG_PATH . 'includes/class-ifmig-privacy.php';
require_once IFMIG_PATH . 'includes/class-ifmig-form.php';
require_once IFMIG_PATH . 'includes/class-ifmig-admin.php';

register_activation_hook(__FILE__, array('IFMIG_DB', 'install'));
register_activation_hook(__FILE__, array('IFMIG_Reminder', 'schedule'));
register_deactivation_hook(__FILE__, array('IFMIG_Reminder', 'unschedule'));

add_action('plugins_loaded', function () {
    IFMIG_DB::maybe_upgrade();
    IFMIG_Trigger::init();
    IFMIG_Reminder::init();
    IFMIG_Privacy::init();
    IFMIG_Form::init();
    if (is_admin()) {
        IFMIG_Admin::init();
    }
});
