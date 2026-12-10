# Auditoría normativa y técnica ampliada

**Fecha:** 8 de diciembre de 2026. **Código revisado:** commit `82cc43c` (rama `main`) y las correcciones de este documento.
**Origen:** las observaciones de Tecnología ([revisión técnica](revision-tecnologia-2026-12.md)) eran una muestra. Esta auditoría busca lo que esa muestra no cubría, con normas externas y herramientas automáticas.

Convenciones de [docs/README.md](README.md): *verificado* significa comprobado con una prueba o una ejecución; *implementado*, constatado en el código. Los hallazgos nuevos llevan el prefijo **N**.

## Conclusión

- Las herramientas encontraron cinco problemas técnicos que la revisión anterior no tenía (N1–N5). Ya están corregidos y probados.
- Quedan dos brechas de seguridad que dependen de una decisión: el segundo factor de autenticación (N6) y la política de contraseñas (N7).
- Lo demás es institucional: base jurídica, plazos de conservación, derechos de los titulares, evaluación de impacto, proveedores y contratos.
- **La aplicación sigue limitada a datos ficticios** hasta que Tecnología repita la evaluación y la institución tome las decisiones de la [matriz legal](#matriz-legal-y-de-protección-de-datos).

## Método

| Frente | Herramienta o referencia | Resultado |
| --- | --- | --- |
| Dependencias | `composer audit` | 16 avisos nuevos en Laravel, publicados el 3 y 4 de diciembre (N1). Corregido. |
| Análisis estático de tipos | Larastan 3 (PHPStan), nivel 6, sobre `app`, `legacy`, `routes`, `config` y `database` | 157 avisos: 89 de tipos sin declarar, 31 de variables de vistas incluidas (falsos positivos del patrón `require`) y 22 de propiedades mágicas de Eloquent. Los que eran código real se tratan en N3. |
| Patrones inseguros | Semgrep 1.188 (reglas `p/php`, `p/owasp-top-ten`, `p/secrets`, `p/javascript`) | 5 resultados, ninguno explotable. Detalle en [falsos positivos](#resultados-descartados). |
| Secretos en el historial | Búsqueda de patrones de claves, tokens y archivos sensibles en todo `git log -p` | Nada. gitleaks no se pudo instalar en este equipo, así que la búsqueda se hizo con expresiones regulares propias. |
| Aplicación en ejecución | Rutas sensibles, cabeceras y cookies con `curl`; navegación autenticada con la consola abierta | Faltaba la CSP (N2). `/.env`, `composer.json` y los registros no se sirven. Cookies `Secure`, `HttpOnly` y `SameSite=Strict`. |
| Pruebas de mutación | Infection 0.35, acotada a `app/Security`, `app/Services/AttentionDrafts.php` y `app/Services/Accounts` | Ver D4 en la [revisión técnica](revision-tecnologia-2026-12.md#estado-de-las-correcciones). |
| Seguridad de aplicaciones | OWASP ASVS 5.0, nivel 2 | [Matriz ASVS](#matriz-owasp-asvs-50-nivel-2) |
| Protección de datos | LOPDP de Ecuador y su reglamento; normas de salud; política de datos personales de la IFRC | [Matriz legal](#matriz-legal-y-de-protección-de-datos) |

**No se pudo ejecutar:**

- **OWASP ZAP:** no hay Java ni Docker en el equipo. Se reemplazó por la revisión manual de cabeceras y rutas.
- **Prueba automática de accesibilidad (axe o pa11y):** no se ejecutó. La accesibilidad se revisó a mano en las auditorías de interfaz anteriores ([calidad y trazabilidad](calidad-y-trazabilidad.md)). WCAG 2.2 AA queda **sin verificar con herramienta**.

## Hallazgos técnicos

| ID | Hallazgo | Evidencia | Corrección | Estado |
| --- | --- | --- | --- | --- |
| N1 | Laravel 13.40 con 16 avisos de seguridad publicados después de la revisión del 2 de diciembre | `composer audit`. Uno es de severidad alta: agotamiento de recursos con exponentes extremos en la validación numérica. Hay además una evasión del vencimiento de las URL firmadas, un XSS en atributos de componentes Blade y una evasión de la regla `exists` en MySQL. | Laravel 13.46.0 y dependencias. `composer audit` sin avisos y suite completa en verde. | **Corregido** |
| N2 | Sin política de seguridad de contenido (CSP), y `X-Powered-By` revelaba la versión de PHP | Cabeceras de `/login` en el servidor local | `SecureResponse` envía una CSP sin `unsafe-inline` ni `unsafe-eval`: scripts, estilos y conexiones solo del propio sitio, e imágenes también del servidor de teselas configurado. Retira `X-Powered-By`. Se probó navegando el panel, la ficha y el mapa: ningún bloqueo propio. El único bloqueo visto fue el script de Laravel Boost, que solo existe en desarrollo. | **Corregido** |
| N3 | Código inalcanzable con una función inexistente | Larastan: `legacy/index.php` llamaba a `manageOperators()`, que no existe. Si se hubiera alcanzado, habría dado un error 500. No se alcanzaba porque `LegacyController` redirige `?vista=operadores` a `/users`. También sobraban `operadores-vista.php`, `welcome.blade.php`, una constante y una función sin uso, y un `if (true)`. | Retirados. | **Corregido** |
| N4 | Datos personales sin plazo de eliminación fuera de las fichas | Las invitaciones vencidas, las solicitudes de cuenta aprobadas o rechazadas (nombre, correo, usuario) y los eventos de seguridad (IP) no se borraban nunca. | Comando diario `aph:purge-retained` (03:30). Borra las invitaciones vencidas y las solicitudes resueltas hace más de `APH_RETENTION_REQUESTS_DAYS` días (90 por defecto). Los eventos de seguridad se borran solo si se define `APH_RETENTION_SECURITY_EVENTS_DAYS`, porque ese plazo lo fija la institución. | **Corregido**; plazo de eventos pendiente |
| N5 | La solicitud de cuenta pide datos personales sin informar para qué | `resources/views/security/register.blade.php` | Texto breve de finalidad y conservación en el formulario. Enlace al aviso de privacidad institucional en el registro y en el inicio de sesión si se define `APH_PRIVACY_URL`. | **Corregido (aplicación)**; el aviso lo redacta la institución |
| N6 | Sin segundo factor de autenticación | El ingreso es solo usuario y contraseña. La prueba `test_login_needs_only_username_and_password` lo fija así. | ASVS nivel 2 exige varios factores para una aplicación con datos de salud. Lo preferible es el inicio de sesión institucional (SSO) con MFA, si Cruz Roja tiene Microsoft Entra ID o Google Workspace. Si no, una app TOTP con códigos de recuperación. | **Decisión pendiente** |
| N7 | La política de contraseñas contradice ASVS y NIST SP 800-63B | `PasswordPolicy` exige mayúscula, minúscula, número y símbolo, y prohíbe espacios, tildes y ñ. ASVS 5.0 pide no imponer reglas de composición y admitir cualquier carácter imprimible. | Longitud mínima de 8 (recomendado 15), cualquier carácter, sin reglas de composición. Mantener el filtro de contraseñas filtradas y comunes. Cambia la política vigente, así que se aplica cuando se apruebe. | **Decisión pendiente** |
| N8 | Cambiar la contraseña depende de un servicio externo | `PasswordPolicy` consulta `api.pwnedpasswords.com` y, si no responde, rechaza la contraseña. Solo envía los 5 primeros caracteres del hash SHA-1 (anonimato k), no la contraseña. | En el servidor institucional, permitir esa salida en el cortafuegos o reemplazarla por una lista local. Si no, nadie podrá activar su cuenta ni cambiar la contraseña. | **Institucional** |
| N9 | Las teselas del mapa revelan al proveedor la zona consultada | El navegador pide las teselas a `tile.openstreetmap.org` con la IP del usuario. Al abrir una ficha, eso incluye la zona del evento. Amplía T8. La política de uso de OpenStreetMap tampoco admite un uso institucional intensivo. | Elegir el proveedor de teselas junto con el geocodificador (T8). La CSP ya se ajusta sola al proveedor configurado en `APH_MAP_TILES`. | **Institucional** |
| N10 | El dominio de correo de Cañar podría estar mal escrito | `config/institution.php`: `caniar.cruzroja.org.ec` | Confirmar con Tecnología el dominio real. Si está mal, nadie de Cañar puede solicitar cuenta. | **Por confirmar** |

## Matriz OWASP ASVS 5.0, nivel 2

Resumen por capítulo. **Cumple** quiere decir que no se encontraron incumplimientos en la revisión del código y de las pruebas; no es una certificación.

| Capítulo | Estado | Evidencia o brecha |
| --- | --- | --- |
| Codificación y saneamiento | Cumple | Salida con `h()` / Blade escapado. SQL siempre con consultas preparadas; Semgrep no encontró concatenaciones con datos del usuario. |
| Validación y lógica de negocio | Cumple | Validación en servidor de cada campo de la ficha; control de versión contra la doble edición; límites de frecuencia en el ingreso, el registro, la activación y los borradores. |
| Seguridad del navegador | Cumple tras N2 | CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` y HSTS con HTTPS. |
| API y servicios web | Cumple | Solo rutas internas en JSON (sesión y borradores), autenticadas y con CSRF. |
| Manejo de archivos | Cumple | Foto de perfil: tipo comprobado con `getimagesize`, máximo 1 MB y 2048 px, guardada en la base, nunca en una ruta pública. |
| Autenticación | **No cumple** | Falta el segundo factor (N6) y la política de contraseñas no se ajusta (N7). Cumple el límite de intentos, la comparación en tiempo constante, bcrypt y la activación con un código de 6 dígitos (10 minutos, 5 intentos). |
| Gestión de sesiones | Cumple | Cookie cifrada, `Secure`, `HttpOnly` y `SameSite=Strict`; nueva sesión al ingresar; cierre por 10 min de inactividad o 8 h en total; cierre de las demás sesiones al cambiar la contraseña o el perfil. |
| Autorización | Cumple | Ámbito por provincia aplicado en el servidor; solo el superadministrador opera en ámbito nacional; pruebas de acceso cruzado entre provincias. |
| Criptografía | Cumple | AES-256-CBC con MAC (APP_KEY) para fichas, historial y borradores; `random_bytes` y `random_int` para tickets y códigos. La custodia de la APP_KEY es institucional (T7). |
| Comunicaciones | Institucional | La aplicación exige HTTPS en producción; el certificado y la configuración TLS son del servidor. |
| Configuración | Cumple con condiciones | `APP_DEBUG=false` en la plantilla; dependencias sin avisos (N1). El servidor no debe publicar nada fuera de `public/` ([instalación](instalacion-vps.md)). |
| Protección de datos | Cumple tras N4 y N5 | `Cache-Control: no-store`, campos clínicos cifrados, exportación sin identificativos por defecto. Los plazos de las fichas son institucionales. |
| Registro de seguridad y errores | Parcial | Se registran ingresos, rechazos, lecturas, escrituras y exportaciones. **Falta** alertar ante patrones anómalos, como muchas exportaciones o intentos fallidos. Hoy hay que revisar la tabla a mano. |

## Matriz legal y de protección de datos

La aplicación aporta controles técnicos; la base jurídica, los plazos y los procedimientos los decide la institución. **Esta matriz es técnica: Asesoría Jurídica debe confirmar las normas aplicables y su vigencia antes de citarla en un documento formal.** Esto vale en especial para los reglamentos del MSP, porque Cruz Roja no es una entidad pública.

| Requisito | Norma de referencia | Qué aporta la aplicación | Qué falta decidir o hacer |
| --- | --- | --- | --- |
| Base jurídica para tratar datos de salud | LOPDP (datos sensibles) | — | Base jurídica de cada tratamiento: atención prehospitalaria, estadística y exportación a terceros |
| Transparencia | LOPDP (derecho a ser informado) | Aviso breve en el registro de personal y enlace configurable (N5) | Aviso de privacidad institucional para el personal; cómo y cuándo se informa al paciente atendido |
| Minimización | LOPDP; política de la IFRC | 31 campos definidos; exportación sin identificativos | Qué campos son necesarios para cada finalidad |
| Conservación | LOPDP; normas de salud sobre la historia clínica | Plazos para borradores, invitaciones y solicitudes (T3, N4) | Plazo de las fichas y del historial; plazo de los eventos de seguridad; proceso de supresión |
| Derechos del titular (acceso, rectificación, eliminación, oposición, portabilidad) | LOPDP | Edición con historial y exportación por provincia | Procedimiento y responsable. **Atención:** como el documento ahora está cifrado (T6), buscar las fichas de un paciente por su cédula requiere un comando que descifre y compare. No existe todavía; conviene crearlo antes de usar datos reales. |
| Seguridad del tratamiento | LOPDP; ISO 27001:2022, anexo A, como referencia | Cifrado, control de acceso, auditoría y matriz ASVS | Cifrado del volumen y de las copias, y restauración probada (T7) |
| Notificación de vulneraciones | LOPDP (aviso a la Superintendencia de Protección de Datos y a los titulares) | Registro de eventos de seguridad | Procedimiento de respuesta a incidentes y alertas (capítulo de registro de la ASVS) |
| Evaluación de impacto | LOPDP (tratamiento a gran escala de datos sensibles) | Esta auditoría y la revisión técnica sirven de insumo | La evaluación formal |
| Delegado de protección de datos | LOPDP | — | Designación |
| Encargados del tratamiento | LOPDP | Lista de terceros: geocodificador, teselas, verificador de contraseñas filtradas, hosting de pruebas | Contratos o acuerdos con cada uno, o reemplazarlos (T8, N8, N9) |
| Datos en acción humanitaria | Política de protección de datos personales de la IFRC; *Handbook on Data Protection in Humanitarian Action* (CICR) | Datos ficticios en desarrollo; acceso por provincia | Alinear con la política de la IFRC que adopte la Sociedad Nacional |

## Resultados descartados

- **Semgrep, `echoed-request`** (`legacy/index.php`, dirección automática): la respuesta es JSON con `Content-Type: application/json` y se codifica con `json_encode`.
- **Semgrep, `tainted-sql-string` y `tainted-callable`** (listado de fichas): `LIMIT` y `OFFSET` se calculan con una constante y un entero validado con `FILTER_VALIDATE_INT`; no entra texto del usuario.
- **Semgrep, `detected-bcrypt-hash`** (`AuthController`): es un hash ficticio a propósito. Iguala el tiempo de respuesta cuando el usuario no existe, para que no se pueda averiguar qué usuarios hay.
- **Semgrep, `npm-missing-minimum-release-age`**: `.npmrc` ya desactiva los scripts de instalación. Retrasar las versiones nuevas es una mejora opcional.
- **Larastan, variables posiblemente indefinidas** en `*-vista.php`: las define `legacy/index.php` antes del `require`.

## Cómo repetir esta auditoría

```powershell
composer audit
```

```powershell
php -d memory_limit=2G vendor/bin/phpstan analyse
```

```powershell
php artisan test --compact
```

```powershell
vendor/bin/infection --filter=app/Security,app/Services/AttentionDrafts.php,app/Services/Accounts --only-covering-test-cases --threads=1
```

Semgrep y gitleaks no son dependencias del proyecto. Se instalan aparte: Semgrep con `pip` en un entorno virtual y gitleaks desde sus versiones publicadas.
