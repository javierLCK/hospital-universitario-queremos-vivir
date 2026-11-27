<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config/database.php';
require __DIR__ . '/appointments.php';
require __DIR__ . '/hospital_modules.php';
require __DIR__ . '/extended_modules.php';

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function flash(string $key, ?string $message = null): ?string { if ($message !== null) { $_SESSION['flash'][$key] = $message; return null; } $value = $_SESSION['flash'][$key] ?? null; unset($_SESSION['flash'][$key]); return $value; }
function csrf(): string { if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(24)); } return $_SESSION['csrf']; }
function checkCsrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(403); exit('Solicitud no válida. Vuelve a intentarlo.'); } }
function loggedIn(): bool { return isset($_SESSION['user']); }
function roleCan(string $action): bool { $role = $_SESSION['user']['role'] ?? ''; return $role === 'admin' || ($action === 'admission' && $role === 'admission') || ($action === 'prescription' && $role === 'doctor'); }
function go(string $page): never { header('Location: index.php?page=' . $page); exit; }

$page = $_GET['page'] ?? 'dashboard';
if ($page === 'logout') { session_destroy(); header('Location: index.php?page=login'); exit; }
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $stmt = db()->prepare('SELECT u.*,COALESCE(a.active,1) active,a.locked_until FROM users u LEFT JOIN user_access a ON a.user_id=u.id WHERE u.username=?');
    $stmt->execute([trim((string)($_POST['username']??''))]); $user = $stmt->fetch();
    $valid=$user && hash_equals((string)$user['password_hash'],hash('sha256',(string)($_POST['password']??'')));
    if ($user && (int)$user['active']===1 && ($user['locked_until']===null || strtotime($user['locked_until'])<time()) && $valid) {
        db()->prepare('UPDATE user_access SET failed_attempts=0,locked_until=NULL WHERE user_id=?')->execute([$user['id']]);
        session_regenerate_id(true);unset($user['password_hash']);$_SESSION['user'] = $user; flash('success', 'Sesión iniciada correctamente.'); go('dashboard');
    }
    if ($user && (int)$user['active']===1 && !$valid) db()->prepare('UPDATE user_access SET failed_attempts=failed_attempts+1,locked_until=IF(failed_attempts+1>=5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),locked_until) WHERE user_id=?')->execute([$user['id']]);
    flash('error', 'Usuario o contraseña incorrectos.'); go('login');
}
if (!loggedIn() && $page !== 'login') { go('login'); }
if (loggedIn()) {
    $q=db()->prepare('SELECT u.role,COALESCE(a.active,1) active,a.locked_until FROM users u LEFT JOIN user_access a ON a.user_id=u.id WHERE u.id=?');
    $q->execute([(int)$_SESSION['user']['id']]);$access=$q->fetch();
    if (!$access || !(int)$access['active'] || ($access['locked_until']!==null && strtotime($access['locked_until'])>=time())) {
        session_destroy();go('login');
    }
    $_SESSION['user']['role']=$access['role'];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && loggedIn()) {
    checkCsrf(); $action = $_POST['action'] ?? '';
    try {
        if (in_array($action, ['create_slot','book_slot','cancel_appointment','attend_appointment'], true)) {
            appointmentAction($action);
            go('appointments');
        }
        if (extendedAction($action)) go($page);
        if (moduleAction($action)) {
            go($page);
        }
        if ($action === 'admit') {
            if (!roleCan('admission')) throw new RuntimeException('No tienes permiso para registrar ingresos.');
            $required = ['first_name','last_name','age','sex','address','bed_id','doctor_id']; foreach ($required as $field) { if (trim((string)($_POST[$field] ?? '')) === '') throw new RuntimeException('Completa todos los campos obligatorios.'); }
            $age = filter_var($_POST['age'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 120]]);
            if ($age === false || $age === null) throw new RuntimeException('La edad debe ser un número entero entre 0 y 120.');
            if (!in_array($_POST['sex'] ?? '', ['Femenino', 'Masculino', 'Otro'], true)) throw new RuntimeException('Selecciona una opción válida para sexo.');
            if (strlen(trim((string)$_POST['first_name'])) > 120 || strlen(trim((string)$_POST['last_name'])) > 120 || strlen(trim((string)$_POST['address'])) > 255) throw new RuntimeException('Revisa la longitud del nombre, apellidos y dirección.');
            $paymentMethod = $_POST['payment_method'] ?? '';
            if (!in_array($paymentMethod, ['Aseguradora', 'Efectivo', 'Cheque', 'Tarjeta'], true)) throw new RuntimeException('Selecciona una forma de pago.');
            $pdo = db(); $pdo->beginTransaction();
            $bed = $pdo->prepare("SELECT id FROM beds WHERE id = ? AND status = 'Disponible' FOR UPDATE"); $bed->execute([(int)$_POST['bed_id']]); if (!$bed->fetch()) throw new RuntimeException('La cama seleccionada ya no está disponible.');
            $doctorId = (int)$_POST['doctor_id'];
            $doctor = $pdo->prepare("SELECT u.id FROM users u LEFT JOIN user_access a ON a.user_id=u.id WHERE u.id=? AND u.role='doctor' AND COALESCE(a.active,1)=1 FOR UPDATE");
            $doctor->execute([$doctorId]);
            if (!$doctor->fetch()) throw new RuntimeException('Selecciona un médico activo para el paciente.');
            $number = 'HC-' . str_pad((string)random_int(1, 9999999), 7, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare('INSERT INTO patients (record_number,first_name,last_name,age,sex,address,contraindications,bed_id) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([$number, trim($_POST['first_name']), trim($_POST['last_name']), $age, $_POST['sex'], trim($_POST['address']), trim($_POST['contraindications']), (int)$_POST['bed_id']]);
            $patientId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO care_assignments(patient_id,user_id) VALUES(?,?)')->execute([$patientId,$doctorId]);
            $triageId=(int)($_POST['triage_id']??0);
            if ($triageId>0) {
                $q=$pdo->prepare('SELECT doctor_id,unit_name FROM triage_exams WHERE id=? AND admitted_patient_id IS NULL FOR UPDATE');$q->execute([$triageId]);$triage=$q->fetch();
                $bedUnit=$pdo->prepare('SELECT unit_name FROM beds WHERE id=?');$bedUnit->execute([(int)$_POST['bed_id']]);
                if (!$triage || $triage['unit_name']!==$bedUnit->fetchColumn()) throw new RuntimeException('La cama debe corresponder a la unidad indicada en urgencias.');
                $pdo->prepare('UPDATE triage_exams SET admitted_patient_id=? WHERE id=?')->execute([$patientId,$triageId]);
            }
            $pdo->prepare('INSERT INTO invoices (patient_id,payment_method) VALUES (?,?)')->execute([$patientId,$paymentMethod]);
            $pdo->prepare("UPDATE beds SET status='Ocupada' WHERE id=?")->execute([(int)$_POST['bed_id']]);
            $pdo->prepare("INSERT INTO occupancy_events(bed_id,patient_id,event_name,old_status,new_status,actor_id) VALUES (?,?,'Ingreso','Disponible','Ocupada',?)")->execute([(int)$_POST['bed_id'],$patientId,(int)$_SESSION['user']['id']]);
            foreach(['nurse','pharmacy','diet'] as $recipient) noticeRole($recipient,$patientId,'Ingreso de ficha '.$number.' registrado.');
            $pdo->prepare('INSERT INTO audit_events (user_id,event_name,record_type,record_id) VALUES (?,?,?,?)')->execute([(int)$_SESSION['user']['id'],'ingreso_registrado','patient',$patientId]);
            $pdo->commit(); flash('success', 'Ingreso registrado. Ficha clínica ' . $number . '. Cuenta de cobro abierta.'); go('patients');
        }
        if ($action === 'prescribe') {
            if (!roleCan('prescription')) throw new RuntimeException('No tienes permiso para registrar prescripciones.');
            if (!patientAllowed((int)($_POST['patient_id']??0))) throw new RuntimeException('Paciente no asignado a este profesional.');
            $medicine=trim((string)($_POST['medicine']??''));$dose=trim((string)($_POST['dose']??''));
            if ($medicine===''||$dose==='') throw new RuntimeException('Indica medicamento y dosis.');
            $stmt = db()->prepare('INSERT INTO prescriptions (patient_id,medicine,dose,notes) VALUES (?,?,?,?)'); $stmt->execute([(int)$_POST['patient_id'],$medicine,$dose,trim((string)($_POST['notes']??''))]);
            noticeRole('pharmacy',(int)$_POST['patient_id'],'Nueva prescripción para paciente #'.(int)$_POST['patient_id'].'.');
            flash('success', 'Prescripción registrada.'); go('prescriptions&patient_id='.(int)$_POST['patient_id']);
        }
        if ($action === 'discharge') {
            if (!roleCan('admission')) throw new RuntimeException('No tienes permiso para registrar altas.');
            $pdo = db(); $pdo->beginTransaction(); $stmt = $pdo->prepare('SELECT bed_id FROM patients WHERE id=? AND discharged_at IS NULL FOR UPDATE'); $stmt->execute([(int)$_POST['patient_id']]); $patient = $stmt->fetch(); if (!$patient) throw new RuntimeException('No se encontró un ingreso activo.');
            $pdo->prepare('UPDATE patients SET discharged_at=NOW(),bed_id=NULL WHERE id=?')->execute([(int)$_POST['patient_id']]); $pdo->prepare("UPDATE beds SET status='Disponible' WHERE id=?")->execute([$patient['bed_id']]);
            $pdo->prepare("INSERT INTO occupancy_events(bed_id,patient_id,event_name,old_status,new_status,actor_id) VALUES (?,?,'Alta','Ocupada','Disponible',?)")->execute([$patient['bed_id'],(int)$_POST['patient_id'],(int)$_SESSION['user']['id']]);
            noticeRole('billing',(int)$_POST['patient_id'],'Alta registrada. La cuenta del paciente está lista para facturar.');
            $pdo->commit(); flash('success', 'Alta registrada y cama liberada.'); go('patients');
        }
    } catch (Throwable $error) { if (db()->inTransaction()) db()->rollBack(); flash('error', $error->getMessage()); go($page); }
}
if ($page === 'login'): ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Acceso | Queremos Vivir</title><link rel="stylesheet" href="assets/app.css"></head><body><section class="login"><h1>Hospital Queremos Vivir</h1><p class="subtitle">Acceso al sistema hospitalario</p><?php if ($m=flash('error')): ?><div class="alert error"><?=e($m)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><label>Usuario<input name="username" required autofocus></label><label style="margin-top:14px">Contraseña<input type="password" name="password" required></label><button style="width:100%;margin-top:20px">Ingresar</button></form><div class="credentials">Usuarios de demostración<br><strong>admision</strong>, <strong>medico</strong>, <strong>admin</strong>, <strong>enfermeria</strong>, <strong>farmacia</strong>, <strong>dietetica</strong>, <strong>cocina</strong> y <strong>cobro</strong><br>Contraseña para todos: <strong>Hospital2026!</strong></div></section></body></html><?php exit; endif;
$user = $_SESSION['user']; $success=flash('success'); $error=flash('error');
$roleNames = ['admission'=>'Personal de admisión','doctor'=>'Médica de planta','admin'=>'Administrador','nurse'=>'Enfermería','pharmacy'=>'Farmacia','diet'=>'Dietética','kitchen'=>'Cocina y reparto','billing'=>'Cobro'];
$labels=['dashboard'=>'Panel principal','admission'=>'Ingreso hospitalario','beds'=>'Disponibilidad de camas','patients'=>'Pacientes hospitalizados','prescriptions'=>'Prescripciones','report'=>'Informe de ocupación','appointments'=>'Reserva de horas','clinical'=>'Atención clínica','pharmacy'=>'Farmacia','diet'=>'Dietética y cocina','billing'=>'Cobros','admin_beds'=>'Administrar camas'];
$active = ($labels + extendedLabels())[$page] ?? 'Panel principal';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($active)?> | Hospital</title><link rel="stylesheet" href="assets/app.css"><link rel="stylesheet" href="assets/dashboard.css"></head><body><div class="app"><aside class="sidebar"><div class="brand">✚ Queremos Vivir<small>Hospital universitario</small></div><nav class="nav"><a class="<?= $page==='dashboard'?'active':'' ?>" href="?page=dashboard">Panel principal</a><?php if(roleCan('admission')): ?><a class="<?= $page==='admission'?'active':'' ?>" href="?page=admission">Ingreso hospitalario</a><?php endif; ?><a class="<?= $page==='beds'?'active':'' ?>" href="?page=beds">Disponibilidad de camas</a><a class="<?= $page==='patients'?'active':'' ?>" href="?page=patients">Pacientes hospitalizados</a><?php if(roleCan('prescription')): ?><a class="<?= $page==='prescriptions'?'active':'' ?>" href="?page=prescriptions">Prescripciones</a><?php endif; ?><?php if(moduleRole()): ?><a class="<?= $page==='report'?'active':'' ?>" href="?page=report">Informe de ocupación</a><?php endif; ?><a class="<?= $page==='appointments'?'active':'' ?>" href="?page=appointments">Reserva de horas</a><?php if(moduleRole('doctor','nurse')): ?><a class="<?= $page==='clinical'?'active':'' ?>" href="?page=clinical">Atención clínica</a><?php endif; ?><?php if(moduleRole('pharmacy')): ?><a class="<?= $page==='pharmacy'?'active':'' ?>" href="?page=pharmacy">Farmacia</a><?php endif; ?><?php if(moduleRole('nurse','doctor','diet','kitchen')): ?><a class="<?= $page==='diet'?'active':'' ?>" href="?page=diet">Dietética y cocina</a><?php endif; ?><?php if(moduleRole('billing')): ?><a class="<?= $page==='billing'?'active':'' ?>" href="?page=billing">Cobros</a><?php endif; ?><?php if(moduleRole()): ?><a class="<?= $page==='admin_beds'?'active':'' ?>" href="?page=admin_beds">Administrar camas</a><?php endif; ?><?php extendedNav(); ?></nav><div class="user"><strong><?=e($user['name'])?></strong><small><?=e($roleNames[$user['role']] ?? 'Personal')?></small></div></aside><div class="main"><header class="top"><span>Hospital Universitario / <?=e($active)?></span><a class="logout" href="?page=logout">Cerrar sesión</a></header><main class="content"><h1><?=e($active)?></h1>
<?php if($success): ?><div class="alert success" role="status" aria-live="polite"><?=e($success)?></div><?php endif; if($error): ?><div class="alert error" role="alert"><?=e($error)?></div><?php endif; ?>
<?php
if ($page === 'dashboard') {
    $stats = db()->query("SELECT COUNT(*) AS total, COALESCE(SUM(status='Disponible'),0) AS free, COALESCE(SUM(status='Ocupada'),0) AS occupied, COALESCE(SUM(status='Reservada'),0) AS reserved, COALESCE(SUM(status='En mantención'),0) AS maintenance FROM beds")->fetch();
    $shortcuts = [
        ['page' => 'beds', 'title' => 'Consultar camas', 'detail' => 'Revisa la disponibilidad por unidad y edificio.', 'label' => 'Ver camas'],
        ['page' => 'patients', 'title' => 'Pacientes hospitalizados', 'detail' => 'Consulta los ingresos activos y las camas asignadas.', 'label' => 'Ver pacientes'],
    ];
    if (roleCan('admission')) {
        $shortcuts[] = ['page' => 'admission', 'title' => 'Registrar ingreso', 'detail' => 'Inscribe a un paciente y asígnale una cama libre.', 'label' => 'Nuevo ingreso'];
    }
    if (roleCan('prescription')) {
        $shortcuts[] = ['page' => 'prescriptions', 'title' => 'Prescripciones', 'detail' => 'Registra medicamentos e indicaciones para pacientes.', 'label' => 'Abrir prescripciones'];
    }
    if (moduleRole()) $shortcuts[] = ['page' => 'report', 'title' => 'Informe de ocupación', 'detail' => 'Consulta el estado de las camas por unidad.', 'label' => 'Ver informe'];
    $shortcuts[] = ['page' => 'appointments', 'title' => 'Reserva de horas', 'detail' => 'Consulta especialidades, horarios y agenda médica.', 'label' => 'Ver horas'];
    if (moduleRole('doctor','nurse')) $shortcuts[] = ['page' => 'clinical', 'title' => 'Atención clínica', 'detail' => 'Consulta solicitudes de análisis y registra visitas.', 'label' => 'Abrir atención'];
    if (moduleRole('pharmacy')) $shortcuts[] = ['page' => 'pharmacy', 'title' => 'Farmacia', 'detail' => 'Revisa prescripciones, existencias y entregas.', 'label' => 'Abrir farmacia'];
    if (moduleRole('nurse','doctor','diet','kitchen')) $shortcuts[] = ['page' => 'diet', 'title' => 'Dietética y cocina', 'detail' => 'Sigue las órdenes de dieta hasta su entrega.', 'label' => 'Ver dietas'];
    if (moduleRole('billing')) $shortcuts[] = ['page' => 'billing', 'title' => 'Cobros', 'detail' => 'Registra cargos y consulta saldos de cuentas.', 'label' => 'Ver cuentas'];
    if (moduleRole()) $shortcuts[] = ['page' => 'admin_beds', 'title' => 'Administrar camas', 'detail' => 'Actualiza camas disponibles, reservadas o en mantención.', 'label' => 'Gestionar camas'];
?>
<p class="subtitle">Resumen operativo del hospital.</p>
<div class="report-grid bed-summary">
    <div class="card"><div class="stat"><?= (int)$stats['total'] ?></div><div class="muted">Camas registradas</div></div>
    <div class="card"><div class="stat"><?= (int)$stats['free'] ?></div><div class="muted">Disponibles</div></div>
    <div class="card"><div class="stat"><?= (int)$stats['occupied'] ?></div><div class="muted">Ocupadas</div></div>
    <div class="card"><div class="stat"><?= (int)$stats['reserved'] ?></div><div class="muted">Reservadas</div></div>
    <div class="card"><div class="stat"><?= (int)$stats['maintenance'] ?></div><div class="muted">En mantención</div></div>
</div>
<h2 class="shortcut-heading">Accesos rápidos</h2>
<div class="shortcut-grid">
    <?php foreach ($shortcuts as $shortcut): ?>
        <a class="shortcut" href="?page=<?= e($shortcut['page']) ?>">
            <strong><?= e($shortcut['title']) ?></strong>
            <span><?= e($shortcut['detail']) ?></span>
            <em><?= e($shortcut['label']) ?> →</em>
        </a>
    <?php endforeach; ?>
</div>
<?php } elseif (in_array($page,['clinical','pharmacy','diet','billing','admin_beds'],true)) { renderModule($page);
} elseif ($page === 'appointments') { renderAppointments();
} elseif ($page === 'admission' && roleCan('admission')) { $beds=db()->query("SELECT * FROM beds WHERE status='Disponible' ORDER BY unit_name, code")->fetchAll(); ?>
<p class="subtitle">Registra un paciente y asígnale una cama disponible.</p>
<nav class="steps" aria-label="Pasos de ingreso"><span>1. Identificar paciente</span><span>2. Elegir cama y médico</span><span>3. Confirmar ingreso</span></nav>
<section class="card" aria-labelledby="admission-title"><h2 id="admission-title">Datos del ingreso</h2>
<p class="muted" id="admission-help">Los campos marcados con * son obligatorios. Utiliza datos ficticios. La cama y el médico se vuelven a verificar al registrar.</p>
<?php if (!$beds): ?><p class="alert warning" role="status">No hay camas disponibles. Consulta la disponibilidad antes de registrar un ingreso.</p><?php endif; ?>
<form class="grid-form" method="post" onsubmit="return confirm('¿Confirmar el ingreso y la asignación de cama?')">
<input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="admit">
<label for="first-name">Nombre *<input id="first-name" name="first_name" required maxlength="120" autocomplete="given-name"></label>
<label for="last-name">Apellidos *<input id="last-name" name="last_name" required maxlength="120" autocomplete="family-name"></label>
<label for="patient-age">Edad *<input id="patient-age" type="number" name="age" min="0" max="120" step="1" required></label>
<label for="patient-sex">Sexo *<select id="patient-sex" name="sex" required><option value="">Selecciona una opción</option><option value="Femenino">Femenino</option><option value="Masculino">Masculino</option><option value="Otro">Otro</option></select></label>
<label class="span-2" for="patient-address">Dirección *<input id="patient-address" name="address" required maxlength="255" autocomplete="street-address"></label>
<label class="span-2" for="contraindications">Contraindicaciones<textarea id="contraindications" name="contraindications" placeholder="Alergias, intolerancias o indicaciones clínicas" aria-describedby="contraindications-help"></textarea><small class="field-help" id="contraindications-help">Si no hay información, deja el campo vacío y confírmalo con el profesional.</small></label>
<label class="span-2" for="triage-id">Examen de urgencias (opcional)<select id="triage-id" name="triage_id"><option value="0">Ingreso sin examen previo</option><?php foreach(db()->query('SELECT id,patient_name,unit_name FROM triage_exams WHERE admitted_patient_id IS NULL ORDER BY id DESC LIMIT 30') as $t): ?><option value="<?=$t['id']?>"><?=e('#'.$t['id'].' · '.$t['patient_name'].' · '.$t['unit_name'])?></option><?php endforeach; ?></select></label>
<label class="span-2" for="bed-id">Cama disponible *<select id="bed-id" name="bed_id" required aria-describedby="admission-help" <?=!$beds?'disabled':''?>><option value="">Selecciona una cama</option><?php foreach($beds as $bed): ?><option value="<?=$bed['id']?>"><?=e($bed['code'].' · '.$bed['unit_name'].' · Edificio '.$bed['building'])?></option><?php endforeach; ?></select></label>
<label class="span-2" for="doctor-id">Médico responsable *<select id="doctor-id" name="doctor_id" required><option value="">Selecciona un médico</option><?php foreach(db()->query("SELECT u.id,u.name FROM users u LEFT JOIN user_access a ON a.user_id=u.id WHERE u.role='doctor' AND COALESCE(a.active,1)=1 ORDER BY u.name") as $doctor): ?><option value="<?=$doctor['id']?>"><?=e($doctor['name'])?></option><?php endforeach; ?></select></label>
<label class="span-2" for="payment-method">Forma de pago *<select id="payment-method" name="payment_method" required><option value="">Selecciona una forma de pago</option><option>Aseguradora</option><option>Efectivo</option><option>Cheque</option><option>Tarjeta</option></select></label>
<p class="muted span-2">La forma de pago se registra al ingreso. Los cargos y pagos se gestionan en Cobros.</p>
<div class="actions span-2"><a class="button secondary" href="?page=dashboard">Volver al panel</a><button type="submit" <?=!$beds?'disabled':''?>>Registrar ingreso</button></div></form></section>
<?php } elseif ($page === 'beds') { $unit=$_GET['unit']??''; $building=$_GET['building']??''; $query='SELECT * FROM beds WHERE 1=1'; $params=[]; if($unit !== '') {$query.=' AND unit_name=?';$params[]=$unit;} if($building !== '') {$query.=' AND building=?';$params[]=$building;} $query.=' ORDER BY unit_name,room,code'; $stmt=db()->prepare($query);$stmt->execute($params);$beds=$stmt->fetchAll();$units=db()->query('SELECT DISTINCT unit_name FROM beds ORDER BY unit_name')->fetchAll(PDO::FETCH_COLUMN);$buildings=db()->query('SELECT DISTINCT building FROM beds ORDER BY building')->fetchAll(PDO::FETCH_COLUMN); ?>
<p class="subtitle">Consulta el estado actualizado de habitaciones y camas.</p><div class="card"><form class="filters" method="get"><input type="hidden" name="page" value="beds"><label>Unidad<select name="unit"><option value="">Todas las unidades</option><?php foreach($units as $u): ?><option <?= $unit===$u?'selected':'' ?>><?=e($u)?></option><?php endforeach; ?></select></label><label>Edificio<select name="building"><option value="">Todos</option><?php foreach($buildings as $b): ?><option <?= $building===$b?'selected':'' ?>><?=e($b)?></option><?php endforeach; ?></select></label><button>Filtrar</button></form></div><div class="card"><table><thead><tr><th>Cama</th><th>Habitación</th><th>Unidad</th><th>Edificio</th><th>Estado</th></tr></thead><tbody><?php foreach($beds as $bed): ?><tr><td><strong><?=e($bed['code'])?></strong></td><td><?=e($bed['room'])?></td><td><?=e($bed['unit_name'])?></td><td><?=e($bed['building'])?></td><td><span class="status <?=str_replace(' ','-',e($bed['status']))?>"><?=e($bed['status'])?></span></td></tr><?php endforeach; ?></tbody></table></div>
<?php } elseif ($page === 'patients' && in_array($user['role'],['admin','admission','doctor','nurse'],true)) {
    $name = trim((string)($_GET['name'] ?? ''));
    $unit = trim((string)($_GET['unit'] ?? ''));
    $date = trim((string)($_GET['date'] ?? ''));
    $stmt = db()->prepare("SELECT p.*,b.code,b.room,b.unit_name,(SELECT COALESCE(SUM(item.amount),0) FROM invoice_items item JOIN invoices i ON i.id=item.invoice_id WHERE i.patient_id=p.id) AS billed,(SELECT COALESCE(SUM(pay.amount),0) FROM payments pay JOIN invoices i ON i.id=pay.invoice_id WHERE i.patient_id=p.id) AS paid FROM patients p JOIN beds b ON b.id=p.bed_id WHERE p.discharged_at IS NULL AND CONCAT(p.first_name,' ',p.last_name) LIKE ? AND b.unit_name LIKE ? AND (?='' OR DATE(p.admitted_at)=?) ORDER BY p.admitted_at DESC");
    $stmt->execute(['%'.$name.'%', '%'.$unit.'%', $date, $date]);
    $patients = array_values(array_filter($stmt->fetchAll(), fn($p)=>patientAllowed((int)$p['id'])));
    $verified=($_GET['verified']??'')==='1';
    if ($user['role']==='admission' && (!$verified || ($name==='' && $unit==='' && $date===''))) $patients=[];
?>
<p class="subtitle">Busca pacientes con ingreso activo por nombre, unidad o fecha.</p>
<div class="card"><form method="get" class="filters"><input type="hidden" name="page" value="patients"><label>Nombre o apellido<input name="name" value="<?=e($name)?>"></label><label>Unidad<input name="unit" value="<?=e($unit)?>"></label><label>Fecha de ingreso<input type="date" name="date" value="<?=e($date)?>"></label><?php if($user['role']==='admission'): ?><label><input type="checkbox" name="verified" value="1" required <?= $verified?'checked':'' ?>> Confirmé que el solicitante puede recibir esta información</label><?php endif; ?><button>Buscar</button></form></div>
<div class="card"><table><thead><tr><th>Ficha</th><th>Paciente</th><th>Unidad y cama</th><th>Ingreso</th><?php if(roleCan('admission')): ?><th>Cuenta</th><th>Acción</th><?php endif; ?></tr></thead><tbody><?php foreach($patients as $p): ?><tr><td><strong><?=e($p['record_number'])?></strong></td><td><?=e($p['first_name'].' '.$p['last_name'])?><br><small><?=e($p['age'].' años · '.$p['sex'])?></small></td><td><?=e($p['unit_name'].' · Hab. '.$p['room'].' · '.$p['code'])?></td><td><?=date('d/m/Y H:i',strtotime($p['admitted_at']))?></td><?php if(roleCan('admission')): ?><td>Total: <?=e((string)$p['billed'])?> · Saldo: <?=e((string)($p['billed']-$p['paid']))?></td><td><a href="?page=patient_print&id=<?=$p['id']?>">Ficha</a> <form class="inline" method="post" onsubmit="return confirm('¿Registrar el alta de este paciente?')"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="discharge"><input type="hidden" name="patient_id" value="<?=$p['id']?>"><button class="danger">Registrar alta</button></form></td><?php endif; ?></tr><?php endforeach; ?></tbody></table><?php if (!$patients): ?><p class="muted">No se encontraron pacientes con esos criterios.</p><?php endif; ?></div>
<?php } elseif ($page === 'prescriptions' && roleCan('prescription')) {
    $patients=db()->query("SELECT p.*,b.code,b.room,b.unit_name FROM patients p JOIN beds b ON b.id=p.bed_id WHERE p.discharged_at IS NULL ORDER BY p.last_name")->fetchAll();
    $patients=array_values(array_filter($patients,fn($p)=>patientAllowed((int)$p['id'])));
    $selectedId=(int)($_GET['patient_id']??($patients[0]['id']??0));
    $selected=null;
    foreach ($patients as $patient) if ((int)$patient['id']===$selectedId) {$selected=$patient;break;}
    $prescriptions=[];
    if ($selected) {$stmt=db()->prepare('SELECT medicine,dose,notes,prescribed_at FROM prescriptions WHERE patient_id=? ORDER BY id DESC LIMIT 30');$stmt->execute([$selectedId]);$prescriptions=$stmt->fetchAll();}
?>
<p class="subtitle">Revisa la ficha del paciente antes de indicar un medicamento.</p>
<?php if ($patients): ?>
<div class="card"><form class="filters" method="get"><input type="hidden" name="page" value="prescriptions"><label>Paciente<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?=$p['id']?>" <?=$selectedId===(int)$p['id']?'selected':''?>><?=e($p['record_number'].' · '.$p['first_name'].' '.$p['last_name'])?></option><?php endforeach; ?></select></label><button>Ver ficha</button></form></div>
<?php endif; ?>
<?php if ($selected): ?>
<section class="clinical-profile" aria-label="Paciente seleccionado">
  <div><small>PACIENTE</small><strong><?=e($selected['first_name'].' '.$selected['last_name'])?></strong><span><?=e($selected['record_number'].' · '.$selected['age'].' años')?></span></div>
  <div><small>CAMA</small><strong><?=e($selected['code'])?></strong></div>
  <div><small>UNIDAD</small><strong><?=e($selected['unit_name'])?></strong></div>
  <div><small>INGRESO</small><strong><?=e(date('d/m/Y',strtotime($selected['admitted_at'])))?></strong></div>
</section>
<div class="contraindications-banner" role="note" aria-label="Contraindicaciones registradas">
  <span class="contraindications-icon" aria-hidden="true">⚠</span>
  <div><strong>Contraindicaciones registradas</strong><p><?=e(trim((string)($selected['contraindications']??'')) ?: 'No hay contraindicaciones anotadas en la ficha. Confirma esta información antes de prescribir.')?></p></div>
</div>
<div class="grid"><div class="card"><h2>Nueva prescripción</h2><p class="muted">Completa los datos de la indicación médica.</p><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="prescribe"><input type="hidden" name="patient_id" value="<?=$selectedId?>"><label>Medicamento<input name="medicine" required maxlength="120" placeholder="Nombre del medicamento"></label><label style="margin-top:12px">Dosis<input name="dose" placeholder="Ej. 500 mg cada 8 h" required maxlength="120"></label><label style="margin-top:12px">Indicaciones especiales<textarea name="notes" placeholder="Ej. Administrar después de las comidas"></textarea></label><button style="margin-top:14px">Guardar prescripción</button></form></div>
<div class="card"><h2>Prescripciones del paciente</h2><?php if (!$prescriptions): ?><p class="muted">Todavía no hay prescripciones registradas.</p><?php endif; ?><?php foreach($prescriptions as $r): ?><div class="prescription-item"><strong><?=e($r['medicine'])?></strong><span><?=e($r['dose'])?></span><?php if(trim((string)$r['notes'])!==''): ?><small><?=e($r['notes'])?></small><?php endif; ?><small><?=e(date('d/m/Y H:i',strtotime($r['prescribed_at'])))?></small></div><?php endforeach; ?></div></div>
<?php else: ?><div class="alert warning">No hay pacientes asignados disponibles para prescribir.</div><?php endif; ?>
<?php } elseif ($page === 'report' && moduleRole()) { renderReports(); } elseif (extendedRender($page)) {} else { ?>
<div class="alert error">No tienes permisos para acceder a esta sección.</div>
<?php } ?></main></div></div></body></html>
