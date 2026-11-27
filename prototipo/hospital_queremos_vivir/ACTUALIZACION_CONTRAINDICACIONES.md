# Aviso de contraindicaciones en prescripciones

Esta actualización utiliza el campo `patients.contraindications` que ya existe en la base de datos. No requiere importar SQL.

Para actualizar una instalación existente, copia `index.php`, `extended_modules.php` y `assets/app.css` a las mismas rutas de `C:\xampp\htdocs\hospital_queremos_vivir\`. Conserva los demás archivos y `config/database.php`.

Inicia sesión como médico, entra en **Prescripciones** y selecciona un paciente con contraindicaciones, por ejemplo la ficha ficticia de María Pérez González si aún está presente. El aviso debe aparecer encima del formulario y mostrar exactamente el texto registrado en su ingreso. Cambia de paciente y comprueba que el aviso también cambia. En **Historia clínica**, al seleccionar un paciente, el mismo aviso aparece antes de la visita médica.

Si la ficha no contiene información, el aviso indica que no hay contraindicaciones anotadas y pide confirmar el dato antes de prescribir. El prototipo no determina automáticamente si un medicamento es seguro.
