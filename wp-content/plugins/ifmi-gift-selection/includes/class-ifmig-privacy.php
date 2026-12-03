<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * RGPD: exportador y borrado de datos personales de WordPress, retención automática,
 * borrado al eliminar un usuario y texto sugerido para la política de privacidad.
 */
class IFMIG_Privacy
{
    public static function init()
    {
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_eraser'));
        add_action('deleted_user', array('IFMIG_DB', 'anonymize_user'));
        // Se reutiliza el cron diario del recordatorio.
        add_action(IFMIG_Reminder::HOOK, array(__CLASS__, 'purge'));
        add_action('admin_init', array(__CLASS__, 'policy_text'));
    }

    public static function purge()
    {
        $days = (int) IFMIG_Settings::get('retention_days');
        if ($days > 0) {
            IFMIG_DB::purge_old($days);
        }
    }

    public static function register_exporter($exporters)
    {
        $exporters['ifmi-gift'] = array('exporter_friendly_name' => 'Cadeaux IFMi', 'callback' => array(__CLASS__, 'export'));
        return $exporters;
    }

    public static function register_eraser($erasers)
    {
        $erasers['ifmi-gift'] = array('eraser_friendly_name' => 'Cadeaux IFMi', 'callback' => array(__CLASS__, 'erase'));
        return $erasers;
    }

    public static function export($email, $page = 1)
    {
        $user   = get_user_by('email', $email);
        $labels = IFMIG_Settings::gift_labels_all();
        $items  = array();
        foreach ($user ? IFMIG_DB::for_user($user->ID) : array() as $r) {
            $items[] = array(
                'group_id'    => 'ifmig',
                'group_label' => 'Cadeau d\'adhésion',
                'item_id'     => 'ifmig-' . $r->id,
                'data'        => array(
                    array('name' => 'Année', 'value' => $r->period_year),
                    array('name' => 'Statut', 'value' => $r->status),
                    array('name' => 'Cadeau', 'value' => $labels[$r->gift_key] ?? $r->gift_key),
                    array('name' => 'Nom', 'value' => trim($r->first_name . ' ' . $r->last_name)),
                    array('name' => 'Adresse', 'value' => trim("{$r->addr1} {$r->addr2} {$r->zip} {$r->city} {$r->country}")),
                    array('name' => 'Téléphone', 'value' => $r->phone),
                ),
            );
        }
        return array('data' => $items, 'done' => true);
    }

    public static function erase($email, $page = 1)
    {
        $user = get_user_by('email', $email);
        $n    = $user ? IFMIG_DB::anonymize_user($user->ID) : 0;
        return array('items_removed' => $n > 0, 'items_retained' => false, 'messages' => array(), 'done' => true);
    }

    public static function policy_text()
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $days = (int) IFMIG_Settings::get('retention_days');
        $text = '<p>Lorsque vous choisissez un cadeau d\'adhésion, nous collectons votre nom, votre adresse postale et votre téléphone '
            . 'uniquement pour vous l\'envoyer. '
            . ($days > 0 ? "Ces données sont supprimées {$days} jours après l'envoi." : 'Ces données sont conservées le temps nécessaire à l\'envoi.')
            . '</p>';
        wp_add_privacy_policy_content('Cadeaux IFMi', wp_kses_post($text));
    }
}
