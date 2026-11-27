<?php
declare(strict_types=1);

function appointmentAction(string $action): bool
{
    if (!in_array($action, ['create_slot', 'book_slot', 'cancel_appointment', 'attend_appointment'], true)) {
        return false;
    }

    $pdo = db();
    if ($action === 'create_slot') {
        if (($_SESSION['user']['role'] ?? '') !== 'admin') {
            throw new RuntimeException('Solo administración puede crear horarios.');
        }
        $startsAt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $_POST['starts_at'] ?? '');
        if (!$startsAt || $startsAt <= new DateTimeImmutable()) {
            throw new RuntimeException('Selecciona una fecha y hora futuras.');
        }
        $stmt = $pdo->prepare('INSERT INTO appointment_slots (clinician_id, starts_at) VALUES (?, ?)');
        $stmt->execute([(int)($_POST['clinician_id'] ?? 0), $startsAt->format('Y-m-d H:i:s')]);
        flash('success', 'Horario creado.');
        return true;
    }

    $pdo->beginTransaction();
    try {
        if ($action === 'book_slot') {
            if (!roleCan('admission')) {
                throw new RuntimeException('Solo admisión puede registrar reservas desde esta pantalla.');
            }
            $name = trim((string)($_POST['patient_name'] ?? ''));
            $identifier = trim((string)($_POST['patient_identifier'] ?? ''));
            $phone = trim((string)($_POST['contact_phone'] ?? ''));
            if ($name === '' || $identifier === '' || $phone === '') {
                throw new RuntimeException('Completa nombre, identificación y teléfono del paciente.');
            }
            if (strlen($name) > 120 || strlen($identifier) > 32 || strlen($phone) > 32 || !preg_match('/^[+0-9 ()-]{7,32}$/', $phone)) {
                throw new RuntimeException('Revisa los datos del paciente. El teléfono debe contener entre 7 y 32 caracteres numéricos o separadores habituales.');
            }
            $stmt = $pdo->prepare("SELECT id FROM appointment_slots WHERE id=? AND status='Disponible' AND starts_at > NOW() FOR UPDATE");
            $stmt->execute([(int)($_POST['slot_id'] ?? 0)]);
            if (!$stmt->fetch()) {
                throw new RuntimeException('El horario ya no está disponible. Busca otra hora antes de intentar nuevamente.');
            }
            $stmt = $pdo->prepare('INSERT INTO appointments (slot_id, patient_name, patient_identifier, contact_phone) VALUES (?, ?, ?, ?)');
            $stmt->execute([(int)$_POST['slot_id'], $name, $identifier, $phone]);
            $appointmentId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE appointment_slots SET status='Confirmada' WHERE id=?")->execute([(int)$_POST['slot_id']]);
            $event = 'reserva_confirmada';
            $message = 'Reserva confirmada. Comprobante número ' . $appointmentId . '.';
        } else {
            $appointmentId = (int)($_POST['appointment_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT a.id, a.slot_id, a.status FROM appointments a WHERE a.id=? FOR UPDATE');
            $stmt->execute([$appointmentId]);
            $appointment = $stmt->fetch();
            if (!$appointment || $appointment['status'] !== 'Confirmada') {
                throw new RuntimeException('La reserva ya no está confirmada.');
            }
            if ($action === 'attend_appointment' && !roleCan('prescription')) {
                throw new RuntimeException('Solo personal clínico puede registrar la atención.');
            }
            if ($action === 'attend_appointment' && ($_SESSION['user']['role'] ?? '') === 'doctor') {
                $assigned = $pdo->prepare('SELECT 1 FROM appointment_slots sl JOIN clinicians c ON c.id=sl.clinician_id WHERE sl.id=? AND c.user_id=?');
                $assigned->execute([$appointment['slot_id'], (int)$_SESSION['user']['id']]);
                if (!$assigned->fetch()) {
                    throw new RuntimeException('La hora pertenece a otro profesional.');
                }
            }
            if ($action === 'cancel_appointment' && !roleCan('admission')) {
                throw new RuntimeException('Solo admisión puede cancelar reservas.');
            }
            $newStatus = $action === 'attend_appointment' ? 'Atendida' : 'Cancelada';
            $slotStatus = $action === 'attend_appointment' ? 'Atendida' : 'Disponible';
            $pdo->prepare('UPDATE appointments SET status=? WHERE id=?')->execute([$newStatus, $appointmentId]);
            $pdo->prepare('UPDATE appointment_slots SET status=? WHERE id=?')->execute([$slotStatus, $appointment['slot_id']]);
            $event = $action;
            $message = $newStatus === 'Atendida' ? 'Atención registrada.' : 'Reserva cancelada y horario disponible nuevamente.';
        }
        $pdo->prepare('INSERT INTO audit_events (user_id, event_name, record_type, record_id) VALUES (?, ?, ?, ?)')
            ->execute([(int)$_SESSION['user']['id'], $event, 'appointment', $appointmentId]);
        $pdo->commit();
        flash('success', $message);
        return true;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function renderAppointments(): void
{
    $pdo = db();
    $specialties = $pdo->query('SELECT id,name FROM specialties ORDER BY name')->fetchAll();
    $clinicians = $pdo->query('SELECT c.id,c.name,s.name AS specialty FROM clinicians c JOIN specialties s ON s.id=c.specialty_id WHERE c.active=1 ORDER BY c.name')->fetchAll();
    $specialty = (int)($_GET['specialty'] ?? 0);
    $stmt = $pdo->prepare("SELECT sl.id,sl.starts_at,c.name AS clinician,s.name AS specialty FROM appointment_slots sl JOIN clinicians c ON c.id=sl.clinician_id JOIN specialties s ON s.id=c.specialty_id WHERE sl.status='Disponible' AND sl.starts_at > NOW() AND (?=0 OR s.id=?) ORDER BY sl.starts_at LIMIT 100");
    $stmt->execute([$specialty,$specialty]);
    $slots = $stmt->fetchAll();
    $agendaSql = "SELECT a.id,a.patient_name,a.status,sl.starts_at,c.name AS clinician FROM appointments a JOIN appointment_slots sl ON sl.id=a.slot_id JOIN clinicians c ON c.id=sl.clinician_id";
    if (($_SESSION['user']['role'] ?? '') === 'doctor') {
        $stmt = $pdo->prepare($agendaSql . ' WHERE c.user_id=? ORDER BY sl.starts_at DESC LIMIT 100');
        $stmt->execute([(int)$_SESSION['user']['id']]);
        $appointments = $stmt->fetchAll();
    } else {
        $appointments = $pdo->query($agendaSql . ' ORDER BY sl.starts_at DESC LIMIT 100')->fetchAll();
    }
?>
<p class="subtitle">Consulta especialidades, selecciona una hora y revisa las reservas registradas.</p>
<nav class="steps" aria-label="Pasos para reservar"><span>1. Buscar hora</span><span>2. Completar datos</span><span>3. Confirmar reserva</span></nav>
<?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
<div class="card"><h2>Crear horario</h2><form method="post" class="filters"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="create_slot"><label>Profesional<select name="clinician_id" required><?php foreach ($clinicians as $c): ?><option value="<?=$c['id']?>"><?=e($c['name'].' · '.$c['specialty'])?></option><?php endforeach; ?></select></label><label>Fecha y hora<input type="datetime-local" name="starts_at" required></label><button>Agregar horario</button></form></div>
<?php endif; ?>
<div class="card"><h2>Buscar horas</h2><form method="get" class="filters"><input type="hidden" name="page" value="appointments"><label>Especialidad<select name="specialty"><option value="0">Todas</option><?php foreach ($specialties as $s): ?><option value="<?=$s['id']?>" <?=$specialty===(int)$s['id']?'selected':''?>><?=e($s['name'])?></option><?php endforeach; ?></select></label><button>Buscar</button></form></div>
<?php if (roleCan('admission')): ?>
<section class="card" aria-labelledby="booking-title"><h2 id="booking-title">Solicitar una hora</h2>
<p id="booking-help" class="muted">Los campos marcados con * son obligatorios. Usa datos ficticios en esta demostración. El horario se verifica nuevamente al guardar.</p>
<?php if (!$slots): ?><p class="alert warning" role="status">No hay horas disponibles con este filtro. Prueba otra especialidad o solicita un nuevo horario.</p><?php endif; ?>
<form method="post" class="grid-form" onsubmit="return confirm('¿Confirmar esta reserva con los datos ingresados?')">
<input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="book_slot">
<label class="span-2" for="slot-id">Hora disponible *<select id="slot-id" name="slot_id" required aria-describedby="booking-help" <?=!$slots?'disabled':''?>><option value="">Selecciona un horario</option><?php foreach ($slots as $slot): ?><option value="<?=$slot['id']?>"><?=e($slot['specialty'].' · '.$slot['clinician'].' · '.date('d/m/Y H:i',strtotime($slot['starts_at'])))?></option><?php endforeach; ?></select></label>
<label for="patient-name">Nombre del paciente *<input id="patient-name" name="patient_name" required maxlength="120" autocomplete="name"></label>
<label for="patient-identifier">Identificación *<input id="patient-identifier" name="patient_identifier" required maxlength="32" autocomplete="off"></label>
<label for="contact-phone">Teléfono *<input id="contact-phone" name="contact_phone" type="tel" required maxlength="32" pattern="[+0-9 ()-]{7,32}" title="Entre 7 y 32 caracteres: números, espacios, +, paréntesis o guiones" autocomplete="tel" aria-describedby="phone-help"><small id="phone-help" class="field-help">Entre 7 y 32 caracteres; admite +, espacios y guiones.</small></label>
<div class="actions span-2"><a class="button secondary" href="?page=dashboard">Volver al panel</a><button type="submit" <?=!$slots?'disabled':''?>>Confirmar reserva</button></div></form></section><?php endif; ?>
<div class="card"><h2>Agenda de reservas</h2><div class="table-scroll"><table><thead><tr><th>Comprobante</th><th>Paciente</th><th>Profesional</th><th>Fecha y hora</th><th>Estado</th><th>Acción</th></tr></thead><tbody><?php foreach ($appointments as $a): ?><tr><td><?=$a['id']?></td><td><?=e($a['patient_name'])?></td><td><?=e($a['clinician'])?></td><td><?=e(date('d/m/Y H:i',strtotime($a['starts_at'])))?></td><td><?=e($a['status'])?></td><td><?php if ($a['status']==='Confirmada' && (roleCan('admission') || roleCan('prescription'))): ?><form method="post" onsubmit="return confirm('¿Confirmar el cambio de estado de esta reserva?')"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="appointment_id" value="<?=$a['id']?>"><input type="hidden" name="action" value="<?=roleCan('prescription') && !roleCan('admission')?'attend_appointment':'cancel_appointment'?>"><button class="secondary"><?=roleCan('prescription') && !roleCan('admission')?'Registrar atención':'Cancelar reserva'?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$appointments): ?><p class="muted">Aún no hay reservas registradas.</p><?php endif; ?></div>
<?php
}
