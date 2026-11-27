# Análisis de la actividad final y la rúbrica ISI601

Documentos de referencia: [Actividad final](Actividad_Final_Unidad_3_ISI601.docx) y [Rúbrica integradora](Rubrica_Integradora_ISI601.docx), fechados el 27 de noviembre de 2026.

## Alcance

La actividad propone una mejora incremental del prototipo web del Hospital Universitario «Queremos Vivir» con XAMPP, HTML, CSS y JavaScript. No pide desarrollar otro sistema. Deben usarse datos ficticios y señalarse las funciones simuladas.

| Etapa | Trabajo requerido | Evidencia esperada |
| --- | --- | --- |
| Diagnóstico | Revisar perfiles de paciente, recepción y profesional; identificar cinco problemas. | Capturas iniciales y registro de problemas. |
| Interfaz | Mejorar al menos dos pantallas, formularios, contraste, foco, ayudas y mensajes; revisar teclado y pantalla pequeña. | Capturas antes/después y pruebas de entrada y salida por perfil. |
| Diálogo y estados | Actualizar mapa y estados de reserva o ingreso; implementar navegación, confirmación y ayuda contextual. | Diagramas coherentes con el funcionamiento mostrado. |
| Validación | Pedir una tarea a otro equipo o revisar por roles; anotar cinco observaciones y prioridades; probar dos navegadores o documentar la limitación. | Registro de observaciones, contexto y evidencia. |
| Corrección | Resolver problemas prioritarios y repetir pruebas afectadas. | Resultados esperados y reales, estado y evidencia de regresión. |

Los escenarios mínimos son P01 registro válido, P02 campo obligatorio vacío, P03 reserva o ingreso no disponible, P04 navegación por teclado, P05 cancelación o retorno y P06 regresión tras una corrección. Un escenario sin ejecutar debe quedar como **pendiente**, nunca como aprobado.

## Evaluación

La rúbrica suma **100 puntos**. La actividad final es el criterio 9 y vale **10 puntos**: su nivel sobresaliente exige mejoras de dos pantallas, mapa y estados actualizados, validación con usuarios y documentación de correcciones y regresión. El sistema web (15 puntos) y el plan de pruebas (10 puntos) se evalúan por separado; no se debe duplicar evidencia o puntaje de trabajos anteriores. La exigencia y la conversión de notas se presentan en la rúbrica como **propuestas**, no como calificaciones ya asignadas.

## Estado observado en este repositorio

El repositorio conserva documentación y evidencias anteriores, incluido `Informe_Unidad_3_Hospital_Queremos_Vivir_Completado.docx`. Al comenzar esta actividad no contenía el código fuente del prototipo web; se incorporó en `prototipo/hospital_queremos_vivir/` a partir del paquete de casos de uso del 26/11/2026, con la corrección posterior del recibo. Esta incorporación permite revisar los cambios de interfaz, pero no acredita por sí sola las pruebas de la actividad final. El informe anterior sirve como antecedente; sus capturas y resultados no sustituyen la validación de los cambios nuevos.

## Para completar la entrega

1. Instalar el código web desde `prototipo/hospital_queremos_vivir/` en XAMPP siguiendo `INSTALACION_UNICA.md`, sin publicar `config/database.php` ni datos clínicos reales.
2. Ejecutar P01–P06, revisión por roles y pruebas en dos navegadores; conservar resultados reales, observaciones y capturas antes/después.
3. Corregir los hallazgos prioritarios, repetir las pruebas afectadas y preparar PDF, ZIP, aportes individuales y demostración del flujo principal.

La [guía de validación de esta entrega](Actividad_Final_Unidad_3_Seguimiento.md) documenta los cambios, diagramas y escenarios pendientes de ejecución.
