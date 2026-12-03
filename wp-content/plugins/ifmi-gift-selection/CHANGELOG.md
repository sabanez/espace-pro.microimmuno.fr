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
