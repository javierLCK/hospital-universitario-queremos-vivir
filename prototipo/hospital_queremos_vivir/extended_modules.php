<?php
declare(strict_types=1);

function requireRole(string ...$roles): void {
    $role = $_SESSION['user']['role'] ?? '';
    if ($role !== 'admin' && !in_array($role, $roles, true)) throw new RuntimeException('No tienes permiso para esta operación.');
}
function auditChange(string $name, string $type, int $id): void {
    db()->prepare('INSERT INTO audit_events(user_id,event_name,record_type,record_id) VALUES(?,?,?,?)')
        ->execute([(int)$_SESSION['user']['id'],$name,$type,$id]);
}
function noticeRole(string $role, ?int $patientId, string $message): void {
    db()->prepare('INSERT INTO notifications(recipient_role,patient_id,message) VALUES(?,?,?)')->execute([$role,$patientId,$message]);
}
function positiveMoney(mixed $raw): float {
    $value=filter_var($raw,FILTER_VALIDATE_FLOAT);
    if ($value===false || $value<0 || $value>999999999) throw new RuntimeException('El importe debe ser un número no negativo.');
    return round((float)$value,2);
}
function activePatient(int $id): array {
    $q=db()->prepare('SELECT p.*,b.unit_name,b.room,b.code FROM patients p LEFT JOIN beds b ON b.id=p.bed_id WHERE p.id=? AND p.discharged_at IS NULL');
    $q->execute([$id]);$p=$q->fetch();if (!$p) throw new RuntimeException('Paciente sin ingreso activo.');return $p;
}
function patientAllowed(int $id): bool {
    $r=$_SESSION['user']['role'] ?? '';
    if (in_array($r,['admin','admission','billing','pharmacy','diet','kitchen'],true)) return true;
    if ($r==='doctor') {
        $q=db()->prepare('SELECT 1 FROM care_assignments WHERE patient_id=? AND user_id=?');
        $q->execute([$id,(int)$_SESSION['user']['id']]);return (bool)$q->fetchColumn();
    }
    if ($r==='nurse') {
        $q=db()->prepare('SELECT 1 FROM patients p JOIN beds b ON b.id=p.bed_id LEFT JOIN user_access a ON a.user_id=? WHERE p.id=? AND (a.unit_name IS NULL OR a.unit_name=b.unit_name)');
        $q->execute([(int)$_SESSION['user']['id'],$id]);return (bool)$q->fetchColumn();
    }
    return false;
}
function extendedNav(): void {
    $role=$_SESSION['user']['role']??'';
    $items=[
       'triage'=>['Examen de urgencias',['doctor','admin']],
       'episodes'=>['Episodios y muestras',['nurse','admin']],
       'history'=>['Historia clínica',['doctor','nurse','admin']],
       'menu_workflow'=>['Menús y entregas',['diet','kitchen','admin']],
       'catalog'=>['Catálogo farmacéutico',['pharmacy','admin']],
       'payments_manage'=>['Forma de pago',['admission','billing','admin']],
       'notifications'=>['Avisos',['admission','billing','doctor','nurse','pharmacy','diet','kitchen','admin']],
       'admin_users'=>['Usuarios y asignaciones',['admin']],
       'admin_tariffs'=>['Tarifas e impuestos',['admin']],
       'admin_structure'=>['Unidades y camas',['admin']],
       'admin_invoices'=>['Corregir cargos',['admin']],
       'admin_finance'=>['Ingresos y gastos',['admin']],
    ];
    foreach($items as $page=>$item) if(in_array($role,$item[1],true)) echo '<a class="'.(($_GET['page']??'')===$page?'active':'').'" href="?page='.e($page).'">'.e($item[0]).'</a>';
}
function extendedLabels(): array {
    return ['triage'=>'Examen de urgencias','episodes'=>'Episodios y muestras','history'=>'Historia clínica','admin_users'=>'Usuarios y asignaciones','admin_tariffs'=>'Tarifas e impuestos','tariff_charges'=>'Cargos tarifados','admin_structure'=>'Unidades y camas','admin_invoices'=>'Corregir cargos','admin_finance'=>'Ingresos y gastos','invoice_print'=>'Factura','receipt_print'=>'Recibo','patient_print'=>'Ficha de ingreso','payments_manage'=>'Forma de pago y comprobantes','catalog'=>'Catálogo farmacéutico','menu_workflow'=>'Menús y entregas','notifications'=>'Avisos'];
}
function extendedAction(string $action): bool {
    $known=['triage','arrive','sample_detail','payment_method','finalize_invoice','user_save','user_disable','user_unlock','doctor_assign','tariff_save','tariff_charge','expense','bed_add','unit_rename','room_reassign','charge_adjust','catalog_add','stock_add','menu_issue','menu_prepare','menu_deliver','clinical_visit'];
    if (!in_array($action,$known,true)) return false;
    $pdo=db();$uid=(int)$_SESSION['user']['id'];
    $pdo->beginTransaction();
    try {
        $id=0;$kind='hospital';
        switch ($action) {
        case 'triage':
            requireRole('doctor');
            $name=trim((string)($_POST['patient_name']??''));$identifier=trim((string)($_POST['identifier']??''));$findings=trim((string)($_POST['findings']??''));$unit=trim((string)($_POST['unit_name']??''));
            if ($name===''||$identifier===''||$findings===''||$unit==='') throw new RuntimeException('Completa el examen y la unidad asignada.');
            $pdo->prepare('INSERT INTO triage_exams(patient_identifier,patient_name,findings,unit_name,doctor_id) VALUES(?,?,?,?,?)')->execute([$identifier,$name,$findings,$unit,$uid]);
            $id=(int)$pdo->lastInsertId();$kind='triage';noticeRole('admission',null,'Examen de urgencias #'.$id.' listo para admisión. Unidad: '.$unit);break;
        case 'arrive':
            requireRole('nurse');$pid=(int)($_POST['patient_id']??0);activePatient($pid);
            if (!patientAllowed($pid)) throw new RuntimeException('Paciente fuera de tu unidad.');
            $pdo->prepare('INSERT INTO care_episodes(patient_id,nurse_id) VALUES(?,?)')->execute([$pid,$uid]);
            $id=(int)$pdo->lastInsertId();$kind='episode';break;
        case 'sample_detail':
            requireRole('nurse');$order=(int)($_POST['order_id']??0);$type=trim((string)($_POST['sample_type']??''));
            if ($type==='') throw new RuntimeException('Indica el tipo de muestra.');
            $q=$pdo->prepare("SELECT patient_id FROM lab_orders WHERE id=? AND status='Solicitado' FOR UPDATE");$q->execute([$order]);$pid=(int)$q->fetchColumn();
            if (!$pid||!patientAllowed($pid)) throw new RuntimeException('Orden no disponible para tu unidad.');
            $pdo->prepare('INSERT INTO lab_samples(order_id,nurse_id,sample_type) VALUES(?,?,?)')->execute([$order,$uid,$type]);
            $pdo->prepare("UPDATE lab_orders SET status='Muestra tomada' WHERE id=?")->execute([$order]);
            $id=$order;$kind='lab_order';noticeRole('doctor',$pid,'Muestra registrada para orden #'.$order.'.');break;
        case 'payment_method':
            requireRole('admission','billing');$id=(int)($_POST['invoice_id']??0);$method=(string)($_POST['payment_method']??'');
            if (!in_array($method,['Aseguradora','Efectivo','Cheque','Tarjeta'],true)) throw new RuntimeException('Forma de pago inválida.');
            $q=$pdo->prepare('SELECT payment_method FROM invoices WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetchColumn();
            if ($old===false) throw new RuntimeException('Cuenta inexistente.');
            $pdo->prepare('UPDATE invoices SET payment_method=? WHERE id=?')->execute([$method,$id]);
            $pdo->prepare('INSERT INTO payment_method_changes(invoice_id,old_method,new_method,changed_by) VALUES(?,?,?,?)')->execute([$id,$old,$method,$uid]);$kind='invoice';break;
        case 'finalize_invoice':
            requireRole('billing');$id=(int)($_POST['invoice_id']??0);
            $q=$pdo->prepare('SELECT p.discharged_at FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.id=? FOR UPDATE');$q->execute([$id]);$date=$q->fetchColumn();
            if ($date===false||$date===null) throw new RuntimeException('La factura se confirma después del alta.');
            $pdo->prepare('UPDATE invoices SET confirmed_at=NOW() WHERE id=?')->execute([$id]);$kind='invoice';break;
        case 'user_save':
            requireRole('admin');$id=(int)($_POST['user_id']??0);$name=trim((string)($_POST['name']??''));$username=trim((string)($_POST['username']??''));$role=(string)($_POST['role']??'');$password=(string)($_POST['password']??'');
            $roles=['admission','doctor','admin','nurse','pharmacy','diet','kitchen','billing'];
            if ($name===''||!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/',$username)||!in_array($role,$roles,true)) throw new RuntimeException('Datos de usuario inválidos.');
            if ($id>0) {
                $q=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$id]);if (!$q->fetch()) throw new RuntimeException('Usuario inexistente.');
                $pdo->prepare('UPDATE users SET name=?,username=?,role=? WHERE id=?')->execute([$name,$username,$role,$id]);
                if ($password!=='') {if (strlen($password)<10) throw new RuntimeException('Contraseña demasiado corta.');$pdo->prepare('UPDATE users SET password_hash=SHA2(?,256) WHERE id=?')->execute([$password,$id]);}
            } else {
                if (strlen($password)<10) throw new RuntimeException('Indica una contraseña de al menos diez caracteres.');
                $pdo->prepare('INSERT INTO users(name,role,username,password_hash) VALUES(?,?,?,SHA2(?,256))')->execute([$name,$role,$username,$password]);$id=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO user_access(user_id,unit_name) VALUES(?,?)')->execute([$id,trim((string)($_POST['unit_name']??''))?:null]);
            }
            $pdo->prepare('INSERT INTO user_access(user_id,unit_name) VALUES(?,?) ON DUPLICATE KEY UPDATE unit_name=VALUES(unit_name)')->execute([$id,trim((string)($_POST['unit_name']??''))?:null]);
            if ($role==='doctor') {
                $specialtyId=(int)($_POST['specialty_id']??0);
                $q=$pdo->prepare('SELECT 1 FROM specialties WHERE id=?');$q->execute([$specialtyId]);
                if (!$q->fetch()) throw new RuntimeException('Selecciona la especialidad del médico.');
                $pdo->prepare('INSERT INTO clinicians(name,specialty_id,user_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),specialty_id=VALUES(specialty_id),active=1')->execute([$name,$specialtyId,$id]);
            }
            if ($role!=='doctor') $pdo->prepare('UPDATE clinicians SET active=0 WHERE user_id=?')->execute([$id]);
            $kind='user';break;
        case 'user_disable':case 'user_unlock':
            requireRole('admin');$id=(int)($_POST['user_id']??0);
            if ($id===$uid) throw new RuntimeException('No puedes desactivar tu propia cuenta.');
            if ($action==='user_disable') $pdo->prepare('UPDATE user_access SET active=0 WHERE user_id=?')->execute([$id]);
            else $pdo->prepare('UPDATE user_access SET active=1,failed_attempts=0,locked_until=NULL WHERE user_id=?')->execute([$id]);
            if ($action==='user_disable') $pdo->prepare('UPDATE clinicians SET active=0 WHERE user_id=?')->execute([$id]);
            $kind='user';break;
        case 'doctor_assign':
            requireRole('admin');$pid=(int)($_POST['patient_id']??0);$id=(int)($_POST['doctor_id']??0);activePatient($pid);
            $q=$pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='doctor'");$q->execute([$id]);if (!$q->fetch()) throw new RuntimeException('Selecciona un profesional médico.');
            $pdo->prepare('INSERT IGNORE INTO care_assignments(patient_id,user_id) VALUES(?,?)')->execute([$pid,$id]);$kind='patient';break;
        case 'tariff_save':
            requireRole('admin');$concept=trim((string)($_POST['concept']??''));$price=positiveMoney($_POST['price']??null);$tax=positiveMoney($_POST['tax_percent']??null);
            if ($concept===''||$tax>100) throw new RuntimeException('Indica concepto e impuesto válido.');
            $pdo->prepare('INSERT INTO tariffs(concept,price,tax_percent,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE price=VALUES(price),tax_percent=VALUES(tax_percent),updated_by=VALUES(updated_by)')->execute([$concept,$price,$tax,$uid]);
            $id=(int)$pdo->lastInsertId();$kind='tariff';break;
        case 'tariff_charge':
            requireRole('billing');$invoice=(int)($_POST['invoice_id']??0);$tariffId=(int)($_POST['tariff_id']??0);
            $q=$pdo->prepare('SELECT id,concept,price,tax_percent FROM tariffs WHERE id=? AND active=1');$q->execute([$tariffId]);$tariff=$q->fetch();
            $q=$pdo->prepare('SELECT id FROM invoices WHERE id=?');$q->execute([$invoice]);
            if (!$tariff||!$q->fetch()) throw new RuntimeException('Cuenta o tarifa inexistente.');
            $net=(float)$tariff['price'];$tax=round($net*(float)$tariff['tax_percent']/100,2);$amount=$net+$tax;
            $pdo->prepare('INSERT INTO invoice_items(invoice_id,description,amount) VALUES(?,?,?)')->execute([$invoice,$tariff['concept'],$amount]);$id=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO invoice_tax_details(item_id,tariff_id,net_amount,tax_percent,tax_amount) VALUES(?,?,?,?,?)')->execute([$id,$tariffId,$net,$tariff['tax_percent'],$tax]);$kind='invoice_item';break;
        case 'expense':
            requireRole('admin');$concept=trim((string)($_POST['concept']??''));$value=positiveMoney($_POST['amount']??null);
            if ($concept===''||$value<=0) throw new RuntimeException('Indica concepto e importe positivo.');
            $pdo->prepare('INSERT INTO expenses(concept,amount,admin_id) VALUES(?,?,?)')->execute([$concept,$value,$uid]);$id=(int)$pdo->lastInsertId();$kind='expense';break;
        case 'bed_add':
            requireRole('admin');$room=trim((string)($_POST['room']??''));$code=trim((string)($_POST['code']??''));$unit=trim((string)($_POST['unit_name']??''));$building=trim((string)($_POST['building']??''));
            if ($room===''||$code===''||$unit===''||$building==='') throw new RuntimeException('Completa los datos de la cama.');
            $pdo->prepare('INSERT INTO beds(room,code,unit_name,building,status) VALUES(?,?,?, ?,\'Disponible\')')->execute([$room,$code,$unit,$building]);$id=(int)$pdo->lastInsertId();$kind='bed';break;
        case 'unit_rename':
            requireRole('admin');$old=trim((string)($_POST['old_unit']??''));$new=trim((string)($_POST['new_unit']??''));
            if ($old===''||$new==='') throw new RuntimeException('Completa los nombres de unidad.');
            $q=$pdo->prepare('UPDATE beds SET unit_name=? WHERE unit_name=?');$q->execute([$new,$old]);
            if ($q->rowCount()===0) throw new RuntimeException('No se encontró esa unidad.');
            $pdo->prepare('UPDATE user_access SET unit_name=? WHERE unit_name=?')->execute([$new,$old]);
            $pdo->prepare('UPDATE triage_exams SET unit_name=? WHERE unit_name=? AND admitted_patient_id IS NULL')->execute([$new,$old]);
            $pdo->prepare('UPDATE specialties SET name=? WHERE name=?')->execute([$new,$old]);$kind='unit';break;
        case 'room_reassign':
            requireRole('admin');$room=trim((string)($_POST['room']??''));$building=trim((string)($_POST['building']??''));$new=trim((string)($_POST['unit_name']??''));
            if($room===''||$building===''||$new==='') throw new RuntimeException('Completa habitación, edificio y unidad.');
            $q=$pdo->prepare("SELECT COUNT(*) FROM beds WHERE room=? AND building=? AND status='Ocupada'");$q->execute([$room,$building]);if((int)$q->fetchColumn()>0) throw new RuntimeException('No se puede reasignar una habitación ocupada.');
            $q=$pdo->prepare('UPDATE beds SET unit_name=? WHERE room=? AND building=?');$q->execute([$new,$room,$building]);if(!$q->rowCount()) throw new RuntimeException('Habitación no encontrada o sin cambios.');
            $kind='room';break;
        case 'charge_adjust':
            requireRole('admin');$id=(int)($_POST['item_id']??0);$amount=positiveMoney($_POST['amount']??null);$reason=trim((string)($_POST['reason']??''));
            if ($reason===''||$amount<=0) throw new RuntimeException('Indica importe positivo y motivo.');
            $q=$pdo->prepare('SELECT item.invoice_id,item.amount FROM invoice_items item WHERE item.id=? FOR UPDATE');$q->execute([$id]);$item=$q->fetch();if (!$item) throw new RuntimeException('Cargo no encontrado.');
            $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');$q->execute([$item['invoice_id']]);$paid=(float)$q->fetchColumn();
            $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM invoice_items WHERE invoice_id=?');$q->execute([$item['invoice_id']]);$total=(float)$q->fetchColumn();
            if ($total-(float)$item['amount']+$amount<$paid) throw new RuntimeException('El nuevo total no puede ser menor que lo ya pagado.');
            $pdo->prepare('UPDATE invoice_items SET amount=? WHERE id=?')->execute([$amount,$id]);
            $q=$pdo->prepare('SELECT tax_percent FROM invoice_tax_details WHERE item_id=?');$q->execute([$id]);$taxPercent=$q->fetchColumn();
            if ($taxPercent!==false) {$tax=round($amount*(float)$taxPercent/(100+(float)$taxPercent),2);$pdo->prepare('UPDATE invoice_tax_details SET net_amount=?,tax_amount=? WHERE item_id=?')->execute([$amount-$tax,$tax,$id]);}
            $pdo->prepare('INSERT INTO invoice_adjustments(invoice_id,item_id,old_amount,new_amount,reason,admin_id) VALUES(?,?,?,?,?,?)')->execute([$item['invoice_id'],$id,$item['amount'],$amount,$reason,$uid]);$kind='invoice_item';break;
        case 'catalog_add':
            requireRole('pharmacy');$name=trim((string)($_POST['medicine']??''));if ($name==='') throw new RuntimeException('Indica medicamento.');
            $pdo->prepare('INSERT IGNORE INTO medication_catalog(medicine) VALUES(?)')->execute([$name]);$kind='catalog';break;
        case 'stock_add':
            requireRole('pharmacy');$name=trim((string)($_POST['medicine']??''));$qty=filter_var($_POST['quantity']??null,FILTER_VALIDATE_INT);
            if ($qty===false||$qty<1) throw new RuntimeException('Cantidad inválida.');
            $q=$pdo->prepare('SELECT 1 FROM medication_catalog WHERE medicine=? AND active=1');$q->execute([$name]);if (!$q->fetch()) throw new RuntimeException('Registra el medicamento en el catálogo primero.');
            $pdo->prepare('INSERT INTO pharmacy_stock(medicine,quantity) VALUES(?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)')->execute([$name,$qty]);
            $pdo->prepare('INSERT INTO stock_entries(medicine,quantity,pharmacist_id) VALUES(?,?,?)')->execute([$name,$qty,$uid]);$kind='stock';break;
        case 'menu_issue':case 'menu_prepare':case 'menu_deliver':
            $id=(int)($_POST['diet_id']??0);$q=$pdo->prepare('SELECT d.*,p.bed_id FROM diet_orders d JOIN patients p ON p.id=d.patient_id WHERE d.id=? FOR UPDATE');$q->execute([$id]);$order=$q->fetch();if (!$order) throw new RuntimeException('Dieta inexistente.');
            if ($action==='menu_issue') {
                requireRole('diet');if ($order['status']!=='Solicitada') throw new RuntimeException('La dieta cambió de estado.');
                $menu=trim((string)($_POST['dishes']??''));$shift=(string)($_POST['shift']??'');
                if ($menu===''||!in_array($shift,['Desayuno','Almuerzo','Cena'],true)) throw new RuntimeException('Indica platos y turno.');
                $pdo->prepare('INSERT INTO menu_details(diet_id,meal_shift,dishes) VALUES(?,?,?)')->execute([$id,$shift,$menu]);
                $pdo->prepare("UPDATE diet_orders SET menu=?,status='Menú emitido' WHERE id=?")->execute([$menu,$id]);noticeRole('kitchen',(int)$order['patient_id'],'Menú #'.$id.' emitido para cocina.');
            } elseif ($action==='menu_prepare') {
                requireRole('kitchen');if ($order['status']!=='Menú emitido') throw new RuntimeException('Menú no emitido.');
                $pdo->prepare("UPDATE diet_orders SET status='Preparado' WHERE id=?")->execute([$id]);noticeRole('kitchen',(int)$order['patient_id'],'Menú #'.$id.' listo para reparto.');
            } else {
                requireRole('kitchen');if ($order['status']!=='Preparado') throw new RuntimeException('Menú no preparado.');
                $incident=trim((string)($_POST['incident']??''));$itemId=null;
                if ($incident==='') {
                    $q=$pdo->prepare('SELECT id FROM invoices WHERE patient_id=? ORDER BY id DESC LIMIT 1');$q->execute([$order['patient_id']]);$invoice=$q->fetchColumn();
                    $q=$pdo->query("SELECT id,price,tax_percent FROM tariffs WHERE concept='Servicio de comida' AND active=1");$tariff=$q->fetch();
                    if (!$invoice) throw new RuntimeException('Abre la cuenta del paciente antes de registrar la entrega.');
                    if (!$tariff || (float)$tariff['price']<=0) throw new RuntimeException('Configura la tarifa de comida antes de registrar la entrega.');
                    $taxAmount=round((float)$tariff['price']*(float)$tariff['tax_percent']/100,2);
                    $amount=(float)$tariff['price']+$taxAmount;
                    $pdo->prepare('INSERT INTO invoice_items(invoice_id,description,amount) VALUES(?,?,?)')->execute([$invoice,'Servicio de comida · menú #'.$id,$amount]);$itemId=(int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO invoice_tax_details(item_id,tariff_id,net_amount,tax_percent,tax_amount) VALUES(?,?,?,?,?)')->execute([$itemId,$tariff['id'],$tariff['price'],$tariff['tax_percent'],$taxAmount]);
                    noticeRole('billing',(int)$order['patient_id'],'Menú #'.$id.' entregado; revisar cargo en la cuenta.');
                }
                $pdo->prepare('INSERT INTO menu_deliveries(diet_id,kitchen_user_id,incident,invoice_item_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE kitchen_user_id=VALUES(kitchen_user_id),incident=VALUES(incident),invoice_item_id=VALUES(invoice_item_id),delivered_at=NOW()')->execute([$id,$uid,$incident?:null,$itemId]);
                if ($incident==='') $pdo->prepare("UPDATE diet_orders SET status='Entregado' WHERE id=?")->execute([$id]);
            }
            $kind='diet_order';break;
        case 'clinical_visit':
            requireRole('doctor');$pid=(int)($_POST['patient_id']??0);activePatient($pid);
            if (!patientAllowed($pid)) throw new RuntimeException('Paciente no asignado a este profesional.');
            $note=trim((string)($_POST['note']??''));if ($note==='') throw new RuntimeException('Escribe la visita.');
            $pdo->prepare('INSERT INTO clinical_notes(patient_id,author_id,note) VALUES(?,?,?)')->execute([$pid,$uid,$note]);
            $test=trim((string)($_POST['test_name']??''));$med=trim((string)($_POST['medicine']??''));$dose=trim((string)($_POST['dose']??''));$diet=trim((string)($_POST['diet']??''));
            if ($test!=='') {$pdo->prepare('INSERT INTO lab_orders(patient_id,clinician_id,test_name) VALUES(?,?,?)')->execute([$pid,$uid,$test]);noticeRole('nurse',$pid,'Análisis solicitado para ficha #'.$pid.'.');}
            if ($med!=='') {if ($dose==='') throw new RuntimeException('Indica la dosis.');$pdo->prepare('INSERT INTO prescriptions(patient_id,medicine,dose,notes) VALUES(?,?,?,?)')->execute([$pid,$med,$dose,trim((string)($_POST['treatment']??''))]);noticeRole('pharmacy',$pid,'Nueva prescripción para ficha #'.$pid.'.');}
            if ($diet!=='') {$pdo->prepare('INSERT INTO diet_orders(patient_id,diet_name,instructions) VALUES(?,?,?)')->execute([$pid,$diet,trim((string)($_POST['instructions']??''))]);noticeRole('nurse',$pid,'Régimen alimenticio indicado para ficha #'.$pid.'.');}
            $id=$pid;$kind='patient';break;
        }
        auditChange($action,$kind,$id);$pdo->commit();flash('success','Operación registrada correctamente.');return true;
    } catch (Throwable $e) {$pdo->rollBack();throw $e;}
}

function extendedRender(string $page): bool {
    $pdo=db();$role=$_SESSION['user']['role']??'';$token=csrf();
    $allowed=[
        'triage'=>['doctor','admin'],'episodes'=>['nurse','admin'],'history'=>['doctor','nurse','admin'],
        'admin_users'=>['admin'],'admin_tariffs'=>['admin'],'admin_structure'=>['admin'],
        'admin_invoices'=>['admin'],'admin_finance'=>['admin'],
        'invoice_print'=>['billing','admin'],'receipt_print'=>['billing','admin'],
        'patient_print'=>['admission','admin'],
        'tariff_charges'=>['billing','admin'],
        'payments_manage'=>['admission','billing','admin'],'catalog'=>['pharmacy','admin'],
        'menu_workflow'=>['diet','kitchen','admin'],'notifications'=>['admission','doctor','nurse','pharmacy','diet','kitchen','billing','admin']
    ];
    if (!isset($allowed[$page])) return false;
    if (!in_array($role,$allowed[$page],true)) {echo '<div class="alert error">No tienes permiso para esta sección.</div>';return true;}
    $patients=$pdo->query("SELECT p.id,p.record_number,p.first_name,p.last_name,b.unit_name,b.code FROM patients p LEFT JOIN beds b ON b.id=p.bed_id WHERE p.discharged_at IS NULL ORDER BY p.last_name")->fetchAll();
    $patientOptions=function()use($patients){foreach($patients as $p) if (patientAllowed((int)$p['id'])) echo '<option value="'.(int)$p['id'].'">'.e($p['record_number'].' · '.$p['first_name'].' '.$p['last_name']).'</option>';};
    $form=function(string $action)use($token):void{echo '<form method="post" class="grid-form"><input type="hidden" name="csrf" value="'.e($token).'"><input type="hidden" name="action" value="'.e($action).'">';};
    if ($page==='triage') {
        echo '<p class="subtitle">Examen previo al ingreso y asignación de unidad.</p><div class="card"><h2>Nuevo examen de urgencias</h2>';$form('triage');
        echo '<label>Identificación de prueba<input name="identifier" required></label><label>Nombre<input name="patient_name" required></label><label class="span-2">Resultado del examen<textarea name="findings" required></textarea></label><label>Unidad funcional<input name="unit_name" required></label><div class="actions span-2"><button>Guardar y avisar a admisión</button></div></form></div>';
        $rows=$pdo->query('SELECT t.*,u.name doctor FROM triage_exams t JOIN users u ON u.id=t.doctor_id ORDER BY t.id DESC LIMIT 30')->fetchAll();
        echo '<div class="card"><h2>Exámenes registrados</h2><table><tr><th>Paciente</th><th>Unidad</th><th>Médico</th><th>Fecha</th></tr>';foreach($rows as $x) echo '<tr><td>'.e($x['patient_name']).'</td><td>'.e($x['unit_name']).'</td><td>'.e($x['doctor']).'</td><td>'.e($x['created_at']).'</td></tr>';echo '</table></div>';
    } elseif ($page==='episodes') {
        echo '<div class="card"><h2>Confirmar llegada y abrir episodio</h2>';$form('arrive');echo '<label class="span-2">Paciente<select name="patient_id">';$patientOptions();echo '</select></label><div class="actions span-2"><button>Registrar llegada</button></div></form></div>';
        $rows=$pdo->query('SELECT c.*,p.first_name,p.last_name FROM care_episodes c JOIN patients p ON p.id=c.patient_id ORDER BY c.id DESC LIMIT 40')->fetchAll();echo '<div class="card"><h2>Episodios recientes</h2><table><tr><th>Paciente</th><th>Llegada</th><th>Estado</th></tr>';foreach($rows as $x) if(patientAllowed((int)$x['patient_id'])) echo '<tr><td>'.e($x['first_name'].' '.$x['last_name']).'</td><td>'.e($x['arrived_at']).'</td><td>'.e($x['status']).'</td></tr>';echo '</table></div>';
        $orders=$pdo->query("SELECT o.id,o.patient_id,o.test_name,p.first_name,p.last_name FROM lab_orders o JOIN patients p ON p.id=o.patient_id WHERE o.status='Solicitado' ORDER BY o.id DESC LIMIT 40")->fetchAll();
        echo '<div class="card"><h2>Toma de muestras</h2>';foreach($orders as $x) if(patientAllowed((int)$x['patient_id'])) {$form('sample_detail');echo '<input type="hidden" name="order_id" value="'.(int)$x['id'].'"><label class="span-2">'.e($x['first_name'].' '.$x['last_name'].' · '.$x['test_name']).'<input name="sample_type" placeholder="Tipo de muestra" required></label><div class="actions span-2"><button>Registrar muestra</button></div></form>';}echo '</div>';
    } elseif ($page==='history') {
        $id=(int)($_GET['patient_id']??0);echo '<div class="card"><form method="get" class="filters"><input type="hidden" name="page" value="history"><label>Paciente<select name="patient_id"><option value="0">Selecciona</option>';foreach($patients as $p) if(patientAllowed((int)$p['id'])) echo '<option value="'.$p['id'].'" '.($id===(int)$p['id']?'selected':'').'>'.e($p['record_number'].' · '.$p['first_name'].' '.$p['last_name']).'</option>';echo '</select></label><button>Consultar historia</button></form></div>';
        if ($id>0) {if (!patientAllowed($id)) {echo '<div class="alert error">No tienes acceso a esta historia.</div>';return true;}auditChange('historia_consultada','patient',$id);
            if ($role==='doctor'||$role==='admin') {
                $current=activePatient($id);
                $contra=trim((string)($current['contraindications']??''));
                echo '<div class="contraindications-banner" role="note" aria-label="Contraindicaciones registradas"><span class="contraindications-icon" aria-hidden="true">⚠</span><div><strong>Contraindicaciones registradas</strong><p>'.e($contra!==''?$contra:'No hay contraindicaciones anotadas en la ficha. Confirma esta información antes de prescribir.').'</p></div></div>';
            }
            foreach (['Episodios'=>'SELECT arrived_at AS fecha,status AS detalle FROM care_episodes WHERE patient_id=? ORDER BY id DESC','Notas médicas'=>'SELECT created_at AS fecha,note AS detalle FROM clinical_notes WHERE patient_id=? ORDER BY id DESC','Análisis'=>'SELECT created_at AS fecha,CONCAT(test_name,\' · \',status) AS detalle FROM lab_orders WHERE patient_id=? ORDER BY id DESC','Medicamentos'=>'SELECT prescribed_at AS fecha,CONCAT(medicine,\' · \',dose) AS detalle FROM prescriptions WHERE patient_id=? ORDER BY id DESC'] as $title=>$sql) { $q=$pdo->prepare($sql);$q->execute([$id]);echo '<div class="card"><h2>'.e($title).'</h2><table><tr><th>Fecha</th><th>Detalle</th></tr>';foreach($q->fetchAll() as $x)echo '<tr><td>'.e($x['fecha']).'</td><td>'.e($x['detalle']).'</td></tr>';echo '</table></div>';}
            if ($role==='doctor'||$role==='admin') {$form('clinical_visit');echo '<input type="hidden" name="patient_id" value="'.$id.'"><label class="span-2">Visita médica<textarea name="note" required></textarea></label><label>Análisis solicitado<input name="test_name"></label><label>Medicamento<input name="medicine"></label><label>Dosis<input name="dose"></label><label>Tratamiento e indicaciones<input name="treatment"></label><label>Dieta<input name="diet"></label><label>Instrucciones de dieta<input name="instructions"></label><div class="actions span-2"><button>Registrar visita e indicaciones</button></div></form>';}
        }
    } elseif ($page==='admin_users') {
        $users=$pdo->query('SELECT u.id,u.name,u.username,u.role,COALESCE(a.active,1) active,a.locked_until,a.unit_name FROM users u LEFT JOIN user_access a ON a.user_id=u.id ORDER BY u.id')->fetchAll();
        echo '<div class="card"><h2>Crear o modificar usuario</h2>';$form('user_save');echo '<label>ID para modificar (vacío para crear)<input type="number" name="user_id" min="1"></label><label>Nombre<input name="name" required></label><label>Usuario<input name="username" required></label><label>Contraseña (obligatoria al crear)<input type="password" name="password"></label><label>Rol<select name="role">';foreach(['admission','doctor','admin','nurse','pharmacy','diet','kitchen','billing'] as $r)echo '<option>'.e($r).'</option>';echo '</select></label><label>Unidad de enfermería (opcional)<input name="unit_name"></label><label>Especialidad del médico<select name="specialty_id">';foreach($pdo->query('SELECT id,name FROM specialties ORDER BY name') as $sp) echo '<option value="'.$sp['id'].'">'.e($sp['name']).'</option>';echo '</select></label><div class="actions span-2"><button>Guardar usuario</button></div></form></div>';
        echo '<div class="card"><h2>Usuarios y permisos</h2><table><tr><th>ID</th><th>Nombre</th><th>Usuario</th><th>Rol</th><th>Activo</th><th>Acciones</th></tr>';foreach($users as $x){echo '<tr><td>'.$x['id'].'</td><td>'.e($x['name']).'</td><td>'.e($x['username']).'</td><td>'.e($x['role']).'</td><td>'.($x['active']?'Sí':'No').'</td><td>';foreach(['user_disable'=>'Desactivar','user_unlock'=>'Activar / desbloquear'] as $a=>$label)echo '<form method="post" class="inline"><input type="hidden" name="csrf" value="'.e($token).'"><input type="hidden" name="action" value="'.$a.'"><input type="hidden" name="user_id" value="'.$x['id'].'"><button class="secondary">'.$label.'</button></form> ';echo '</td></tr>';}echo '</table></div>';
        $doctors=$pdo->query("SELECT id,name FROM users WHERE role='doctor' ORDER BY name")->fetchAll();echo '<div class="card"><h2>Asignar médico a paciente</h2>';$form('doctor_assign');echo '<label>Paciente<select name="patient_id">';$patientOptions();echo '</select></label><label>Médico<select name="doctor_id">';foreach($doctors as $x)echo '<option value="'.$x['id'].'">'.e($x['name']).'</option>';echo '</select></label><div class="actions span-2"><button>Asignar</button></div></form></div>';
    } elseif ($page==='admin_tariffs') {
        echo '<div class="card"><h2>Tarifa e impuesto</h2>';$form('tariff_save');echo '<label>Concepto<input name="concept" required></label><label>Precio antes de impuesto<input type="number" step="0.01" min="0" name="price" required></label><label>Impuesto %<input type="number" step="0.01" min="0" max="100" name="tax_percent" required></label><div class="actions span-2"><button>Guardar tarifa</button></div></form></div>';
        $rows=$pdo->query('SELECT * FROM tariffs ORDER BY concept')->fetchAll();echo '<div class="card"><table><tr><th>Concepto</th><th>Precio</th><th>Impuesto</th><th>Actualización</th></tr>';foreach($rows as $x)echo '<tr><td>'.e($x['concept']).'</td><td>'.e($x['price']).'</td><td>'.e($x['tax_percent']).'%</td><td>'.e($x['updated_at']).'</td></tr>';echo '</table></div>';
    } elseif ($page==='admin_structure') {
        echo '<div class="card"><h2>Dar de alta cama y asignar habitación</h2>';$form('bed_add');foreach(['room'=>'Habitación','code'=>'Código de cama','unit_name'=>'Unidad funcional','building'=>'Edificio'] as $name=>$label)echo '<label>'.$label.'<input name="'.$name.'" required></label>';echo '<div class="actions span-2"><button>Crear cama</button></div></form></div><div class="card"><h2>Cambiar designación de unidad</h2>';$form('unit_rename');echo '<label>Nombre actual<input name="old_unit" required></label><label>Nuevo nombre<input name="new_unit" required></label><div class="actions span-2"><button>Renombrar unidad</button></div></form></div><div class="card"><h2>Reasignar habitación desocupada</h2>';$form('room_reassign');echo '<label>Habitación<input name="room" required></label><label>Edificio<input name="building" required></label><label>Nueva unidad<input name="unit_name" required></label><div class="actions span-2"><button>Reasignar habitación</button></div></form></div>';
    } elseif ($page==='admin_invoices') {
        $items=$pdo->query('SELECT item.id,item.invoice_id,item.description,item.amount,p.first_name,p.last_name FROM invoice_items item JOIN invoices i ON i.id=item.invoice_id JOIN patients p ON p.id=i.patient_id ORDER BY item.id DESC LIMIT 80')->fetchAll();
        echo '<div class="card"><h2>Corregir cargo con motivo y auditoría</h2>';$form('charge_adjust');echo '<label>Cargo<select name="item_id">';foreach($items as $x)echo '<option value="'.$x['id'].'">'.e('#'.$x['id'].' · '.$x['first_name'].' '.$x['last_name'].' · '.$x['description'].' · '.$x['amount']).'</option>';echo '</select></label><label>Nuevo importe<input type="number" step="0.01" min="0.01" name="amount" required></label><label class="span-2">Motivo<input name="reason" required></label><div class="actions span-2"><button>Guardar corrección</button></div></form></div>';
        $rows=$pdo->query('SELECT a.*,u.name FROM invoice_adjustments a JOIN users u ON u.id=a.admin_id ORDER BY a.id DESC LIMIT 40')->fetchAll();echo '<div class="card"><h2>Historial de correcciones</h2><table><tr><th>Cuenta</th><th>Antes</th><th>Después</th><th>Motivo</th><th>Responsable</th></tr>';foreach($rows as $x)echo '<tr><td>'.$x['invoice_id'].'</td><td>'.e($x['old_amount']).'</td><td>'.e($x['new_amount']).'</td><td>'.e($x['reason']).'</td><td>'.e($x['name']).'</td></tr>';echo '</table></div>';
    } elseif ($page==='admin_finance') {
        $start=(string)($_GET['start']??date('Y-m-01'));$end=(string)($_GET['end']??date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end)||$start>$end){echo '<div class="alert error">Período inválido.</div>';return true;}
        echo '<div class="card"><h2>Registrar gasto</h2>';$form('expense');echo '<label>Concepto<input name="concept" required></label><label>Importe<input name="amount" type="number" step="0.01" min="0.01" required></label><div class="actions span-2"><button>Guardar gasto</button></div></form></div><div class="card"><form method="get" class="filters"><input type="hidden" name="page" value="admin_finance"><label>Desde<input type="date" name="start" value="'.e($start).'"></label><label>Hasta<input type="date" name="end" value="'.e($end).'"></label><button>Consultar</button></form></div>';
        $a=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at>=? AND paid_at<DATE_ADD(?,INTERVAL 1 DAY)');$a->execute([$start,$end]);$income=(float)$a->fetchColumn();
        $a=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE spent_at>=? AND spent_at<DATE_ADD(?,INTERVAL 1 DAY)');$a->execute([$start,$end]);$expense=(float)$a->fetchColumn();
        echo '<div class="card"><h2>Ingresos y gastos del período</h2><p>Pagos recibidos: '.e((string)$income).' · Gastos: '.e((string)$expense).' · Diferencia: '.e((string)($income-$expense)).'</p><button type="button" onclick="window.print()">Imprimir informe</button></div>';
    } elseif ($page==='payments_manage') {
        $invoices=$pdo->query('SELECT i.id,i.payment_method,p.first_name,p.last_name FROM invoices i JOIN patients p ON p.id=i.patient_id ORDER BY i.id DESC LIMIT 80')->fetchAll();
        echo '<div class="card"><h2>Cambiar forma de pago</h2>';$form('payment_method');echo '<label>Cuenta<select name="invoice_id">';foreach($invoices as $x)echo '<option value="'.$x['id'].'">'.e('#'.$x['id'].' · '.$x['first_name'].' '.$x['last_name'].' · '.$x['payment_method']).'</option>';echo '</select></label><label>Nuevo método<select name="payment_method">';foreach(['Aseguradora','Efectivo','Cheque','Tarjeta'] as $m)echo '<option>'.$m.'</option>';echo '</select></label><div class="actions span-2"><button>Actualizar</button></div></form></div>';
        if(in_array($role,['billing','admin'],true)) {
            echo '<div class="card"><h2>Facturas</h2><table><tr><th>Cuenta</th><th>Paciente</th><th>Acciones</th></tr>';foreach($invoices as $x){echo '<tr><td>'.$x['id'].'</td><td>'.e($x['first_name'].' '.$x['last_name']).'</td><td><a href="?page=invoice_print&id='.$x['id'].'">Ver / imprimir</a> ';
                $form('finalize_invoice');echo '<input type="hidden" name="invoice_id" value="'.$x['id'].'"><button class="secondary">Confirmar tras alta</button></form></td></tr>';}
            echo '</table></div>';
            $payments=$pdo->query('SELECT pay.id,pay.invoice_id,pay.amount,pay.paid_at FROM payments pay ORDER BY pay.id DESC LIMIT 50')->fetchAll();echo '<div class="card"><h2>Recibos</h2><table><tr><th>Cuenta</th><th>Importe</th><th>Fecha</th><th>Recibo</th></tr>';foreach($payments as $x)echo '<tr><td>'.$x['invoice_id'].'</td><td>'.e($x['amount']).'</td><td>'.e($x['paid_at']).'</td><td><a href="?page=receipt_print&id='.$x['id'].'">Ver / imprimir</a></td></tr>';echo '</table></div>';
        }
    } elseif ($page==='tariff_charges') {
        $invoices=$pdo->query('SELECT i.id,p.first_name,p.last_name FROM invoices i JOIN patients p ON p.id=i.patient_id ORDER BY i.id DESC LIMIT 80')->fetchAll();
        $tariffs=$pdo->query('SELECT id,concept,price,tax_percent FROM tariffs WHERE active=1 ORDER BY concept')->fetchAll();
        echo '<div class="card"><h2>Agregar cargo según tarifa vigente</h2>';$form('tariff_charge');echo '<label>Cuenta<select name="invoice_id">';foreach($invoices as $x)echo '<option value="'.$x['id'].'">'.e('#'.$x['id'].' · '.$x['first_name'].' '.$x['last_name']).'</option>';echo '</select></label><label>Tarifa<select name="tariff_id">';foreach($tariffs as $x)echo '<option value="'.$x['id'].'">'.e($x['concept'].' · '.$x['price'].' + '.$x['tax_percent'].'%').'</option>';echo '</select></label><div class="actions span-2"><button>Registrar cargo con impuesto</button></div></form></div>';
    } elseif ($page==='catalog') {
        echo '<div class="card"><h2>Catálogo de medicamentos</h2>';$form('catalog_add');echo '<label>Medicamento<input name="medicine" required></label><div class="actions"><button>Registrar producto</button></div></form></div><div class="card"><h2>Entrada al almacén</h2>';$form('stock_add');echo '<label>Medicamento registrado<input name="medicine" required></label><label>Cantidad<input name="quantity" type="number" min="1" required></label><div class="actions span-2"><button>Registrar entrada</button></div></form></div>';
        $rows=$pdo->query('SELECT c.medicine,COALESCE(s.quantity,0) quantity FROM medication_catalog c LEFT JOIN pharmacy_stock s ON s.medicine=c.medicine ORDER BY c.medicine')->fetchAll();echo '<div class="card"><h2>Productos</h2><table><tr><th>Referencia</th><th>Stock</th></tr>';foreach($rows as $x)echo '<tr><td>'.e($x['medicine']).'</td><td>'.(int)$x['quantity'].'</td></tr>';echo '</table></div>';
    } elseif ($page==='menu_workflow') {
        $rows=$pdo->query('SELECT d.*,p.first_name,p.last_name,b.room,b.code,m.meal_shift FROM diet_orders d JOIN patients p ON p.id=d.patient_id LEFT JOIN beds b ON b.id=p.bed_id LEFT JOIN menu_details m ON m.diet_id=d.id ORDER BY d.id DESC LIMIT 80')->fetchAll();
        foreach($rows as $x){echo '<div class="card"><h2>Menú #'.$x['id'].' · '.e($x['first_name'].' '.$x['last_name']).'</h2><p>Habitación '.e($x['room']??'—').' · Cama '.e($x['code']??'—').' · Dieta '.e($x['diet_name']).' · Instrucciones '.e($x['instructions']).' · Estado '.e($x['status']).'</p>';
            if ($x['status']==='Solicitada' && in_array($role,['diet','admin'],true)) {$form('menu_issue');echo '<input type="hidden" name="diet_id" value="'.$x['id'].'"><label>Turno<select name="shift"><option>Desayuno</option><option>Almuerzo</option><option>Cena</option></select></label><label>Platos<input name="dishes" required></label><div class="actions span-2"><button>Emitir a cocina</button></div></form>';}
            if ($x['status']==='Menú emitido' && in_array($role,['kitchen','admin'],true)) {$form('menu_prepare');echo '<input type="hidden" name="diet_id" value="'.$x['id'].'"><div class="actions span-2"><button>Marcar preparado</button></div></form>';}
            if ($x['status']==='Preparado' && in_array($role,['kitchen','admin'],true)) {$form('menu_deliver');echo '<input type="hidden" name="diet_id" value="'.$x['id'].'"><label class="span-2">Incidencia (si no se entregó)<input name="incident"></label><div class="actions span-2"><button>Confirmar entrega / incidencia</button></div></form>';}
            echo '</div>';
        }
    } elseif ($page==='notifications') {
        $q=$pdo->prepare('SELECT message,created_at FROM notifications WHERE recipient_role=? OR ?=\'admin\' ORDER BY id DESC LIMIT 80');$q->execute([$role,$role]);echo '<div class="card"><h2>Avisos del sistema</h2>';foreach($q->fetchAll() as $x)echo '<p>'.e($x['created_at'].' · '.$x['message']).'</p>';echo '</div>';
    } elseif ($page==='patient_print') {
        $id=(int)($_GET['id']??0);$q=$pdo->prepare('SELECT p.*,b.room,b.code,b.unit_name,b.building FROM patients p LEFT JOIN beds b ON b.id=p.bed_id WHERE p.id=?');$q->execute([$id]);$p=$q->fetch();
        if(!$p){echo '<div class="alert error">Ficha inexistente.</div>';return true;}
        auditChange('ficha_impresa','patient',$id);
        echo '<div class="card"><h2>Ficha de ingreso '.e($p['record_number']).'</h2><p>Paciente: '.e($p['first_name'].' '.$p['last_name']).' · Edad: '.e((string)$p['age']).' · Sexo: '.e($p['sex']).'</p><p>Dirección: '.e($p['address']).'</p><p>Unidad: '.e($p['unit_name']??'—').' · Habitación: '.e($p['room']??'—').' · Cama: '.e($p['code']??'—').'</p><p>Ingreso: '.e($p['admitted_at']).' · Salida: '.e($p['discharged_at']??'—').'</p><p>Contraindicaciones: '.e($p['contraindications']??'—').'</p><button onclick="window.print()">Imprimir ficha</button></div>';
    } elseif ($page==='invoice_print'||$page==='receipt_print') {
        $id=(int)($_GET['id']??0);
        if ($page==='invoice_print') {
            $q=$pdo->prepare('SELECT i.*,p.first_name,p.last_name,p.record_number FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.id=?');$q->execute([$id]);$invoice=$q->fetch();if (!$invoice){echo '<div class="alert error">Factura inexistente.</div>';return true;}
            $q=$pdo->prepare('SELECT item.description,item.amount,tax.net_amount,tax.tax_percent,tax.tax_amount FROM invoice_items item LEFT JOIN invoice_tax_details tax ON tax.item_id=item.id WHERE item.invoice_id=?');$q->execute([$id]);$rows=$q->fetchAll();$q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');$q->execute([$id]);$paid=(float)$q->fetchColumn();$total=array_sum(array_map(fn($x)=>(float)$x['amount'],$rows));
            echo '<div class="card"><h2>Factura #'.$id.' · '.e($invoice['first_name'].' '.$invoice['last_name']).'</h2><p>Ficha '.e($invoice['record_number']).' · Método '.e($invoice['payment_method']).'</p><table><tr><th>Concepto</th><th>Base</th><th>Impuesto</th><th>Importe</th></tr>';foreach($rows as $x)echo '<tr><td>'.e($x['description']).'</td><td>'.e($x['net_amount']??'—').'</td><td>'.e(($x['tax_amount']??'—').' ('.($x['tax_percent']??'—').'%)').'</td><td>'.e($x['amount']).'</td></tr>';echo '</table><p>Total: '.e((string)$total).' · Pagado: '.e((string)$paid).' · Saldo: '.e((string)($total-$paid)).'</p><button onclick="window.print()">Imprimir factura</button></div>';
        } else {
            $q=$pdo->prepare('SELECT pay.*,p.first_name,p.last_name FROM payments pay JOIN invoices i ON i.id=pay.invoice_id JOIN patients p ON p.id=i.patient_id WHERE pay.id=?');$q->execute([$id]);$pay=$q->fetch();if (!$pay){echo '<div class="alert error">Recibo inexistente.</div>';return true;}
            echo '<div class="card"><h2>Recibo #'.$id.'</h2><p>Cuenta #'.e($pay['invoice_id']).' · Paciente '.e($pay['first_name'].' '.$pay['last_name']).' · Fecha '.e($pay['paid_at']).' · Pago '.e($pay['amount']).'</p><button onclick="window.print()">Imprimir recibo</button></div>';
        }
    }
    return true;
}
