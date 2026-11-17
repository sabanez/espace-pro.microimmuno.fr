# Changelog — Divi-child (espace-pro.microimmuno.fr)

Solo se documentan los cambios hechos a partir de esta fecha; el historial anterior del tema no está recogido aquí.

## 2026-11-17

### Añadido (`functions.php`)
- **Limpieza de la query string en las URLs de audio.** El shortcode `[audio]` de WordPress añade `?_=N` al MP3; en este sitio cualquier archivo de `uploads` con query string acaba en un 302 a la home, por lo que el reproductor recibía HTML y fallaba (`DEMUXER_ERROR_COULD_NOT_OPEN`, "Error 4") en `/podcast-capsule-de-formation-formule-eid/`.
  - Filtro `wp_audio_shortcode` (prioridad 99) que limpia el `src`.
  - Respaldo con buffer de salida en `template_redirect` (prioridad 1): limpia el `src` de `<audio>`/`<source>` con extensión de audio en el HTML final. Solo front-end. Envía la cabecera `X-Audio-Fix: 1` para diagnóstico.
  - Probado en producción: la cabecera aparece y el `src` sale sin `?_=1`.
  - Pendiente: la causa real (qué regla redirige los archivos de `uploads` con query string; no es código del repo) sigue sin localizar. El MP3 se sirve además sin `Content-Length`/`Accept-Ranges`.

## 2026-11-10

### Añadido (`functions.php`)
- **Bypass de la redirección de UMP para administradores en el Visual Builder de Divi.** UMP redirige a los usuarios con sesión iniciada que abren la página de registro (`/inscription/`), lo que impedía abrir el editor visual con la cuenta de admin.
  - Se activa solo si la URL lleva `et_fb` o `et_pb_preview` Y el usuario tiene la capacidad `edit_pages`.
  - En ese caso se quitan los callbacks de `ihc_action_general_init` (prioridad 1) solo para esa petición; también se omiten las restricciones de UMP de esa petición.
  - Para visitantes normales nada cambia: siguen siendo redirigidos.
  - Cómo probar: con sesión de admin, abrir `/inscription/?et_fb=1` (o el botón "Activar Visual Builder"); sin `et_fb`, la redirección sigue ocurriendo.
  - No probado en el sitio real todavía.

## 2026-11-03

### Añadido (`functions.php`)
- **Autorrelleno de la especialidad en el alta de UMP.** En el formulario `#createuser` (página `/inscription/`), cuando el desplegable `prefession` vale `Pharmacien`, el desplegable `specialites` toma `Pharmacien / Pharmacienne`.
  - Solo cliente (JavaScript en `wp_footer`, prioridad 99); no se ejecuta con sesión iniciada.
  - Se aplica al cambiar la profesión y también al cargar la página.
  - Si luego se cambia la profesión, la especialidad no se vacía; el usuario puede cambiarla a mano.
  - El servidor no lo valida ni lo corrige.
  - Los nombres reales de los campos en UMP son `prefession` y `specialites` (con esa ortografía). Si se renombran en UMP, hay que actualizar el snippet.
  - Comprobado en la página real ejecutando la misma lógica en el navegador, sin enviar el formulario.
