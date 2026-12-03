# Changelog

## 0.1.0
- Esqueleto inicial: tabla `ifmig_requests`, disparador en `ihc_payment_completed` (altas y renovaciones),
  banner no intrusivo + email, shortcode `[ifmi_gift_form]` con autorrelleno desde la ficha, listado de admin,
  marcar como enviado y exportación CSV.
- Slugs de dirección mapeados a los campos de UMP (`address`, `zip`, `city`, `Numero_de_telephone`).
- Ajuste opcional "un único regalo por usuario" (desactivado por defecto: los pagos son anuales y las renovaciones también dan regalo).
- País: se lee de `ihc_country` (código ISO de UMP) y se muestra como nombre vía `ihc_get_countries()`.
