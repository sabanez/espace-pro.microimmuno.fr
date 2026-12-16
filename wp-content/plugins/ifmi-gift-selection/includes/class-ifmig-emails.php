<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plantillas de email (asunto + cuerpo, texto plano) editables en Ajustes.
 * Marcadores: {first_name} {last_name} {email} {form_url} {gift} {address} {year} {site_name} {request_id}
 * Si una plantilla se deja igual que la de fábrica se guarda vacía y sigue la de fábrica.
 */
class IFMIG_Emails
{
    /** id => etiqueta, destinatario y marcadores que tienen sentido */
    public static function templates()
    {
        return array(
            'invite'   => array('label' => 'Invitación a elegir regalo (tras el pago)', 'to' => 'Médico', 'vars' => '{first_name} {last_name} {form_url} {year} {site_name}'),
            'reminder' => array('label' => 'Recordatorio (aún sin elegir)', 'to' => 'Médico', 'vars' => '{first_name} {last_name} {form_url} {year} {site_name}'),
            'confirm'  => array('label' => 'Confirmación de la elección', 'to' => 'Médico', 'vars' => '{first_name} {last_name} {gift} {address} {year} {site_name}'),
            'internal' => array('label' => 'Aviso interno: nueva elección', 'to' => 'Equipo', 'vars' => '{email} {first_name} {last_name} {gift} {address} {year} {request_id}'),
            'refund'   => array('label' => 'Aviso interno: reembolso tras el envío', 'to' => 'Equipo', 'vars' => '{email} {year} {request_id}'),
            'refund_review' => array('label' => 'Aviso interno: reembolso a revisar (varios pagos)', 'to' => 'Equipo', 'vars' => '{email} {year} {request_id}'),
        );
    }

    public static function defaults()
    {
        return array(
            'invite' => array(
                'subject' => 'Choisissez votre cadeau d\'adhésion',
                'body'    => "Bonjour {first_name},\n\nMerci pour votre adhésion. Vous pouvez dès maintenant choisir votre cadeau et nous indiquer l'adresse de livraison :\n\n{form_url}\n\nCordialement,\nL'équipe IFMi",
            ),
            'reminder' => array(
                'subject' => 'Rappel : choisissez votre cadeau d\'adhésion',
                'body'    => "Bonjour {first_name},\n\nVous n'avez pas encore choisi votre cadeau d'adhésion. Il vous suffit de le sélectionner et de nous indiquer l'adresse de livraison :\n\n{form_url}\n\nCordialement,\nL'équipe IFMi",
            ),
            'confirm' => array(
                'subject' => 'Votre choix de cadeau',
                'body'    => "Bonjour {first_name},\n\nNous avons bien enregistré votre choix : {gift}\n\nAdresse de livraison :\n{address}\n\nCordialement,\nL'équipe IFMi",
            ),
            'internal' => array(
                'subject' => 'Nouveau choix de cadeau IFMi',
                'body'    => "Médecin : {email}\nCadeau : {gift}\nAnnée : {year} (demande #{request_id})\n\n{address}",
            ),
            'refund' => array(
                'subject' => 'Remboursement après envoi du cadeau IFMi',
                'body'    => "Un paiement a été remboursé alors que le cadeau a déjà été envoyé.\n\nMédecin : {email}\nAnnée : {year} (demande #{request_id})",
            ),
            'refund_review' => array(
                'subject' => 'Remboursement à vérifier (cadeau IFMi)',
                'body'    => "Un paiement a été remboursé, mais ce médecin a plusieurs paiements cette année. La demande de cadeau n'a pas été modifiée : merci de vérifier.\n\nMédecin : {email}\nAnnée : {year} (demande #{request_id})",
            ),
        );
    }

    /** Plantilla efectiva: la guardada en Ajustes o, si está vacía, la de fábrica. */
    public static function get($id)
    {
        $defaults = self::defaults();
        $saved    = (array) IFMIG_Settings::get('emails');
        $tpl      = $defaults[$id];
        foreach (array('subject', 'body') as $part) {
            if (!empty($saved[$id][$part])) {
                $tpl[$part] = $saved[$id][$part];
            }
        }
        return $tpl;
    }

    /** Marcadores de un usuario y, opcionalmente, de una solicitud. */
    public static function vars($uid, $row = null)
    {
        $user = get_userdata($uid);
        $map  = IFMIG_Settings::address_meta_map();
        $first = $row && $row->first_name !== '' ? $row->first_name : (string) get_user_meta($uid, $map['first_name'], true);
        $last  = $row && $row->last_name !== '' ? $row->last_name : (string) get_user_meta($uid, $map['last_name'], true);
        $labels = IFMIG_Settings::gift_labels_all();
        $address = '';
        if ($row) {
            $address = trim(preg_replace("/\n{2,}/", "\n", trim("{$row->first_name} {$row->last_name}\n{$row->addr1}\n{$row->addr2}\n{$row->zip} {$row->city}\n{$row->country}\n{$row->phone}")));
        }
        return array(
            '{first_name}' => $first,
            '{last_name}'  => $last,
            '{email}'      => $user ? $user->user_email : '',
            '{form_url}'   => IFMIG_Settings::form_url($row ? (int) $row->id : 0),
            '{gift}'       => $row ? ($labels[$row->gift_key] ?? $row->gift_key) : '',
            '{address}'    => $address,
            '{year}'       => $row ? (string) $row->period_year : current_time('Y'),
            '{site_name}'  => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            '{request_id}' => $row ? (string) $row->id : '',
        );
    }

    /** @return array(subject, body) con los marcadores sustituidos. */
    public static function render($id, array $vars)
    {
        $tpl  = self::get($id);
        $out  = array();
        foreach (array('subject', 'body') as $part) {
            $text = strtr($tpl[$part], $vars);
            $text = preg_replace('/[ \t]+,/', ',', $text); // "Bonjour ," si no hay nombre
            $out[$part] = $text;
        }
        $out['subject'] = trim(preg_replace('/[\r\n]+/', ' ', $out['subject'])); // sin saltos: evita inyección de cabeceras
        return array($out['subject'], $out['body']);
    }

    /** @param string|array $to */
    public static function send($id, $to, array $vars)
    {
        list($subject, $body) = self::render($id, $vars);
        $sent = wp_mail($to, $subject, $body);
        if (!$sent) {
            error_log('[ifmi-gift-selection] wp_mail a échoué (plantilla ' . $id . ')');
        }
        return $sent;
    }

    /** Destinatarios del equipo (Ajustes) o email del administrador. */
    public static function team()
    {
        $to = IFMIG_Settings::get('notify_to') ?: get_option('admin_email');
        return array_filter(array_map('trim', explode(',', $to)));
    }
}
