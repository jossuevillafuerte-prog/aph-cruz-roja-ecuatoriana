# Registro de cambios

Formato inspirado en Keep a Changelog. El proyecto aún no tiene versiones etiquetadas; se registran entregas por fecha.

## [Sin publicar como versión] — 2026-12-08 (auditoría ampliada)

Resultado de la [auditoría normativa](docs/auditoria-normativa.md) (N1–N10). Requiere el cron de `schedule:run`. Variables nuevas opcionales: `APH_PRIVACY_URL`, `APH_RETENTION_REQUESTS_DAYS` (90 por defecto) y `APH_RETENTION_SECURITY_EVENTS_DAYS`.

### Seguridad
- Laravel actualizado a 13.46.0 (16 avisos publicados, uno de severidad alta) (N1).
- Política de seguridad de contenido (CSP) sin scripts ni estilos en línea; retirada la cabecera `X-Powered-By` (N2).

### Corregido
- Retirado código inalcanzable que llamaba a una función inexistente (`manageOperators`), la vista de operadores y la plantilla `welcome` sin uso (N3).
- Las invitaciones vencidas, las solicitudes de cuenta resueltas y, si se configura, los eventos de seguridad se eliminan cada día con `aph:purge-retained` (N4).

### Añadido
- Aviso breve sobre el uso de los datos en la solicitud de cuenta y enlace configurable al aviso de privacidad institucional (N5).
- `docs/auditoria-normativa.md`: hallazgos, matriz OWASP ASVS 5.0 nivel 2 y matriz legal (LOPDP, salud, IFRC).
- Larastan (nivel 6) como dependencia de desarrollo.

## [Sin publicar como versión] — 2026-12-02 (correcciones)

Correcciones de la [revisión técnica](docs/revision-tecnologia-2026-12.md). **Antes de `php artisan migrate`, hacer un respaldo verificado**: la migración cifra las fichas y el historial existentes con APP_KEY, y sin esa clave no se recuperan. Requiere el cron de `schedule:run`. Variables nuevas opcionales: `APH_REVERSE_GEOCODING` y `APH_REVERSE_PRECISION`.

### Seguridad
- Cifrado de aplicación (APP_KEY) del nombre, documento, diagnóstico descrito, código y descripción CIE-10, observaciones, dirección, zona afectada y médico de recepción, y de todo el historial de cambios. Una ficha alterada en la base no se muestra (T6).
- El Excel por defecto omite los datos identificativos; el completo es una opción explícita, con aviso, y se audita como `exportar-completo` (T9).
- La dirección automática envía coordenadas con 3 decimales (≈ 110 m) y puede desactivarse (T8).
- Symfony actualizado (5 avisos de seguridad corregidos) y retirada la librería de segundo factor sin uso (D2, D3).
- Solo el superadministrador puede operar en ámbito nacional.

### Corregido
- Los borradores vencidos se eliminan cada día con `aph:purge-drafts` (T3).
- Dos fichas abiertas a la vez ya no comparten borrador (T4).
- Una solicitud de cuenta con nombre completo de más de 200 caracteres se rechaza al enviarla y ya no provoca un error al aprobarla (T5).
- Las fichas de demostración no entran en el panel, el Excel ni el GeoJSON (D5).

### Cambiado
- La validación de la ficha se dividió en reglas pequeñas, y `LegacyController` y `UsersController` en métodos y servicios (`app/Services/Accounts`) (T1 parcial, T2).
- Retirado `legacy/dashboard-analitica.php`, que no se usaba (D6).

### Añadido
- `docs/desarrollo-seguro-con-ia.md`: reglas para desarrollar con un asistente de IA.
- PHPMD e Infection como dependencias de desarrollo.

## [Sin publicar como versión] — 2026-12-02 (revisión)

Solo documentación; el código de la aplicación no cambia.

### Añadido
- `docs/revision-tecnologia-2026-12.md`: verificación de las observaciones de Tecnología (T1–T9) y hallazgos propios (D1–D5), con el estado actual, la corrección propuesta y un plan por fases. La aplicación queda limitada a datos ficticios hasta una nueva evaluación.
### Corregido
- `docs/seguridad.md` decía que los borradores se purgan a los 7 días. Se ocultan a esa edad, pero solo se eliminan cuando se guarda otro borrador.

## [Sin publicar como versión] — 2026-11-26

Requiere ejecutar `php artisan migrate` (tabla `registration_requests`). Variable nueva opcional: `APH_POWERBI_URL`.

### Añadido
- Inicio de sesión en dos mitades: collage de fotos a la izquierda (archivos JPG, PNG o WebP en `public/collage`, máximo 5; sin fotos se muestran los pictogramas institucionales) y formulario a la derecha.
- Botón «Ver tablero Power BI» en el inicio de sesión, visible solo si `APH_POWERBI_URL` tiene una dirección https.
- Solicitud de cuenta pública (`/register`): nombres, apellidos, provincia, correo institucional de esa provincia o nacional y usuario. Avisa por correo a los superadministradores activos; en Usuarios Nacionales aparece con Aprobar o Rechazar. Aprobar crea el técnico provincial inactivo y envía la activación. La respuesta no revela si el usuario o el correo ya existen.
- Ficha de atención en 4 pasos (Evento y despacho, Paciente, Valoración y diagnóstico, Traslado y cierre). Cada paso se colorea: verde con todos sus datos obligatorios, amarillo con parte, rojo sin ninguno o con errores. Una barra inferior fija resume lo que falta para cerrar.
- Mapa corporal en el paso de valoración: tocar una zona sugiere códigos CIE-10 frecuentes y filtra el listado por su rango (S00–S99, T00–T07). Elegir primero el código marca la zona; si no coincide, se avisa con «Cambiar zona». Campo nuevo `AE` (Zona afectada) en la ficha, la hoja de impresión y la columna «Zona_afectada» del Excel.
- Opciones de un toque en lugar de desplegables para tipo de documento, sexo, condición, discapacidad y combustibles.

