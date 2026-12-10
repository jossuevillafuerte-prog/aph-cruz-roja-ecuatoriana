# Seguridad y privacidad: estado vigente

Revisión técnica documental: 25 de noviembre de 2026. Sustituye las referencias a MFA y mínimo de seis caracteres de documentos históricos. No es auditoría externa, dictamen legal ni certificación.

## Controles implementados

| Control | Implementación y límite |
| --- | --- |
| Autenticación | Guard web de Laravel, provider propio y accounts; usuario/contraseña, sin MFA ni Recordarme. La falta de MFA no cumple ASVS nivel 2 ([auditoría normativa](auditoria-normativa.md), N6). |
| Contraseña nueva | 8–72 caracteres ASCII; mayúscula, minúscula, número y símbolo de `. @ _ - ! # $ %`; sin espacios, tildes ni ñ. La política no se aplica retroactivamente a hashes importados. |
| Hash | Hash::make o password_hash bcrypt en adaptador. Máximo 72 evita truncamiento bcrypt. El provider no rehashea automáticamente al login. |
| Contraseñas filtradas | Prefijo SHA-1 de cinco caracteres a Pwned Passwords; cotejo local de sufijo. Rechazo ante filtración o indisponibilidad; no se envía contraseña completa. |
| Intentos | Cinco fallos por usuario y 50 por IP en cinco minutos. El usuario debe coincidir exactamente, también en tildes. Mensaje de login genérico. |
| Sesión | MySQL, payload cifrado, ID rotado al autenticar; credencial derivada de hash/revisión. |
| Tiempo | Aviso a ocho minutos, expiración a diez de inactividad y ocho horas absolutas. Con cambios sin guardar, la pantalla se pausa y la ficha se recupera al reingresar con el mismo usuario; los datos quedan solo en la memoria de esa pestaña durante 30 minutos. |
| Borradores | Tabla `drafts`, cifrados con APP_KEY, por cuenta y ficha dentro de su provincia. Máximo 64 KB, borrados al guardar la ficha y ocultos a los 7 días. `aph:purge-drafts` los elimina cada día (requiere el cron de `schedule:run`). Cada formulario abierto tiene su propia clave, así dos pestañas no se sobrescriben. El autoguardado no renueva la inactividad de la sesión. |
| Cookies | HttpOnly, SameSite Strict, Secure en producción, sin contraseña almacenada. HTTP local tiene excepción explícita. |
| Logout | POST+CSRF, invalidación de sesión y renovación de token; comunicación entre pestañas. |
| Autorización | Middleware nacional y consultas limitadas por provincia; edición/eliminación de cualquier ficha del ámbito, con auditoría. |
| Cabeceras | no-store, nosniff, X-Frame-Options DENY, strict-origin, HSTS bajo HTTPS, Permissions-Policy y CSP propia: scripts, estilos y conexiones solo del sitio; imágenes también del servidor de teselas configurado. Sin `X-Powered-By`. |
| Entrada y salida | Validación de campos/catálogos, consultas parametrizadas y escape HTML en vistas. |
| Edición de cuentas | Correo único, dominios exactos, hash solo si nueva clave, revocación de sesiones/invitaciones, no suspenderse a sí mismo ni dejar el sistema sin un superadministrador con acceso; un correo verificado no cambia con las invitaciones deshabilitadas. |
| Auditoría | cambios para fichas; security_events para acceso, salidas y administración. Las escrituras de fichas, recursos y perfil se registran en la misma transacción; los rechazos usan application_write_rejected o record_access_denied. No almacén inmutable independiente. |

Email institucional valida pertenencia a una lista, no existencia del buzón ni concordancia obligatoria con la provincia asignada. Las invitaciones prueban control del correo al activarse; no constituyen un segundo factor en cada login. legacy_access permite acceso temporal sin verificación y no tiene interruptor abierto en la interfaz.

## Clasificación y tratamiento

| Datos | Ubicación | Tratamiento requerido |
| --- | --- | --- |
| Identificación y salud | atenciones.datos (campos sensibles cifrados en `_cifrado`), cambios.detalle (cifrado), drafts.payload (cifrado) | Acceso por necesidad funcional, cifrado de almacenamiento/respaldos y retención aprobada. |
| Coordenadas | JSON de ficha, geocodificación y salidas | Referencia aproximada; evitar difusión no autorizada. |
| Identidades de personal | accounts, operadores, perfiles | Gestión de altas/bajas y exactitud de roles. |
| Credenciales | Hashes de accounts/operadores/usuarios | No exportar ni exponer; APP_KEY fuera de repositorio. |
| Sesiones y eventos | sessions, security_events, logs | Acceso de soporte restringido. `aph:purge-retained` borra los eventos de seguridad solo si se define `APH_RETENTION_SECURITY_EVENTS_DAYS`. |
| Solicitudes e invitaciones | registration_requests, account_invitations | `aph:purge-retained` borra cada día las invitaciones vencidas y las solicitudes resueltas hace más de `APH_RETENTION_REQUESTS_DAYS` días (90). |

Desde el 02/12/2026 la aplicación cifra con APP_KEY (AES-256-CBC con MAC, `App\Security\RecordCipher`) el nombre, documento, diagnóstico descrito, código y descripción CIE-10, observaciones, dirección del evento, zona afectada y médico de recepción de cada ficha, y el detalle completo de `cambios`. Quedan en claro, para el panel y los filtros SQL: fecha, hora, cantón, código APH, evento, sexo, edad, nacionalidad, condición, discapacidad, recurso, destino, kilometrajes, combustibles y coordenadas. Una ficha alterada en la base no se muestra (falla la verificación del MAC). Quien tenga la base **y** la APP_KEY puede leer todo: custodiarlas por separado. El volumen y las copias externas cifradas dependen de infraestructura pendiente. PDF/XLSX/GeoJSON dejan el control de acceso de la aplicación al descargarse: custodiar destino, impresión y compartición. El Excel normal omite nombre, documento, dirección, diagnóstico descrito, observaciones y médico de recepción; el completo exige una acción explícita y se audita como `exportar-completo:<provincia>`. La dirección automática envía al proveedor solo coordenadas redondeadas (3 decimales por defecto) y puede desactivarse con `APH_REVERSE_GEOCODING=false`.

## Límites y decisiones pendientes

- Seleccionar proveedor de alojamiento y de georreferenciación; valorar envío de coordenadas a terceros y reglas de uso/capacidad.
- Formalizar propósito, base jurídica, información a titulares, conservación, supresión, atención de solicitudes y contratos con encargados; revisión institucional para datos de salud.
- Definir acceso de soporte/DBA y protección de auditoría, copias, secretos y cuentas privilegiadas.
- Revisar riesgo residual de ausencia de MFA y excepción temporal de correos; no declarar conformidad por aplicar una longitud de contraseña.
- Hacer prueba de carga, revisión de seguridad independiente, accesibilidad y restauración antes del servicio definitivo.

## Referencias normativas

Las normas de documentación y calidad se relacionan en [calidad y trazabilidad](calidad-y-trazabilidad.md). Para seguridad de información y salud, la institución puede evaluar ISO/IEC 27001, ISO/IEC 27002 e ISO 27799 con especialistas y textos oficiales vigentes. Esta entrega no evalúa cláusulas ni declara cumplimiento. No se ha emitido una determinación de cumplimiento de protección de datos ecuatoriana.
