# Recorrido de prueba por casos de uso

Prueba con pacientes ficticios después de respaldar la base de datos. En cada paso guarda captura, fecha, rol, resultado esperado y resultado observado. Usa la matriz de 26 casos de uso entregada por separado para registrar el veredicto final.

1. **CU-26:** ingresa con cada rol. Prueba contraseña incorrecta y que una cuenta desactivada no pueda entrar. Abre una URL de otro rol directamente y comprueba que no muestre ni modifique información.
2. **CU-08 y CU-03:** como médico registra un examen en Urgencias. Como admisión, selecciona ese examen y una cama de la misma unidad; comprueba la ficha, cuenta, cama ocupada y aviso a enfermería.
3. **CU-01, CU-02 y CU-04:** como admisión, busca con un criterio y la confirmación de autorización; filtra camas por unidad y edificio. Registra el alta y revisa que la cama quede disponible y cobro reciba un aviso.
4. **CU-09 a CU-12:** como enfermería abre el episodio; como médico asignado registra una visita con nota, análisis, medicamento y dieta. Como enfermería registra el tipo de muestra. Revisa que un médico no asignado no pueda abrir la historia.
5. **CU-13 a CU-19:** como dietética emite el menú con turno y platos; como cocina marca preparado. Si utilizas un paciente de los datos iniciales, abre antes su cuenta desde Cobros. Prueba una incidencia y confirma que no se cree un cargo; luego entrega correctamente y comprueba el cargo según tarifa. Como farmacia registra producto, añade stock, revisa la prescripción y dispensa; intenta dispensar sin aprobación o sin stock.
6. **CU-05 a CU-07:** como cobro cambia la forma de pago, añade un cargo con tarifa, registra un pago parcial, rechaza un sobrepago e imprime factura y recibo tras el alta.
7. **CU-20 a CU-25:** como administrador revisa informes y movimientos de cama, registra un gasto, crea y desactiva un usuario, cambia una tarifa, añade una cama, reasigna habitación desocupada y corrige un cargo con motivo. Verifica que el historial registre la corrección.

Las reservas de horas son una ampliación independiente de los CU-01 a CU-26: administración crea un horario; admisión confirma y cancela; el médico asignado registra la atención. Anota sus resultados aparte.
