# Instalación de la ampliación de casos de uso en XAMPP

El paquete utiliza **una sola base de datos**, `hospital_queremos_vivir`, y **un solo archivo SQL**, `database/hospital_queremos_vivir_completo.sql`. La importación crea las tablas nuevas sin borrar pacientes, camas ni pagos existentes. Antes de actualizar, exporta una copia de seguridad desde phpMyAdmin.

## Actualizar una instalación existente

1. Detén el uso del prototipo mientras realizas el respaldo y la importación.
2. Exporta `hospital_queremos_vivir` desde `http://localhost/phpmyadmin/`.
3. En esa misma base importa **solo** `database/hospital_queremos_vivir_completo.sql`.
4. Copia a `C:\xampp\htdocs\hospital_queremos_vivir\` los archivos `index.php`, `hospital_modules.php`, `appointments.php`, `extended_modules.php` y la carpeta `assets` del paquete.
5. Conserva tu archivo `config/database.php` ya configurado. No copies la contraseña a un repositorio público.
6. Abre `http://localhost/hospital_queremos_vivir/` e inicia sesión con una cuenta de demostración.

## Instalación desde cero

1. Copia el contenido del paquete a `C:\xampp\htdocs\hospital_queremos_vivir\`.
2. Importa `database/hospital_queremos_vivir_completo.sql` desde phpMyAdmin.
3. Copia `config/database.example.php` como `config/database.php` y escribe tu contraseña local de MySQL en `DB_PASSWORD`.
4. Abre `http://localhost/hospital_queremos_vivir/`.

## Verificación

Desde la terminal de Windows, en la carpeta del proyecto:

```bat
C:\xampp\php\php.exe -l index.php
C:\xampp\php\php.exe -l extended_modules.php
C:\xampp\php\php.exe -l hospital_modules.php
C:\xampp\php\php.exe -l appointments.php
C:\xampp\php\php.exe tests\healthcheck.php
```

Usa `PRUEBAS_MANUALES.md` para recorrer los casos con datos ficticios y registrar capturas. La importación conserva los registros existentes; las pruebas de escritura cambian los datos y deben hacerse después del respaldo.

## Funciones por rol

- Admisión: búsqueda autorizada, camas, ingreso, alta, forma de pago, ficha imprimible, reserva de horas y avisos.
- Médico: examen de urgencias, historia clínica de pacientes asignados, visita, prescripción, análisis y agenda.
- Enfermería: llegada, apertura de episodio, muestra con tipo, dietas e historia de su unidad.
- Farmacia: catálogo, entradas, revisión manual de prescripciones y dispensación condicionada por stock.
- Dietética y cocina: emisión con turno y platos, preparación, entrega o incidencia y cargo de comida cuando corresponde.
- Cobro: cuentas, cargos, tarifas, pagos, factura y recibo imprimibles.
- Administración: usuarios, asignación de médico, unidades, camas, tarifas, corrección auditada de cargos e informes.

El control clínico de interacciones medicamentosas requiere una revisión humana: el prototipo muestra contraindicaciones y medicamentos existentes, y exige confirmar esa revisión. El informe histórico de camas comienza a registrar eventos desde esta actualización. Los datos anteriores no tienen eventos retroactivos.
