# Desarrollo seguro asistido por IA

**Vigente desde:** 2 de diciembre de 2026.

Parte del código de esta aplicación lo escribe un asistente de IA (Claude Code) bajo la dirección del responsable del proyecto. Este documento fija las reglas con las que se trabaja así. No existe un estándar único con el nombre *Secure AI-Driven Development*. El enfoque se basa en tres marcos públicos:

- el ciclo de desarrollo seguro de Microsoft extendido a IA ([SDL for AI](https://www.microsoft.com/en-us/security/blog/));
- el marco SAFE-AI para ingeniería de software con agentes ([arXiv 2508.11824](https://arxiv.org/pdf/2508.11824)), que pide límites al agente, trazabilidad y supervisión humana;
- los principios de DevSecOps para IA de [Snyk](https://snyk.io/articles/six-principles-rethinking-devsecops-ai): seguridad desde el diseño, responsabilidad compartida y verificación automatizada.

## Reglas

| # | Regla | Cómo se cumple en este repositorio |
| --- | --- | --- |
| 1 | **La IA no recibe datos reales.** | Solo datos ficticios en pruebas, demostraciones y sesiones con el asistente. No se le entregan fichas, exportaciones ni volcados de producción. |
| 2 | **Ningún secreto en el código ni en las instrucciones.** | `.env`, APP_KEY y contraseñas quedan fuera del repositorio y de las conversaciones. Antes de cada commit se buscan secretos en el diff. |
| 3 | **Una persona aprueba lo que sale del equipo.** | El asistente no hace commit, push, despliegue ni cambios de dependencias sin la aprobación expresa del responsable. Los commits llevan la línea `Co-Authored-By` que identifica al asistente. |
| 4 | **Cada cambio responde a un hallazgo o requisito con identificador.** | Los cambios citan su ID (T1–T9, D1–D6 de la [revisión técnica](revision-tecnologia-2026-12.md)) en el código, las pruebas, el CHANGELOG y el commit. |
| 5 | **Amenazas primero.** | Antes de escribir código se identifica qué dato o permiso toca el cambio (datos de salud, ámbito provincial, sesiones, exportaciones) y cómo podría abusarse. |
| 6 | **Seguro por defecto.** | La opción por defecto es la que expone menos: Excel sin datos identificativos, coordenadas redondeadas, campos clínicos cifrados, borradores separados por formulario. |
| 7 | **Probar el fallo, no solo el caso feliz.** | Cada corrección lleva una prueba del fallo que corrige (por ejemplo, un nombre de 201 caracteres o una ficha manipulada). |
| 8 | **Verificación automática antes de entregar.** | PHPUnit completo, Pint, `composer audit`, PHPMD (complejidad) y jscpd (duplicación). Infection (mutación) en los servicios críticos cuando el tiempo lo permite. |
| 9 | **Revisión de seguridad independiente del autor.** | El diff se revisa con un revisor de seguridad distinto del agente que lo escribió. Después lo revisa Tecnología. |
| 10 | **Lo que no se verificó se dice.** | Los informes separan lo verificado (con prueba) de lo implementado y de lo pendiente. No se declara conformidad ni certificación. |

## Herramientas de verificación

| Herramienta | Qué mide | Comando |
| --- | --- | --- |
| PHPUnit | Comportamiento y casos de fallo | `php artisan test --compact` |
| Laravel Pint | Estilo | `vendor/bin/pint --dirty` |
| composer audit | Avisos de seguridad en dependencias | `composer audit` |
| PHPMD | Complejidad ciclomática (umbral 10, objetivo ≤ 15 en lo refactorizado) | `vendor/bin/phpmd app,legacy text codesize` |
| jscpd | Código duplicado | `npx jscpd --min-lines 6 --min-tokens 60 app legacy public resources` |
| Infection + PCOV | Pruebas de mutación | `vendor/bin/infection --filter=app/Services` |

PHPMD e Infection son dependencias de desarrollo (`require-dev`) y no se instalan en el servidor con `composer install --no-dev`.

## Límites

- El asistente puede equivocarse con seguridad aparente. En esta misma revisión introdujo un error de sintaxis en un archivo sin pruebas; lo detectó Pint, y el archivo resultó ser código muerto y se retiró (D6). Por eso las reglas 7 a 9 no son opcionales.
- Las decisiones institucionales (base jurídica, plazos de conservación, proveedor de mapas, custodia de copias) no las toma el asistente ni el desarrollador: las toman la institución y su delegado de protección de datos.
