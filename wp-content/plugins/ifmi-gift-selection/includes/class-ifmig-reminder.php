<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Recordatorio por email a quien no ha elegido regalo (WP-Cron diario).
 */
class IFMIG_Reminder
{
    const HOOK = 'ifmig_send_reminders';

    public static function init()
    {
        add_action(self::HOOK, array(__CLASS__, 'run'));
        // Por si el plugin ya estaba activo cuando se añadió el cron.
        if (!wp_next_scheduled(self::HOOK)) {
            self::schedule();
        }
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }

    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function run()
    {
        $days = (int) IFMIG_Settings::get('reminder_days');
        $max  = (int) IFMIG_Settings::get('reminder_max');
        if ($days < 1 || $max < 1) {
            return; // desactivado
        }
        if (!IFMIG_Settings::form_url()) {
            return; // sin página del formulario no hay enlace que enviar: no se gastan avisos
        }
        if (!IFMIG_Settings::any_gift_available()) {
            return; // todo agotado: no hay nada que ofrecer
        }
        foreach (IFMIG_DB::due_for_reminder($days, $max) as $row) {
            if (!IFMIG_Settings::can_choose((int) $row->user_id)) {
                IFMIG_DB::postpone_reminder((int) $row->id); // no bloquea la cola de 100 por día
                continue;
            }
            // Se cuenta el intento aunque falle el envío: evita reintentos infinitos cada día.
            IFMIG_DB::mark_reminded($row->id);
            IFMIG_Trigger::email_user((int) $row->user_id, (int) $row->id, true);
        }
    }
}
