# Revisión técnica para despliegue institucional

**Fecha:** 2 de diciembre de 2026. **Código revisado:** commit `c20420a` (rama `main`).
**Origen:** observaciones del área de Tecnología sobre la instalación en servidores institucionales y el uso de datos reales de pacientes.

Este documento contrasta cada observación con el código, separa lo que **es hoy** de lo que **se va a corregir**, y fija las condiciones para repetir la evaluación. Usa las convenciones de [docs/README.md](README.md): *verificado* significa que se comprobó con una prueba o una ejecución, e *implementado* que se constató en el código.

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
- **Demostraciones locales:** fichas creadas a mano con datos inventados para revisar el formulario y el PDF. No se importó ninguna matriz provincial: la aplicación no tiene función de importación.
- **Sitio de pruebas (`aph-pruebas`):** alojamiento de pruebas sin correo configurado. El responsable del proyecto confirma que solo contiene datos ficticios (pendiente de su confirmación expresa en la respuesta a Tecnología).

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