### Cambiado
- Cerrar una atención exige los datos de los pasos 1 y 2, el diagnóstico descrito, la localidad de destino y el médico de recepción (y el número de documento salvo paciente no identificado). Guardar pendiente sigue pidiendo solo la fecha; las correcciones de fichas cerradas mantienen la regla anterior (fecha, código APH, cantón).
- El número de hoja de atención es el primer campo y va destacado.
- Dirección del evento y localidad de destino se marcan solo en el mapa; «Quitar punto» borra también la dirección.
- El encabezado queda fijo al desplazarse; en móvil ocupa una sola fila.

## [Sin publicar como versión] — 2026-11-25

Requiere ejecutar `php artisan migrate` (columnas `atenciones.solicitud` y `atenciones.fecha`, índices y tabla `drafts`).

### Añadido
- Borrador de ficha en el servidor: se guarda cifrado a los 3 segundos de dejar de escribir, se ofrece restaurar o descartar al volver y se borra al guardar la ficha o a los 7 días. No prolonga una sesión inactiva.
- Atajos de teclado: Ctrl+S (Cmd+S) guarda la ficha y «/» enfoca la búsqueda de Usuarios Nacionales.

### Cambiado
- Los filtros Todas, Cerradas y Pendientes del listado son pestañas con `aria-current`; ya no se desactivan al pulsarlos de nuevo.
- El panel muestra los últimos 12 meses por defecto, con periodo configurable y un máximo de 10.000 atenciones. El listado provincial se pagina.

### Corregido
- Pérdida de fichas al vencer la sesión o fallar la red, y de direcciones al marcar el mapa.
- Mensajes de error que no se mostraban, límite de intentos evadible y bloqueo del superadministrador.
- Historial con motivos reales, conservación de datos adicionales y responsable con usuario.
- Auditoría que distingue escrituras, rechazos y lecturas; fichas duplicadas por doble envío.
- Pruebas que se detienen antes de usar una base distinta de `aph_test`.
- Buscador CIE-10, creación y exportación para el superadministrador.
- Interfaz: foco conservado al filtrar el panel con teclado, ayudas visibles en botones de solo icono, estados vacíos con acción, filtros de atenciones compactos, pesos tipográficos hasta 600 y textos de al menos 12 px, movimiento reducido respetado (también en los mapas) y aviso al abandonar una ficha sin guardar.
- Usuarios nacionales: etiquetas en los filtros, confirmación al desactivar una cuenta y editor como panel lateral.
- Formularios: errores junto a cada campo, resumen enlazado y enfocable, validación al salir del campo, usuario conservado en el login y mensajes de validación en español.
- Plantilla `.env.example`: `APP_LOCALE=es`, `LOG_STACK=daily` y `LOG_LEVEL=warning`.
- Migración de cuentas reintentable y reversiones que no borran datos.
- Abrir una ficha con datos incompletos ya no produce un error 500.
- Marcar, quitar o aplicar una ubicación del mapa ahora guarda el borrador y activa el aviso de cambios sin guardar.
- Scripts y estilos con versión según la fecha del archivo (`?v=`): tras un despliegue el navegador descarga lo nuevo aunque el hosting guarde caché 7 días.

## [Sin publicar como versión] — 2026-11-17

### Cambiado
- Dashboard con accesos a módulos según rol; retirados búsqueda por hoja y gráficos de recurso individual y CIE-10.
- Política unificada de nuevas contraseñas: 8–72 caracteres, mayúscula, minúscula, número y símbolo permitido.
- Separación uniforme entre títulos y contenido.

### Corregido
- Edición administrativa con persistencia, retorno explícito a Usuarios Nacionales y conservación de contraseña vacía.
- Errores del modal limitados al usuario editado y limpiados al cerrarlo.
- Gestión de sesión propia tras edición y envío de formularios con un campo action.
- Mensajes diferenciados para requisitos, contraseña filtrada e indisponibilidad del verificador externo.

### Documentación
- Paquete documental 1.0: arquitectura, rutas/permisos, diccionario físico (18 tablas, 113 campos, 8 FK), ERD y JSON institucional.
- Guías de instalación, configuración, operaciones/recuperación, seguridad, manual por rol y calidad/trazabilidad.
- Índice central y separación explícita de antecedentes históricos y política vigente.
- Revisión de cobertura técnica, operaciones, repositorio y normas en docs/estado-documentacion.md.
- Política vigente actualizada; documentos anteriores identificados como históricos.

## Entrega previa — 2026-11-13

- Navegación, gestión de usuarios e indicadores de atenciones (commit 563c064).
- Publicación inicial de la aplicación Laravel/MySQL (commit bfd25d1).
