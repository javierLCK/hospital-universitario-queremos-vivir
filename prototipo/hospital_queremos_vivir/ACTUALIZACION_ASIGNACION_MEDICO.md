# Asignación de médico al registrar ingresos

1. Detén el uso de la aplicación mientras reemplazas el archivo.
2. Haz una copia de C:\xampp\htdocs\hospital_queremos_vivir\index.php.
3. Extrae este ZIP y copia hospital_queremos_vivir/index.php sobre el archivo existente.
4. Conserva config/database.php y tu base de datos. No hay cambios en SQL.
5. Abre http://localhost/hospital_queremos_vivir/ e ingresa con admision o admin. En Ingreso hospitalario, selecciona el médico responsable y registra un paciente. Entra con ese médico y comprueba que aparezca en sus pacientes.
6. Para pacientes registrados antes de esta corrección: entra como admin, abre Usuarios y asignaciones y utiliza Asignar médico a paciente.

La lista del médico muestra solo pacientes asignados. La selección se comprueba en el servidor antes de guardar y la asignación se crea en la misma transacción del ingreso.
