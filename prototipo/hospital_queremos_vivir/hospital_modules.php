<?php
declare(strict_types=1);

function moduleRole(string ...$roles): bool
{
    return in_array($_SESSION['user']['role'] ?? '', $roles, true) || ($_SESSION['user']['role'] ?? '') === 'admin';
}

function moduleAction(string $action): bool
{
    $actions = ['clinical_note', 'lab_order', 'lab_sample', 'stock_entry', 'review_prescription', 'dispense', 'diet_order', 'diet_advance', 'new_invoice', 'invoice_item', 'payment', 'bed_status'];
    if (!in_array($action, $actions, true)) {
        return false;
    }

    $pdo = db();
    $userId = (int)$_SESSION['user']['id'];
    $patientId = (int)($_POST['patient_id'] ?? 0);
    if (in_array($action, ['clinical_note', 'lab_order'], true)) {
        if (!moduleRole('doctor')) throw new RuntimeException('Acceso reservado al personal médico.');
        if (!patientAllowed($patientId)) throw new RuntimeException('Paciente no asignado a este profesional.');
        if ($action === 'clinical_note') {
            $note = trim((string)($_POST['note'] ?? ''));
            if ($note === '') throw new RuntimeException('Escribe una nota clínica.');
            $pdo->prepare('INSERT INTO clinical_notes (patient_id,author_id,note) VALUES (?,?,?)')->execute([$patientId,$userId,$note]);
        } else {
            $test = trim((string)($_POST['test_name'] ?? ''));
            if ($test === '') throw new RuntimeException('Indica el análisis solicitado.');
            $pdo->prepare('INSERT INTO lab_orders (patient_id,clinician_id,test_name) VALUES (?,?,?)')->execute([$patientId,$userId,$test]);
        }
    } elseif ($action === 'lab_sample') {
        throw new RuntimeException('Utiliza Episodios y muestras para registrar el tipo de muestra.');
    } elseif ($action === 'stock_entry') {
        throw new RuntimeException('Registra las entradas desde el catálogo farmacéutico.');
    } elseif ($action === 'review_prescription') {
        if (!moduleRole('pharmacy')) throw new RuntimeException('Acceso reservado a farmacia.');
        $decision = $_POST['decision'] ?? '';
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (($_POST['compatibility_checked'] ?? '') !== '1') throw new RuntimeException('Revisa contraindicaciones y medicamentos concurrentes antes de decidir.');
        if (!in_array($decision,['Aprobada','Rechazada'],true) || ($decision === 'Rechazada' && $reason === '')) throw new RuntimeException('Indica una decisión y el motivo del rechazo.');
        $pdo->prepare('INSERT INTO pharmacy_reviews (prescription_id,pharmacist_id,decision,reason) VALUES (?,?,?,?)')->execute([(int)$_POST['prescription_id'],$userId,$decision,$reason]);
        if ($decision==='Rechazada') {
            $q=$pdo->prepare('SELECT patient_id FROM prescriptions WHERE id=?');$q->execute([(int)$_POST['prescription_id']]);
            noticeRole('doctor',(int)$q->fetchColumn(),'Prescripción #'.(int)$_POST['prescription_id'].' rechazada por farmacia: '.$reason);
        }
    } elseif ($action === 'dispense') {
        if (!moduleRole('pharmacy')) throw new RuntimeException('Acceso reservado a farmacia.');
        $quantity = filter_var($_POST['quantity'] ?? null,FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) throw new RuntimeException('La cantidad debe ser positiva.');
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT p.medicine,r.decision FROM prescriptions p JOIN pharmacy_reviews r ON r.prescription_id=p.id WHERE p.id=? ORDER BY r.id DESC LIMIT 1');
            $stmt->execute([(int)$_POST['prescription_id']]); $review=$stmt->fetch();
            if (!$review || $review['decision'] !== 'Aprobada') throw new RuntimeException('La prescripción requiere aprobación de farmacia.');
            $stmt=$pdo->prepare('SELECT 1 FROM medicine_dispenses WHERE prescription_id=? LIMIT 1');$stmt->execute([(int)$_POST['prescription_id']]);
            if ($stmt->fetch()) throw new RuntimeException('Esta prescripción ya fue dispensada.');
            $stmt=$pdo->prepare('UPDATE pharmacy_stock SET quantity=quantity-? WHERE medicine=? AND quantity>=?');
            $stmt->execute([$quantity,$review['medicine'],$quantity]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Existencias insuficientes.');
            $pdo->prepare('INSERT INTO medicine_dispenses (prescription_id,pharmacist_id,quantity) VALUES (?,?,?)')->execute([(int)$_POST['prescription_id'],$userId,$quantity]);
            $pdo->commit();
        } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
    } elseif ($action === 'diet_order') {
        if (!moduleRole('nurse','doctor')) throw new RuntimeException('Acceso reservado al personal clínico.');
        $diet=trim((string)($_POST['diet_name'] ?? ''));
        if ($diet === '') throw new RuntimeException('Indica la dieta.');
        $pdo->prepare('INSERT INTO diet_orders (patient_id,diet_name,instructions) VALUES (?,?,?)')->execute([$patientId,$diet,trim((string)($_POST['instructions'] ?? ''))]);
        noticeRole('diet',$patientId,'Nueva dieta para paciente #'.$patientId.'.');
    } elseif ($action === 'diet_advance') {
        throw new RuntimeException('Utiliza Menús y entregas para registrar cada etapa.');
    } elseif (in_array($action,['new_invoice','invoice_item','payment'],true)) {
        if (!moduleRole('billing')) throw new RuntimeException('Acceso reservado a cobro.');
        if ($action === 'new_invoice') {
            $method=$_POST['payment_method'] ?? '';
            if (!in_array($method,['Aseguradora','Efectivo','Cheque','Tarjeta'],true)) throw new RuntimeException('Selecciona una forma de pago.');
            $q=$pdo->prepare('SELECT 1 FROM invoices WHERE patient_id=? LIMIT 1');$q->execute([$patientId]);if($q->fetch()) throw new RuntimeException('El paciente ya tiene una cuenta.');
            $pdo->prepare('INSERT INTO invoices (patient_id,payment_method) VALUES (?,?)')->execute([$patientId,$method]);
        } elseif ($action === 'invoice_item') {
            $amount=filter_var($_POST['amount'] ?? null,FILTER_VALIDATE_FLOAT);
            $description=trim((string)($_POST['description'] ?? ''));
            if ($amount === false || $amount <= 0 || $description === '') throw new RuntimeException('Indica concepto e importe positivo.');
            $pdo->prepare('INSERT INTO invoice_items (invoice_id,description,amount) VALUES (?,?,?)')->execute([(int)$_POST['invoice_id'],$description,$amount]);
        } else {
            $amount=filter_var($_POST['amount'] ?? null,FILTER_VALIDATE_FLOAT);
            if ($amount === false || $amount <= 0) throw new RuntimeException('Indica un pago positivo.');
            $pdo->beginTransaction();
            try {
                $stmt=$pdo->prepare('SELECT id FROM invoices WHERE id=? FOR UPDATE'); $stmt->execute([(int)$_POST['invoice_id']]);
                if (!$stmt->fetch()) throw new RuntimeException('Factura inexistente.');
                $stmt=$pdo->prepare('SELECT (SELECT COALESCE(SUM(amount),0) FROM invoice_items WHERE invoice_id=?) - (SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?) AS balance');
                $stmt->execute([(int)$_POST['invoice_id'],(int)$_POST['invoice_id']]);
                if ($amount > (float)$stmt->fetchColumn()) throw new RuntimeException('El pago supera el saldo pendiente.');
                $pdo->prepare('INSERT INTO payments (invoice_id,amount) VALUES (?,?)')->execute([(int)$_POST['invoice_id'],$amount]);
                $pdo->commit();
            } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
        }
    } elseif ($action === 'bed_status') {
        if (!moduleRole()) throw new RuntimeException('Acceso reservado a administración.');
        $status=$_POST['status'] ?? '';
        if (!in_array($status,['Disponible','Reservada','En mantención'],true)) throw new RuntimeException('Estado no permitido.');
        $before=$pdo->prepare('SELECT status FROM beds WHERE id=?');$before->execute([(int)$_POST['bed_id']]);$oldStatus=$before->fetchColumn();
        $stmt=$pdo->prepare("UPDATE beds SET status=? WHERE id=? AND status <> 'Ocupada' AND NOT EXISTS (SELECT 1 FROM patients WHERE bed_id=beds.id AND discharged_at IS NULL)");
        $stmt->execute([$status,(int)$_POST['bed_id']]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('La cama está ocupada o ya tiene ese estado.');
        $pdo->prepare("INSERT INTO occupancy_events(bed_id,event_name,old_status,new_status,actor_id) VALUES (?,'Estado',?,?,?)")->execute([(int)$_POST['bed_id'],$oldStatus,$status,$userId]);
    }

    $pdo->prepare('INSERT INTO audit_events (user_id,event_name,record_type) VALUES (?,?,?)')->execute([$userId,$action,'hospital']);
    flash('success','Operación registrada.');
    return true;
}

function renderModule(string $page): void
{
    $pdo = db();
    $patients = array_values(array_filter($pdo->query("SELECT id,record_number,first_name,last_name FROM patients WHERE discharged_at IS NULL ORDER BY last_name")->fetchAll(),fn($p)=>patientAllowed((int)$p['id'])));
    $token = csrf();
    if ($page === 'clinical' && moduleRole('doctor','nurse')) {
        $notes = array_values(array_filter($pdo->query('SELECT n.patient_id,n.created_at,n.note,p.first_name,p.last_name,u.name AS author FROM clinical_notes n JOIN patients p ON p.id=n.patient_id JOIN users u ON u.id=n.author_id ORDER BY n.id DESC LIMIT 30')->fetchAll(),fn($n)=>patientAllowed((int)$n['patient_id'])));
        $orders = array_values(array_filter($pdo->query('SELECT o.id,o.patient_id,o.test_name,o.status,p.first_name,p.last_name FROM lab_orders o JOIN patients p ON p.id=o.patient_id ORDER BY o.id DESC LIMIT 30')->fetchAll(),fn($o)=>patientAllowed((int)$o['patient_id'])));
        ?>
        <p class="subtitle">Registro de episodios clínicos y solicitudes de análisis.</p>
        <?php if (moduleRole('doctor')): ?>
        <div class="grid"><div class="card"><h2>Nueva nota clínica</h2><form method="post"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="clinical_note"><label>Paciente<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?=$p['id']?>"><?=e($p['record_number'].' · '.$p['first_name'].' '.$p['last_name'])?></option><?php endforeach; ?></select></label><label>Registro de la visita<textarea name="note" required></textarea></label><button>Guardar nota</button></form></div><div class="card"><h2>Solicitar análisis</h2><form method="post"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="lab_order"><label>Paciente<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?=$p['id']?>"><?=e($p['record_number'].' · '.$p['first_name'].' '.$p['last_name'])?></option><?php endforeach; ?></select></label><label>Análisis<input name="test_name" required></label><button>Registrar solicitud</button></form></div></div>
        <?php endif; ?>
        <div class="card"><h2>Solicitudes de análisis</h2><table><tr><th>Paciente</th><th>Análisis</th><th>Estado</th><th>Acción</th></tr><?php foreach($orders as $o): ?><tr><td><?=e($o['first_name'].' '.$o['last_name'])?></td><td><?=e($o['test_name'])?></td><td><?=e($o['status'])?></td><td><?php if($o['status']==='Solicitado' && moduleRole('nurse')): ?><a href="?page=episodes">Registrar muestra detallada</a><?php endif; ?></td></tr><?php endforeach; ?></table></div>
        <?php if(moduleRole('doctor')): ?><div class="card"><h2>Notas recientes</h2><table><tr><th>Paciente</th><th>Nota</th><th>Autor</th><th>Fecha</th></tr><?php foreach($notes as $n): ?><tr><td><?=e($n['first_name'].' '.$n['last_name'])?></td><td><?=e($n['note'])?></td><td><?=e($n['author'])?></td><td><?=e($n['created_at'])?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
        <?php
    } elseif ($page === 'pharmacy' && moduleRole('pharmacy')) {
        $stock=$pdo->query('SELECT medicine,quantity FROM pharmacy_stock ORDER BY medicine')->fetchAll();
        $rx=$pdo->query("SELECT r.id,r.medicine,r.dose,p.first_name,p.last_name,p.contraindications,(SELECT GROUP_CONCAT(x.medicine SEPARATOR ', ') FROM prescriptions x WHERE x.patient_id=r.patient_id AND x.id<>r.id) AS other_medicines,(SELECT COUNT(*) FROM medicine_dispenses md WHERE md.prescription_id=r.id) AS already_dispensed FROM prescriptions r JOIN patients p ON p.id=r.patient_id WHERE p.discharged_at IS NULL ORDER BY r.id DESC LIMIT 50")->fetchAll();
        ?>
        <p class="subtitle">Revisa contraindicaciones registradas, controla existencias y documenta cada entrega.</p>
        <p><a class="button secondary" href="?page=catalog">Administrar catálogo y existencias</a></p><div class="card"><h2>Entrada de productos</h2><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="stock_add"><label>Medicamento<input name="medicine" required></label><label>Cantidad<input type="number" min="1" name="quantity" required></label><button>Registrar entrada</button></form></div>
        <div class="card"><h2>Prescripciones para revisar</h2><?php foreach($rx as $r): ?><div class="card"><strong><?=e($r['first_name'].' '.$r['last_name'].' · '.$r['medicine'].' · '.$r['dose'])?></strong><p class="warning">Contraindicaciones registradas: <?=e($r['contraindications'] ?: 'Sin datos registrados')?></p><p class="warning">Otros medicamentos registrados: <?=e($r['other_medicines'] ?: 'Ninguno')?></p><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="review_prescription"><input type="hidden" name="prescription_id" value="<?=$r['id']?>"><label>Decisión<select name="decision"><option>Aprobada</option><option>Rechazada</option></select></label><label>Motivo si se rechaza<input name="reason"></label><label><input type="checkbox" name="compatibility_checked" value="1" required style="width:18px;height:18px"> Revisé contraindicaciones y medicamentos</label><button>Guardar revisión</button></form><?php if(!(int)$r['already_dispensed']): ?><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="dispense"><input type="hidden" name="prescription_id" value="<?=$r['id']?>"><label>Cantidad a entregar<input type="number" min="1" name="quantity" required></label><button class="secondary">Entregar medicamento</button></form><?php else: ?><p class="success">Dispensada</p><?php endif; ?></div><?php endforeach; ?></div>
        <div class="card"><h2>Existencias</h2><table><tr><th>Medicamento</th><th>Unidades</th></tr><?php foreach($stock as $s): ?><tr><td><?=e($s['medicine'])?></td><td><?=e((string)$s['quantity'])?></td></tr><?php endforeach; ?></table></div>
        <?php
    } elseif ($page === 'diet' && moduleRole('nurse','doctor','diet','kitchen')) {
        $orders=$pdo->query('SELECT d.*,p.first_name,p.last_name,b.code FROM diet_orders d JOIN patients p ON p.id=d.patient_id LEFT JOIN beds b ON b.id=p.bed_id ORDER BY d.id DESC LIMIT 50')->fetchAll();
        ?>
        <p class="subtitle">Registra una dieta y sigue el menú hasta su entrega.</p>
        <?php if(moduleRole('nurse','doctor')): ?><div class="card"><h2>Nueva dieta</h2><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="diet_order"><label>Paciente<select name="patient_id"><?php foreach($patients as $p): ?><option value="<?=$p['id']?>"><?=e($p['first_name'].' '.$p['last_name'])?></option><?php endforeach; ?></select></label><label>Dieta<input name="diet_name" required></label><label>Instrucciones<input name="instructions"></label><button>Registrar</button></form></div><?php endif; ?>
        <div class="card"><h2>Órdenes de dieta</h2><table><tr><th>Paciente</th><th>Cama</th><th>Dieta</th><th>Estado</th><th>Siguiente etapa</th></tr><?php foreach($orders as $o): $next=['Solicitada'=>'Menú emitido','Menú emitido'=>'Preparado','Preparado'=>'Entregado'][$o['status']]??null; ?><tr><td><?=e($o['first_name'].' '.$o['last_name'])?></td><td><?=e($o['code'] ?? 'Sin cama')?></td><td><?=e($o['diet_name'].' · '.$o['instructions'])?></td><td><?=e($o['status'])?></td><td><a href="?page=menu_workflow">Gestionar menú y entrega</a></td></tr><?php endforeach; ?></table></div>
        <?php
    } elseif ($page === 'billing' && moduleRole('billing')) {
        $invoices=$pdo->query('SELECT i.id,i.payment_method,p.first_name,p.last_name,COALESCE((SELECT SUM(amount) FROM invoice_items WHERE invoice_id=i.id),0) AS total,COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id=i.id),0) AS paid FROM invoices i JOIN patients p ON p.id=i.patient_id ORDER BY i.id DESC LIMIT 50')->fetchAll();
        ?>
        <p class="subtitle">Registra cargos, pagos parciales y consulta saldos.</p><p><a class="button secondary" href="?page=payments_manage">Formas de pago y comprobantes</a> <a class="button secondary" href="?page=tariff_charges">Agregar cargos con tarifa</a></p>
        <div class="card"><h2>Abrir cuenta</h2><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="new_invoice"><label>Paciente<select name="patient_id"><?php foreach($patients as $p): ?><option value="<?=$p['id']?>"><?=e($p['first_name'].' '.$p['last_name'])?></option><?php endforeach; ?></select></label><label>Forma de pago<select name="payment_method"><option>Efectivo</option><option>Cheque</option><option>Aseguradora</option><option>Tarjeta</option></select></label><button>Abrir cuenta</button></form></div>
        <div class="card"><h2>Cuentas y saldos</h2><table><tr><th>Cuenta</th><th>Paciente</th><th>Forma de pago</th><th>Total</th><th>Pagado</th><th>Saldo</th></tr><?php foreach($invoices as $i): ?><tr><td><?=$i['id']?></td><td><?=e($i['first_name'].' '.$i['last_name'])?></td><td><?=e($i['payment_method'])?></td><td><?=e((string)$i['total'])?></td><td><?=e((string)$i['paid'])?></td><td><?=e((string)($i['total']-$i['paid']))?></td></tr><?php endforeach; ?></table></div>
        <?php if($invoices): ?><div class="grid"><div class="card"><h2>Agregar cargo</h2><form method="post"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="invoice_item"><label>Cuenta<select name="invoice_id"><?php foreach($invoices as $i): ?><option value="<?=$i['id']?>"><?=e((string)$i['id'].' · '.$i['first_name'].' '.$i['last_name'])?></option><?php endforeach; ?></select></label><label>Concepto<input name="description" required></label><label>Importe<input type="number" min="0.01" step="0.01" name="amount" required></label><button>Registrar cargo</button></form></div><div class="card"><h2>Registrar pago</h2><form method="post"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="payment"><label>Cuenta<select name="invoice_id"><?php foreach($invoices as $i): ?><option value="<?=$i['id']?>"><?=e((string)$i['id'].' · '.$i['first_name'].' '.$i['last_name'])?></option><?php endforeach; ?></select></label><label>Importe<input type="number" min="0.01" step="0.01" name="amount" required></label><button>Registrar pago</button></form></div></div><?php endif; ?>
        <?php
    } elseif ($page === 'admin_beds' && moduleRole()) {
        $beds=$pdo->query('SELECT id,code,unit_name,status FROM beds ORDER BY code')->fetchAll();
        ?><p class="subtitle">Cambia el estado de camas sin pacientes asignados.</p><div class="card"><table><tr><th>Cama</th><th>Unidad</th><th>Estado</th><th>Actualización</th></tr><?php foreach($beds as $b): ?><tr><td><?=e($b['code'])?></td><td><?=e($b['unit_name'])?></td><td><?=e($b['status'])?></td><td><?php if($b['status']!=='Ocupada'): ?><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=$token?>"><input type="hidden" name="action" value="bed_status"><input type="hidden" name="bed_id" value="<?=$b['id']?>"><select name="status"><option>Disponible</option><option>Reservada</option><option>En mantención</option></select><button>Guardar</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div><?php
    } else {
        echo '<div class="alert error">No tienes permiso para acceder a esta sección.</div>';
    }
}

function renderReports(): void
{
    $start = $_GET['start'] ?? date('Y-m-01');
    $end = $_GET['end'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $start > $end) {
        echo '<div class="alert error">Selecciona un período válido.</div>';
        return;
    }
    $pdo = db();
    $occupancy = $pdo->query("SELECT unit_name,COUNT(*) AS total,SUM(status='Disponible') AS free,SUM(status='Reservada') AS reserved,SUM(status='Ocupada') AS occupied,SUM(status='En mantención') AS maintenance FROM beds GROUP BY unit_name ORDER BY unit_name")->fetchAll();
    $admissions = $pdo->prepare('SELECT DATE(admitted_at) AS day,COUNT(*) AS total FROM patients WHERE admitted_at >= ? AND admitted_at < DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(admitted_at) ORDER BY day');
    $admissions->execute([$start,$end]);
    $exits = $pdo->prepare('SELECT DATE(discharged_at) AS day,COUNT(*) AS total FROM patients WHERE discharged_at >= ? AND discharged_at < DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(discharged_at) ORDER BY day');
    $exits->execute([$start,$end]);
    $payments = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at < DATE_ADD(?,INTERVAL 1 DAY)');
    $payments->execute([$start,$end]);
    $movements=$pdo->prepare('SELECT ev.happened_at,ev.event_name,b.code,b.unit_name,ev.old_status,ev.new_status FROM occupancy_events ev JOIN beds b ON b.id=ev.bed_id WHERE ev.happened_at>=? AND ev.happened_at<DATE_ADD(?,INTERVAL 1 DAY) ORDER BY ev.happened_at DESC LIMIT 100');
    $movements->execute([$start,$end]);
    ?>
    <p class="subtitle">Ocupación actual y movimientos del período seleccionado.</p>
    <div class="card"><form method="get" class="filters"><input type="hidden" name="page" value="report"><label>Desde<input type="date" name="start" value="<?=e($start)?>" required></label><label>Hasta<input type="date" name="end" value="<?=e($end)?>" required></label><button>Consultar</button></form></div>
    <div class="card"><h2>Ocupación por unidad</h2><table><tr><th>Unidad</th><th>Total</th><th>Disponibles</th><th>Reservadas</th><th>Ocupadas</th><th>En mantención</th></tr><?php foreach($occupancy as $r): ?><tr><td><?=e($r['unit_name'])?></td><td><?=$r['total']?></td><td><?=$r['free']?></td><td><?=$r['reserved']?></td><td><?=$r['occupied']?></td><td><?=$r['maintenance']?></td></tr><?php endforeach; ?></table></div>
    <div class="grid"><div class="card"><h2>Ingresos</h2><table><tr><th>Fecha</th><th>Total</th></tr><?php foreach($admissions as $r): ?><tr><td><?=e($r['day'])?></td><td><?=$r['total']?></td></tr><?php endforeach; ?></table></div><div class="card"><h2>Salidas</h2><table><tr><th>Fecha</th><th>Total</th></tr><?php foreach($exits as $r): ?><tr><td><?=e($r['day'])?></td><td><?=$r['total']?></td></tr><?php endforeach; ?></table></div></div>
    <div class="card"><h2>Movimientos de camas en el período</h2><table><tr><th>Fecha</th><th>Unidad</th><th>Cama</th><th>Evento</th><th>De</th><th>A</th></tr><?php foreach($movements as $m): ?><tr><td><?=e($m['happened_at'])?></td><td><?=e($m['unit_name'])?></td><td><?=e($m['code'])?></td><td><?=e($m['event_name'])?></td><td><?=e($m['old_status'])?></td><td><?=e($m['new_status'])?></td></tr><?php endforeach; ?></table><p class="muted">La tabla histórica registra movimientos ocurridos después de instalar esta ampliación.</p><button type="button" onclick="window.print()">Imprimir informe</button></div>
    <?php if(moduleRole('billing')): ?><div class="card"><strong>Pagos registrados en el período: <?=e((string)$payments->fetchColumn())?></strong></div><?php endif; ?>
    <?php
}
