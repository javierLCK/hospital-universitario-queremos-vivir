# Cobertura del prototipo ampliado

Esta tabla describe las funciones presentes en el código. **No es un acta de pruebas aprobadas**: usa `PRUEBAS_MANUALES.md` y la matriz de 26 casos para registrar la ejecución real en XAMPP.

| Caso | Función integrada | Alcance para la evaluación |
|---|---|---|
| CU-01 | Búsqueda por nombre, unidad y fecha | Admisión confirma que verificó al solicitante; esa verificación ocurre fuera del sistema. |
| CU-02 | Camas por unidad, edificio, habitación y estado | No se registran otras características físicas de habitación. |
| CU-03 | Ingreso, cama, cuenta, ficha imprimible y avisos | Examen de urgencias vinculable; se permite ingreso sin examen para mantener datos de demostración. |
| CU-04 | Alta, liberación, cargos visibles y aviso a cobro | El aviso se consulta en la bandeja interna de cobro. |
| CU-05 | Forma de pago al ingreso y cambio auditado | No se conectan pasarelas de tarjeta o aseguradora. |
| CU-06 | Cuenta detallada y factura imprimible | Los impuestos se calculan en cargos creados desde una tarifa; los cargos manuales se muestran sin desglose fiscal. |
| CU-07 | Pago parcial, saldo y recibo imprimible | Registro local; no se conecta un procesador bancario. |
| CU-08 | Examen de urgencias, unidad y aviso | Los datos del paciente son de prueba. |
| CU-09 | Confirmación de llegada y apertura de episodio | Episodio asociado al ingreso. |
| CU-10 | Visita con nota, análisis, medicamento y dieta | Los tratamientos quedan como indicaciones escritas. |
| CU-11 | Historia por paciente, acceso por asignación o unidad y auditoría | El administrador puede asignar un médico; no hay módulo externo de laboratorio. |
| CU-12 | Muestra con tipo, fecha, estado y aviso | No hay integración con el laboratorio externo. |
| CU-13 | Dieta e instrucciones con aviso interno a dietética | Se usa la cama del ingreso. |
| CU-14 | Revisión y decisión con motivo | El farmacéutico verifica manualmente las posibles interacciones; el sistema muestra medicamentos y contraindicaciones, sin diagnóstico automático. |
| CU-15 | Entrega aprobada, stock suficiente y registro | La marca «Dispensada» se obtiene de las entregas registradas. |
| CU-16 | Catálogo y entrada de productos con fecha | El medicamento debe estar en el catálogo. |
| CU-17 | Menú con turno y platos enviado a cocina | Vista y avisos dentro del sistema. |
| CU-18 | Preparación y aviso a reparto | Cocina y reparto comparten el rol de demostración. |
| CU-19 | Entrega o incidencia; cargo automático si se entregó | El cargo usa la tarifa vigente «Servicio de comida»; una incidencia deja el menú pendiente y no genera cargo. |
| CU-20 | Ocupación actual, ingresos, altas y movimientos por período | El historial de movimientos empieza al instalar esta versión; no se reconstruyen fechas anteriores. |
| CU-21 | Pagos y gastos registrados por período | «Ingresos» se calcula a partir de pagos recibidos. |
| CU-22 | Alta, edición, desactivación, bloqueo y asignación de médico | La contraseña de nuevas cuentas se configura en el formulario administrativo. |
| CU-23 | Tarifas e impuestos con usuario y fecha de modificación | Se aplican a cargos nuevos generados desde tarifas. |
| CU-24 | Alta de cama, cambio de unidad y reasignación de habitación desocupada | Se impide reasignar una habitación ocupada. |
| CU-25 | Corrección de importe, motivo e historial de auditoría | Se impide que el total corregido sea menor que lo pagado. |
| CU-26 | Inicio de sesión, cuenta activa, bloqueo tras cinco fallos, roles y control en acciones | El bloqueo dura quince minutos; el administrador puede reactivar una cuenta. |

El módulo **Reserva de horas** es una ampliación separada del documento CU-01 a CU-26.
