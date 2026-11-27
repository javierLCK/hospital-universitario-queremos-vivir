<?php
declare(strict_types=1);
// Ejecutar en consola: C:\xampp\php\php.exe tests\healthcheck.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo consola.'); }
require dirname(__DIR__) . '/config/database.php';
$pdo=db();$errors=[];
$tables=['users','user_access','beds','patients','prescriptions','specialties','clinicians',
 'clinical_notes','lab_orders','lab_samples','triage_exams','care_episodes','care_assignments',
 'pharmacy_stock','medication_catalog','stock_entries','pharmacy_reviews','medicine_dispenses',
 'diet_orders','menu_details','menu_deliveries','tariffs','invoices','invoice_items',
 'invoice_tax_details','payments','payment_method_changes','invoice_adjustments','expenses',
 'occupancy_events','notifications','audit_events','appointment_slots','appointments'];
foreach ($tables as $table) {
    try {$pdo->query('SELECT COUNT(*) FROM `' . $table . '`');}
    catch (Throwable $e) {$errors[]='Falta o no se puede consultar la tabla '.$table;}
}
if (!$errors) {
    $checks=[
      'Cama marcada Ocupada sin paciente activo'=>"SELECT COUNT(*) FROM beds b LEFT JOIN patients p ON p.bed_id=b.id AND p.discharged_at IS NULL WHERE b.status='Ocupada' AND p.id IS NULL",
      'Paciente activo en cama no ocupada'=>"SELECT COUNT(*) FROM patients p JOIN beds b ON b.id=p.bed_id WHERE p.discharged_at IS NULL AND b.status<>'Ocupada'",
      'Menú entregado sin constancia'=>"SELECT COUNT(*) FROM diet_orders d LEFT JOIN menu_deliveries m ON m.diet_id=d.id WHERE d.status='Entregado' AND m.diet_id IS NULL",
      'Pago mayor que total de factura'=>"SELECT COUNT(*) FROM invoices i WHERE (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id=i.id) > (SELECT COALESCE(SUM(t.amount),0) FROM invoice_items t WHERE t.invoice_id=i.id)",
    ];
    foreach ($checks as $name=>$sql) {
        $count=(int)$pdo->query($sql)->fetchColumn();
        echo ($count===0?'OK':'REVISAR').' · '.$name.' · '.$count.PHP_EOL;
        if ($count) $errors[]=$name.' ('.$count.')';
    }
}
echo 'Tablas verificadas: '.count($tables).PHP_EOL;
if ($errors) {foreach($errors as $message) fwrite(STDERR,$message.PHP_EOL);exit(1);}
echo 'Verificación estructural completada. Ejecuta también los casos manuales por rol.'.PHP_EOL;
