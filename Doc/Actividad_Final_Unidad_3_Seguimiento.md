# Actividad final Unidad 3: implementación y seguimiento

**Proyecto:** Hospital Universitario «Queremos Vivir» · **Fecha:** 27/11/2026 · **Estado:** implementación preparada; validación empírica pendiente.

## Versión de trabajo y diagnóstico

Se usó como base el paquete `Hospital_Queremos_Vivir_Casos_de_Uso_XAMPP.zip` del 26/11/2026, aplicando la corrección posterior `Correccion_Recibo_Tipos_XAMPP.zip` al archivo `index.php`. Se incorporó el resultado en `prototipo/hospital_queremos_vivir/`.

La inspección del código inicial mostró cinco problemas concretos:

| ID | Hallazgo inicial | Prioridad | Corrección preparada |
| --- | --- | --- | --- |
| H01 | No había estilo específico de foco de teclado. | Alta | Contorno visible para enlaces, botones y campos. |
| H02 | El ingreso admitía edades fuera del rango en solicitudes manipuladas y el selector de sexo no tenía opción vacía. | Alta | Validación en servidor de 0–120 y valores permitidos; opción inicial obligatoria. |
| H03 | La reserva pedía teléfono sin comprobar formato en el servidor. | Alta | Regla de formato coherente en cliente y servidor. |
| H04 | El envío de reserva e ingreso no ofrecía revisión o confirmación, y la cancelación de una reserva no pedía confirmación. | Media | Diálogos de confirmación antes de los cambios de estado. |
| H05 | No se explicaban los pasos, los campos obligatorios ni qué hacer si no había horarios o camas. | Media | Pasos, ayudas, estados vacíos y controles deshabilitados cuando faltan opciones. |

Los hallazgos H01–H05 son **diagnóstico de código**. No representan cinco observaciones de usuarios. Se deben agregar capturas reales de la versión inicial si se conservó en XAMPP y de la versión modificada, con fecha, navegador y perfil.

## Perfiles, pantallas y salidas

Se modificaron **Ingreso hospitalario** (admisión) y **Reserva de horas** (admisión, con agenda visible al profesional). El servidor mantiene comprobaciones de rol, token CSRF, disponibilidad de cama/hora y operaciones con transacción. Los mensajes de éxito y error se exponen como estado o alerta accesible. El profesional solo ve las reservas asociadas a su cuenta; el paciente no tiene acceso de autoservicio en este prototipo, por lo que recepción registra sus solicitudes. El administrador crea horarios.

La confirmación del navegador es una interacción simple para el prototipo, no un resumen detallado de los datos. La interfaz no debe presentarse como validada por usuarios hasta completar esa actividad.

## Mapa de diálogo

```mermaid
flowchart TD
  A[Iniciar sesión] --> B[Panel principal]
  B --> C[Ingreso hospitalario]
  B --> D[Reserva de horas]
  C --> E[Completar ingreso]
  E --> F{Confirmar}
  F -->|Sí| G[Validar cama y médico]
  F -->|No| E
  G -->|Disponible| H[Ficha y cama ocupada]
  G -->|Conflicto| E
  D --> I[Buscar hora]
  I --> J[Completar solicitud]
  J --> K{Confirmar}
  K -->|Sí| L[Validar hora]
  K -->|No| J
  L -->|Disponible| M[Reserva confirmada]
  L -->|Conflicto| I
```

## Estados de la reserva

```mermaid
stateDiagram-v2
  [*] --> Disponible: administración crea horario
  Disponible --> Confirmada: admisión registra reserva
  Confirmada --> Disponible: admisión cancela
  Confirmada --> Atendida: profesional registra atención
  Disponible --> [*]
  Atendida --> [*]
```

La cancelación mantiene el registro de la reserva como **Cancelada** y vuelve a dejar el horario **Disponible**. Una nueva reserva puede ocuparlo; no se borra el comprobante anterior. En ingreso, la cama pasa de **Disponible** a **Ocupada** y el alta la devuelve a **Disponible**. Las carreras por disponibilidad se comprueban en el servidor dentro de una transacción.

## Plan de pruebas y registro

Ejecutar con datos **ficticios** en una base local respaldada. Anotar fecha, navegador, perfil, resultado real, captura y estado para cada intento. La siguiente tabla especifica resultados esperados; **ninguno se declara aprobado sin ejecución**.

| ID | Pasos mínimos | Resultado esperado | Resultado real / evidencia | Estado |
| --- | --- | --- | --- | --- |
| P01 | Admisión: elegir hora futura libre, ingresar nombre, identificación y teléfono válidos, confirmar. | Comprobante visible y estado Confirmada. | Por registrar. | Pendiente |
| P02 | Ingreso: dejar nombre vacío y enviar; repetir con edad 121 mediante petición manipulada. | Campo obligatorio bloqueado y rechazo de edad en servidor, sin ingreso. | Por registrar. | Pendiente |
| P03 | Abrir dos sesiones con la misma hora o cama libre y confirmar ambas consecutivamente. | Una operación se confirma; la otra informa conflicto, sin duplicado. | Por registrar. | Pendiente |
| P04 | Recorrer ambos formularios con Tab/Shift+Tab en pantalla pequeña. | Orden lógico y foco visible; acciones alcanzables. | Por registrar. | Pendiente |
| P05 | Rechazar confirmación de reserva; después cancelar una reserva confirmada. | Rechazo conserva formulario; cancelación registra Cancelada y libera hora. | Por registrar. | Pendiente |
| P06 | Tras una corrección, repetir P01 y un ingreso válido, y revisar agenda y cama. | Funciones previas siguen operando y estados coinciden. | Por registrar. | Pendiente |

**Revisión por roles:** entregar a otra persona o equipo una tarea de ingreso y otra de reserva sin instrucciones adicionales. Registrar al menos cinco observaciones reales con perfil, tarea, prioridad, cambio propuesto y resultado tras la corrección. Comparar dos navegadores disponibles (por ejemplo, Chrome y Firefox) o explicar la limitación. No rellenar observaciones con H01–H05.

## Evidencia y cierre pendientes

- Capturas comparables antes/después de las dos pantallas y de mensajes de error/éxito.
- Resultado real y evidencias de P01–P06, cinco observaciones de usuarios y regresión tras correcciones.
- Aportes individuales del equipo, conclusiones basadas en las pruebas y demostración al docente.
- Ejecutar `php -l` sobre los archivos PHP y `tests/healthcheck.php` en XAMPP. Este entorno de preparación no dispone de PHP ni MySQL; las pruebas de ejecución y los dos navegadores no se han realizado aquí.

Las validaciones de formulario, roles y disponibilidad son parte de un **prototipo**; no constituyen certificación de uso clínico real.
