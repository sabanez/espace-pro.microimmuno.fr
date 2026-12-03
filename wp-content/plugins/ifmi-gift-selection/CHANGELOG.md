# Changelog

## 0.1.0
- Esqueleto inicial: tabla `ifmig_requests`, disparador en `ihc_payment_completed` (altas y renovaciones),
  banner no intrusivo + email, shortcode `[ifmi_gift_form]` con autorrelleno desde la ficha, listado de admin,
  marcar como enviado y exportación CSV.
- Slugs de dirección mapeados a los campos de UMP (`address`, `zip`, `city`, `Numero_de_telephone`).
- Ajuste opcional "un único regalo por usuario" (desactivado por defecto: los pagos son anuales y las renovaciones también dan regalo).
- País: se lee de `ihc_country` (código ISO de UMP) y se muestra como nombre vía `ihc_get_countries()`.

## 0.2.0
- Stock por regalo: formato `clave|Etiqueta|stock` en Ajustes (sin stock = ilimitado). Cuenta elecciones `chosen` + `shipped`.
  El guardado usa `GET_LOCK` para que dos médicos no se lleven la última unidad. Opciones agotadas deshabilitadas
  ("épuisé") y validación en servidor. Stock restante visible en Ajustes.
- Recordatorio por email (WP-Cron diario): cada N días sin elegir, máximo M avisos (por defecto 7 y 2; 0 = desactivado).
  Nuevas columnas `reminder_count` y `last_reminder_at` (DB v2, se migra sola).

## 0.3.0
- Los regalos se gestionan en Ajustes con una lista editable (nombre, descripción, imagen de la biblioteca de medios,
  stock, activo/inactivo, reordenar y eliminar). La clave se genera sola y no cambia.
- Migración automática desde el formato de texto anterior (`clave|Etiqueta|stock`).
- Un regalo eliminado que ya tiene elecciones se conserva como inactivo (histórico, listado y CSV siguen mostrando su nombre).
- El formulario muestra tarjetas con imagen y descripción.

## 0.4.0
- Reembolsos: `ihc_action_payments_after_refund` anula la solicitud si no se ha enviado (libera stock). Si ya estaba
  enviada, avisa por email al equipo.
- Avisos de configuración en el admin (sin página del formulario, sin shortcode, sin regalos activos). El recordatorio
  ya no consume avisos si no hay página del formulario; fallos de `wp_mail` se registran en `error_log`.
- RGPD: exportador y borrado de datos personales de WordPress, borrado al eliminar un usuario, retención automática
  de direcciones (por defecto 180 días tras envío/anulación; 0 = no borrar) y texto sugerido para la política de privacidad.
- Límite de regalos: nuevo ajuste "uno por usuario y año (por defecto) / uno por usuario / sin límite". Sustituye al
  checkbox anterior (se migra). Las solicitudes anuladas no cuentan.
- Admin: editar solicitud (regalo y dirección), anular, deshacer envío y reabrir. Estado nuevo `cancelled`
  (DB v3: columna `cancelled_at`). Precarga de usuarios en el listado.
- Formulario: si `?req=` apunta a una solicitud no pendiente, usa la más antigua pendiente.

## 0.5.0
- Plantillas de email editables en Ajustes (asunto y cuerpo, texto plano, en francés por defecto): invitación,
  recordatorio, confirmación al médico, aviso interno de nueva elección y aviso interno de reembolso tras el envío.
  Marcadores: `{first_name}` `{last_name}` `{email}` `{form_url}` `{gift}` `{address}` `{year}` `{site_name}` `{request_id}`.
  Solo se guarda lo que difiere de la plantilla de fábrica. Botón para enviar un email de prueba.
- Sin validación de formato de dirección/teléfono (decisión: el formulario atiende a varios países).
