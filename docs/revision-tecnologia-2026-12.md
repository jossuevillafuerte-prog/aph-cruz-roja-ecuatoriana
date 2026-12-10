# Revisión técnica para despliegue institucional

**Fecha:** 2 de diciembre de 2026. **Código revisado:** commit `c20420a` (rama `main`).
**Origen:** observaciones del área de Tecnología sobre la instalación en servidores institucionales y el uso de datos reales de pacientes.

Este documento contrasta cada observación con el código, separa lo que **era** en `c20420a` de lo que **se corrigió**, y fija las condiciones para repetir la evaluación. El [estado de las correcciones](#estado-de-las-correcciones) está al final. Las correcciones siguen las reglas de [desarrollo seguro asistido por IA](desarrollo-seguro-con-ia.md). Usa las convenciones de [docs/README.md](README.md): *verificado* significa que se comprobó con una prueba o una ejecución, e *implementado* que se constató en el código.

## Conclusión

Todas las observaciones técnicas de Tecnología se confirmaron en el código. Ninguna exige rehacer la aplicación, pero las cuatro primeras deben corregirse antes de un servidor institucional. La protección de datos de salud depende en parte de la aplicación y en parte de decisiones institucionales que la aplicación no puede tomar.

**Hasta repetir la evaluación, la aplicación solo debe usarse con datos ficticios.** Así se ha usado hasta ahora (ver [Datos usados en desarrollo y demostraciones](#datos-usados-en-desarrollo-y-demostraciones)).

## Método

- Lectura de los archivos señalados y reproducción de los fallos en la base de pruebas `aph_test`. Las reproducciones se deshicieron con `ROLLBACK`.
- Complejidad medida con PHPMD 3, duplicación con jscpd y pruebas de mutación con Infection 0.35 (cobertura PCOV).
- 92 pruebas automáticas de PHPUnit en verde sobre el commit revisado.
- No se modificó código de la aplicación para esta revisión.

## Observaciones de Tecnología

| ID | Observación | Resultado | Evidencia | Estado actual | Corrección propuesta | Prioridad |
| --- | --- | --- | --- | --- | --- | --- |
| T1 | El flujo de fichas mezcla reglas, consultas y presentación en un archivo | **Confirmada** | `legacy/index.php` (638 líneas): valida, consulta con PDO, guarda recursos y emite el HTML en el mismo script. `validate()` en `legacy/modelo.php` tiene complejidad ciclomática 58 (umbral habitual: 10). | Funciona y tiene pruebas de extremo a extremo, pero un cambio en una regla de cierre obliga a tocar el archivo que también pinta la pantalla. | Extraer en este orden: (1) reglas de validación y cierre a clases en `app/Domain/Atenciones`; (2) consultas a un repositorio; (3) vistas Blade. Se hace paso a paso, con las pruebas actuales como red de seguridad. | Alta |
| T2 | La administración de cuentas concentra permisos, perfiles y revocación de sesiones en el controlador | **Confirmada** | `UsersController::applyUpdate()` (línea 69): 128 líneas, complejidad 35. Borra sesiones directamente en las líneas 93 y 167. | Decisiones de permiso, cambios de perfil y cierre de sesiones viven en un solo método. | Separar en `AccountPolicy` (quién puede cambiar qué), un servicio `AccountUpdates` (perfil) y un servicio `SessionRevocation`. El controlador solo coordina. | Alta |
| T3 | Los borradores vencidos permanecen en la base hasta que se guarda otro borrador | **Confirmada** | `AttentionDrafts::store()` (línea 52) es el único lugar que borra borradores vencidos. `find()` los oculta pero no los elimina, y no hay ninguna tarea programada. | Un borrador cifrado puede quedar en la base indefinidamente si nadie vuelve a escribir. La documentación de seguridad decía «purgados a los 7 días», lo que era inexacto (ver D1). | Comando `aph:purge-drafts` programado a diario con el planificador de Laravel, más una prueba que lo verifique. La purga dentro de `store()` se mantiene como respaldo. | Alta |
| T4 | Dos formularios abiertos pueden sobrescribir el mismo borrador | **Confirmada** | La clave del borrador es `nueva:<provincia>` para cualquier ficha nueva de la misma cuenta (`AttentionDrafts::newKey()`). Dos pestañas con fichas nuevas escriben en la misma fila. Además, guardar una de ellas borra el borrador de la otra (`legacy/index.php:250`). | Se puede perder el borrador de la segunda ficha. La ficha guardada no se pierde. | Clave por formulario: `nueva:<provincia>:<solicitud>`, usando el identificador de envío que ya existe. El borrador de una ficha existente queda ligado a su versión: si la versión cambió, se avisa en lugar de sobrescribir. | Alta |
| T5 | El registro acepta solicitudes que luego fallan al aprobarse por un límite de la base | **Confirmada y reproducida** | El formulario admite nombres y apellidos de hasta 100 caracteres cada uno. `accounts.name` es `varchar(200)`, y nombre + espacio + apellido llega a 201. Reproducción: `SQLSTATE[22001] Data too long for column 'name'`. | Una solicitud válida para el formulario provoca un error 500 al aprobarla. | Alinear las reglas del formulario con el esquema (límite conjunto o `accounts.name` de 201+), con una prueba del caso límite. | Media |
| T6 | Fichas e historial sin cifrado a nivel de aplicación | **Confirmada** | `atenciones.datos` (JSON) y `cambios.detalle` se guardan en claro (`legacy/modelo.php:319-343`). Solo `drafts.payload` está cifrado. Ya estaba documentado en [seguridad.md](seguridad.md). | El dato de salud está protegido por el control de acceso de la aplicación, no por cifrado. Quien acceda a la base o a una copia lo lee. | Cifrar con APP_KEY los campos identificativos y clínicos (nombre, documento, diagnóstico, observaciones, direcciones) en `atenciones` y en `cambios`. Mantener sin cifrar solo los campos que usan el panel y los filtros (fecha, provincia, estado, códigos). Requiere migración de datos y gestión de la clave. | Alta |
| T7 | La documentación no acredita cifrado del almacenamiento ni de los respaldos | **Confirmada** | [operaciones.md](operaciones.md) describe el procedimiento, pero el responsable de infraestructura figura como «Pendiente». | Es una guía, no una evidencia. | La aplicación no puede acreditarlo: lo acredita Tecnología en el servidor institucional (cifrado del volumen, copias cifradas, prueba de restauración). Se deja una lista de verificación en este documento. | Institucional |
| T8 | Coordenadas enviadas a un proveedor externo | **Confirmada** | `legacy/geocodificar.php`: el servidor envía latitud y longitud redondeadas a 4 decimales (unos 11 m) a `nominatim.openstreetmap.org`. El navegador descarga teselas de `tile.openstreetmap.org`. No se envían nombres, documentos ni diagnósticos. | Un tercero recibe la ubicación aproximada de cada evento atendido, sin datos del paciente. | Ofrecer tres opciones a la institución: (a) servidor propio de Nominatim y de teselas; (b) proveedor con contrato de encargado del tratamiento; (c) desactivar la dirección automática (`APH_REVERSE_URL` vacío). Además, reducir la precisión enviada a 3 decimales. | Institucional |
| T9 | Exportaciones y copias | **Confirmada** | El Excel incluye todos los campos de la ficha y el GeoJSON las coordenadas (`legacy/exportar.php`). Al descargarse salen del control de acceso. | Depende de la custodia del archivo descargado. | Registrar cada exportación (ya se audita), limitar las columnas identificativas a los roles que las necesiten y advertir en la pantalla de descarga. | Media |

## Hallazgos adicionales de esta revisión

| ID | Hallazgo | Evidencia | Corrección | Prioridad |
| --- | --- | --- | --- | --- |
| D1 | La documentación de seguridad afirmaba que los borradores se purgan a los 7 días | [seguridad.md](seguridad.md), fila «Borradores» | Corregido en esta revisión: ahora dice que se ocultan a los 7 días y que la purga automática está pendiente (T3). | Hecho |
| D2 | Cinco avisos de seguridad en dependencias de Symfony | `composer audit`: `symfony/http-kernel`, `symfony/routing` y `symfony/mailer` (corregidos en 7.4.24 / 8.1.12) | `composer update` de esos paquetes y nueva ejecución de las pruebas. | Alta |
| D3 | Dependencia sin uso: `pragmarx/google2fa` | El segundo factor se retiró; no hay código que use la librería. | Retirarla de `composer.json`. | Baja |
| D4 | La prueba de mutación no pudo concluir sobre parte del código | Infection sobre `app/Rules`, `app/Services`, `app/Support` y `app/Security`: 241 mutantes, 128 detectados, 0 sin detectar y 113 que superaron el tiempo límite (sobre todo en `AccountInvitations` y `AttentionDrafts`). | Pruebas unitarias más rápidas para esos dos servicios y nueva ejecución. | Media |
| D6 | Código muerto con consultas a fichas | `legacy/dashboard-analitica.php` no lo incluía ningún archivo. Se detectó al modificarlo: un error de sintaxis pasó las pruebas porque nada lo ejecutaba. | Retirado. | Hecho |
| D5 | Las fichas de demostración entran en el panel y en el Excel | `demo_lote` se conserva, pero el panel y la exportación no lo filtran ([calidad-y-trazabilidad.md](calidad-y-trazabilidad.md)) | Excluir `demo_lote` de panel y exportación, o vaciar la base antes de pasar a datos reales. | Media |

## Protección de datos: qué cubre la aplicación y qué decide la institución

La LOPDP clasifica los datos de salud como sensibles. La aplicación puede aportar controles técnicos, pero no puede decidir la base jurídica ni los plazos.

| Requisito | Qué existe hoy en la aplicación | Qué falta en la aplicación | Qué decide la institución |
| --- | --- | --- | --- |
| Base jurídica y finalidad | Nada (no le corresponde) | Mostrar la finalidad aprobada en la ficha y el registro | Base jurídica del tratamiento y finalidad |
| Minimización | 31 campos definidos (A–AE) | Marcar los obligatorios por finalidad y retirar los que no se aprueben | Qué datos son necesarios |
| Acceso | Roles (técnico provincial, superadministrador), ámbito por provincia, auditoría de lecturas, escrituras y exportaciones | Perfil de solo lectura; restringir columnas identificativas en exportaciones | Quién accede y con qué perfil |
| Conservación | Eliminación lógica (`eliminado`); borradores ocultos a los 7 días | Purga programada de borradores (T3); proceso de supresión al vencer el plazo | Cuánto tiempo se conserva cada dato |
| Cifrado | Sesiones y borradores cifrados; HTTPS | Cifrado de campos clínicos (T6) | Cifrado del volumen y de las copias (T7) |
| Copias y exportaciones | Procedimiento de respaldo documentado; exportaciones auditadas | Avisos y límites en exportación (T9) | Custodia y destino de copias y exportaciones |
| Terceros | Solo coordenadas al geocodificador y teselas al mapa | Precisión reducida y opción de desactivar (T8) | Proveedor y contrato de encargado |

## Datos usados en desarrollo y demostraciones

Se comprobó lo siguiente:

- **Repositorio Git (historial completo):** no contiene fichas, hojas de cálculo, volcados SQL ni documentos de pacientes. Los únicos números con forma de cédula son marcadores sintéticos de las pruebas (`0102030405`, `9999999999`) y cifras dentro de librerías y diagramas.
- **Pruebas automáticas:** cada prueba crea sus propios datos ficticios («Paciente Prueba», «PACIENTE-SECRETO») y la base `aph_test` se vacía en cada ejecución. A la fecha de la revisión contiene solo una cuenta técnica local y ninguna ficha.
- **Importador del piloto:** la aplicación sí tiene un importador, `php artisan aph:import`, que copia a MySQL la base SQLite del piloto anterior (PHP sin Laravel). Una versión anterior de este documento decía que no había importación; era un error.
- **Bases del piloto anterior** (fuera del repositorio, en el equipo del responsable): la base principal tiene 101 fichas, 100 de ellas marcadas como lote de demostración `DEMO-AZUAY-20261109`. La ficha restante (número 1, del 05/11/2026) no tiene marca de demostración; su número de hoja es «s» y su número de documento no cumple el dígito verificador de una cédula ecuatoriana. Ninguno de los 70 números de documento de esas bases es una cédula válida. Una copia previa («antes-demo») contiene solo esa misma ficha, y la base SQLite de la primera versión Laravel no tiene fichas. Queda pendiente que el responsable confirme que la ficha 1 fue una prueba.
- **Demostraciones locales:** fichas creadas a mano con datos inventados para revisar el formulario y el PDF.
- **Sitio de pruebas (`aph-pruebas`):** alojamiento de pruebas sin correo configurado. Su contenido requiere iniciar sesión y no se revisó en esta auditoría: el responsable del proyecto debe confirmarlo, junto con quién tuvo acceso y qué copias guarda el proveedor.

## Plan de corrección

| Fase | Contenido | Criterio de terminado |
| --- | --- | --- |
| 1. Fallos concretos | T3, T4, T5, D1, D2, D3 | Pruebas nuevas para cada fallo, `composer audit` sin avisos, documentación actualizada |
| 2. Estructura | T1 y T2, por pasos y con las pruebas actuales como red de seguridad | Ninguna función por encima de complejidad 15 en lo extraído; PHPMD y jscpd en el informe |
| 3. Datos sensibles | T6, T8 (parte técnica), T9 y D5 | Campos clínicos cifrados en `atenciones` y `cambios`, migración probada en una copia, exportaciones limitadas |
| 4. Institucional | T7, T8 (decisión de proveedor) y la tabla de protección de datos | Actas o documentos de Tecnología, Riesgos y el delegado de protección de datos |
| 5. Nueva evaluación | Revisión de Tecnología sobre el commit corregido | Informe favorable antes de cargar datos reales |

## Lista de verificación para el servidor institucional

- [ ] Volumen de la base cifrado y evidencia del método.
- [ ] Copias cifradas, guardadas fuera del servidor y con una prueba de restauración fechada.
- [ ] `APP_KEY` y `.env` custodiados fuera del repositorio y de las copias de la base.
- [ ] Usuario MySQL de la aplicación sin privilegios de administración.
- [ ] Decisión sobre el geocodificador y las teselas (T8).
- [ ] Plazo de conservación aprobado y procedimiento de supresión.
- [ ] Responsable de infraestructura nombrado en [operaciones.md](operaciones.md).

## Estado de las correcciones

Actualizado el 2 de diciembre de 2026, sin publicar todavía. 101 pruebas automáticas en verde (antes 92), `composer audit` sin avisos y jscpd sin código duplicado. Revisión de seguridad del diff por un revisor distinto del agente que escribió el código: sin vulnerabilidades explotables; se aplicaron sus dos refuerzos (solo el superadministrador opera en ámbito nacional y el médico de recepción también se cifra).

| ID | Estado | Qué se hizo | Prueba |
| --- | --- | --- | --- |
| T1 | **Parcial** | `validate()` pasó de complejidad 58 a un coordinador de reglas pequeñas (máximo 14). `LegacyController::__invoke()` pasó de 37 a tres métodos (máximo 15). Pendiente: sacar el HTML de `legacy/index.php` a vistas Blade y las consultas a un repositorio. | Suite completa sin cambios de comportamiento |
| T2 | **Corregido** | `UsersController::applyUpdate()` (complejidad 35, 128 líneas) se dividió en `AccountGuard`, `AccountStateChange`, `AccountUpdate` y `SessionRevocation` (`app/Services/Accounts`). El controlador solo valida y delega. | 56 pruebas de cuentas y acceso |
| T3 | **Corregido** | Comando `aph:purge-drafts`, programado a diario a las 03:15. Requiere el cron de `schedule:run` en el servidor. | `AttentionDraftTest::test_old_drafts_expire_and_are_purged_by_the_daily_command` |
| T4 | **Corregido** | Clave de borrador por formulario. Guardar una ficha nueva borra solo su borrador; guardar una ficha existente borra los borradores de esa ficha, que ya quedaron obsoletos. | `test_two_open_forms_keep_separate_drafts`, `test_saving_a_record_clears_its_drafts_from_every_form` |
| T5 | **Corregido** | El registro valida nombres y apellidos juntos (máximo 200). Una solicitud antigua demasiado larga se rechaza con aviso al aprobarla, sin error del servidor. | `test_full_name_longer_than_the_account_column_is_rejected_before_approval` |
| T6 | **Corregido (aplicación)** | `RecordCipher` cifra con APP_KEY los campos identificativos y clínicos y todo el historial. La migración cifra lo existente y el importador del piloto cifra lo que importa. | `RecordEncryptionTest` (incluye ficha manipulada) |
| T7 | **Institucional** | Sin cambios de código. Instrucciones de APP_KEY y respaldo previo a la migración en [instalación](instalacion-vps.md). | — |
| T8 | **Corregido (aplicación)** | Coordenadas enviadas al proveedor con 3 decimales por defecto (`APH_REVERSE_PRECISION`) y opción de desactivarlo (`APH_REVERSE_GEOCODING=false`). La elección del proveedor sigue siendo institucional. | `ExportPrivacyTest::test_reverse_geocoding_can_be_turned_off_and_sends_rounded_coordinates` |
| T9 | **Corregido** | El Excel normal omite nombre, documento, dirección, diagnóstico descrito, observaciones y médico. Conserva el código CIE-10, su descripción y la zona afectada, necesarios para la estadística: siguen siendo datos de salud y el archivo debe custodiarse. El completo es una acción explícita, con aviso, y se audita aparte. | `test_excel_omits_identifying_data_unless_the_complete_export_is_chosen_and_audited` |
| D1 | **Corregido** | Documentación de borradores. | — |
| D2 | **Corregido** | Symfony actualizado; `composer audit` sin avisos. | Suite completa |
| D3 | **Corregido** | `pragmarx/google2fa` retirada. | Suite completa |
| D4 | **Parcial** | Infection el 8 de diciembre sobre `app/Security`, `app/Services/AttentionDrafts.php` y `app/Services/Accounts`: 380 mutantes, 320 detectados, 0 sin detectar, 2 con error de sintaxis y 58 que superaron el tiempo límite (57 en `AttentionDrafts`, 1 en `PasswordPolicy`). `AccountInvitations` ya no tiene ninguno. Los 57 de `AttentionDrafts` llegaron seguidos al final de una ejecución de casi 5 horas, incluidos cambios sin efecto (profundidad JSON 512→511), por lo que parecen del equipo y no de las pruebas. | Repetir solo `AttentionDrafts` en un equipo dedicado. |
| D5 | **Corregido** | Las fichas con `demo_lote` no entran en el panel, el Excel ni el GeoJSON; siguen visibles en el listado con su aviso. | `test_demo_records_stay_out_of_the_panel_and_the_map_export` |
| D6 | **Corregido** | Archivo muerto retirado. | — |

Complejidad restante por encima de 10 (PHPMD): `saveProfile()` en `legacy/cuentas.php` (36), `audit()` y `superadminScope()` en `LegacyController` (15 y 14), `reverseAddress()` (15), `validateFormats()` (14), `validateLocations()` y `ActivationController::activate()` (13).
