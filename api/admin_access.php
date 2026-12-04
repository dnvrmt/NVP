<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function access_respond(int $status, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(
        ['message' => $message] + $extra,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function access_start_session(): void
{
    $basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')));
    session_name('NVPADMINSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => rtrim($basePath, '/') . '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function access_current_admin(mysqli $db): ?array
{
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($adminId < 1) {
        return null;
    }

    $statement = $db->prepare(
        'SELECT id, full_name, email, role, is_active FROM admin_users WHERE id = ? LIMIT 1'
    );
    $statement->bind_param('i', $adminId);
    $statement->execute();
    $admin = $statement->get_result()->fetch_assoc();

    if (!$admin || (int)$admin['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        return null;
    }

    $admin['id'] = (int)$admin['id'];
    return $admin;
}

function access_check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || $stored === '' || !hash_equals($stored, $sent)) {
        access_respond(403, 'Nag-expire ang security check. Mag-login muli.');
    }
}

function access_audit(mysqli $db, int $adminId, string $action): void
{
    $statement = $db->prepare(
        'INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)'
    );
    $statement->bind_param('is', $adminId, $action);
    $statement->execute();
}

function access_veterinarian_has_patient(mysqli $db, int $veterinarianId, int $petId): bool
{
    $statement = $db->prepare(
        "SELECT
           EXISTS(SELECT 1 FROM appointments
                  WHERE pet_id=? AND veterinarian_id=? AND status NOT IN ('rejected','cancelled')) OR
           EXISTS(SELECT 1 FROM clinical_consultations
                  WHERE pet_id=? AND veterinarian_id=?) OR
           EXISTS(SELECT 1 FROM medical_records
                  WHERE pet_id=? AND veterinarian_id=?) OR
           EXISTS(SELECT 1 FROM vaccination_records WHERE pet_id=? AND veterinarian_id=?) OR
           EXISTS(SELECT 1 FROM prescriptions WHERE pet_id=? AND veterinarian_id=?) OR
           EXISTS(SELECT 1 FROM medical_certificates WHERE pet_id=? AND veterinarian_id=?) OR
           EXISTS(SELECT 1 FROM follow_up_records WHERE pet_id=? AND veterinarian_id=?) AS has_access"
    );
    $statement->bind_param(
        'iiiiiiiiiiiiii',
        $petId,$veterinarianId,$petId,$veterinarianId,$petId,$veterinarianId,
        $petId,$veterinarianId,$petId,$veterinarianId,$petId,$veterinarianId,$petId,$veterinarianId
    );
    $statement->execute();
    return (int)$statement->get_result()->fetch_assoc()['has_access'] === 1;
}

function access_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function access_valid_datetime(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d H:i:s') === $value;
}

function access_clinic_hours(mysqli $db): array
{
    $result = $db->query(
        "SELECT setting_key,setting_value FROM clinic_settings
         WHERE setting_key IN ('operating_hours','appointment_advance_days')"
    )->fetch_all(MYSQLI_ASSOC);
    $settings = [];
    foreach ($result as $setting) {
        $settings[$setting['setting_key']] = $setting['setting_value'];
    }
    $hoursText = (string)($settings['operating_hours'] ?? 'Monday-Saturday: 8:00 AM-5:00 PM');
    $openMinutes = 8 * 60;
    $closeMinutes = 17 * 60;
    if (preg_match('/(\d{1,2}:\d{2}\s*[AP]M)\s*-\s*(\d{1,2}:\d{2}\s*[AP]M)/i', $hoursText, $match)) {
        $open = DateTimeImmutable::createFromFormat('g:i A', strtoupper(trim($match[1])));
        $close = DateTimeImmutable::createFromFormat('g:i A', strtoupper(trim($match[2])));
        if ($open && $close) {
            $openMinutes = (int)$open->format('H') * 60 + (int)$open->format('i');
            $closeMinutes = (int)$close->format('H') * 60 + (int)$close->format('i');
        }
    }
    $days = preg_match('/Monday\s*-\s*Friday/i', $hoursText) ? [1,2,3,4,5]
        : (preg_match('/Daily|Sunday\s*-\s*Saturday/i', $hoursText) ? [0,1,2,3,4,5,6] : [1,2,3,4,5,6]);
    $advanceDays = filter_var($settings['appointment_advance_days'] ?? 30, FILTER_VALIDATE_INT);
    return [
        'open_minutes' => $openMinutes,
        'close_minutes' => $closeMinutes,
        'days' => $days,
        'advance_days' => $advanceDays === false ? 30 : max(1, min(180, $advanceDays)),
    ];
}

function access_veterinarian_slot_available(
    mysqli $db,
    int $veterinarianId,
    string $slotStart,
    string $slotEnd,
    int $excludeAppointmentId = 0
): bool {
    $statement = $db->prepare(
        "SELECT a.id FROM appointments a LEFT JOIN services s ON s.id=a.service_id
         WHERE (a.veterinarian_id=? OR a.veterinarian_id IS NULL)
           AND a.status IN ('pending','approved')
           AND a.appointment_at<? AND TIMESTAMPADD(MINUTE,COALESCE(s.duration_minutes,30),a.appointment_at)>?
           AND a.id<>?
         LIMIT 1"
    );
    $statement->bind_param('issi', $veterinarianId, $slotEnd, $slotStart, $excludeAppointmentId);
    $statement->execute();
    if ($statement->get_result()->fetch_assoc()) {
        return false;
    }
    $statement = $db->prepare(
        'SELECT id FROM veterinarian_unavailability
         WHERE veterinarian_id=? AND starts_at<? AND ends_at>? LIMIT 1'
    );
    $statement->bind_param('iss', $veterinarianId, $slotEnd, $slotStart);
    $statement->execute();
    return !$statement->get_result()->fetch_assoc();
}

function access_appointment_slot_available(
    mysqli $db,
    string $appointmentAt,
    ?int $serviceId,
    ?int $veterinarianId,
    int $excludeAppointmentId = 0
): bool {
    if (!access_valid_datetime($appointmentAt)) {
        return false;
    }
    $start = new DateTimeImmutable($appointmentAt);
    $hours = access_clinic_hours($db);
    $today = new DateTimeImmutable('today');
    if ($start < new DateTimeImmutable() ||
        $start > $today->modify('+' . $hours['advance_days'] . ' days') ||
        !in_array((int)$start->format('w'), $hours['days'], true)) {
        return false;
    }
    $duration = 30;
    if ($serviceId !== null) {
        $statement = $db->prepare('SELECT duration_minutes FROM services WHERE id=? AND is_available=1');
        $statement->bind_param('i', $serviceId);
        $statement->execute();
        $service = $statement->get_result()->fetch_assoc();
        if (!$service) {
            return false;
        }
        $duration = max(15, (int)$service['duration_minutes']);
    }
    $minute = (int)$start->format('H') * 60 + (int)$start->format('i');
    if ($minute < $hours['open_minutes'] ||
        $minute >= $hours['close_minutes'] ||
        $minute + $duration > $hours['close_minutes']) {
        return false;
    }
    $end = $start->modify('+' . $duration . ' minutes');
    $slotStart = $start->format('Y-m-d H:i:s');
    $slotEnd = $end->format('Y-m-d H:i:s');
    if ($veterinarianId !== null) {
        $statement = $db->prepare(
            "SELECT id FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1"
        );
        $statement->bind_param('i', $veterinarianId);
        $statement->execute();
        if (!$statement->get_result()->fetch_assoc()) {
            return false;
        }
        return access_veterinarian_slot_available(
            $db,
            $veterinarianId,
            $slotStart,
            $slotEnd,
            $excludeAppointmentId
        );
    }
    $veterinarians = $db->query(
        "SELECT id FROM admin_users WHERE role='veterinarian' AND is_active=1"
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($veterinarians as $veterinarian) {
        if (access_veterinarian_slot_available(
            $db,
            (int)$veterinarian['id'],
            $slotStart,
            $slotEnd,
            $excludeAppointmentId
        )) {
            return true;
        }
    }
    return false;
}

function access_veterinarian_owns_record(mysqli $db, string $table, int $recordId, int $veterinarianId): bool
{
    if (!in_array($table, [
        'clinical_diagnoses','clinical_treatments','vaccination_records',
        'prescriptions','medical_certificates','follow_up_records',
    ], true)) {
        throw new InvalidArgumentException('Unsupported clinical record table.');
    }
    $statement = $db->prepare("SELECT id FROM {$table} WHERE id=? AND veterinarian_id=? LIMIT 1");
    $statement->bind_param('ii', $recordId, $veterinarianId);
    $statement->execute();
    return (bool)$statement->get_result()->fetch_assoc();
}

function access_clinical_notice(mysqli $db, int $petId, string $title, string $message, int $veterinarianId): void
{
    $statement = $db->prepare(
        "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
         SELECT 'client',owner_id,?,?,? FROM pets WHERE id=?"
    );
    $statement->bind_param('ssii', $title, $message, $veterinarianId, $petId);
    $statement->execute();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    access_respond(405, 'Hindi suportado ang request na ito.');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    access_respond(400, 'Hindi nabasa ang ipinadalang impormasyon.');
}

access_start_session();
$db = clinic_db();
$action = (string)($input['action'] ?? '');
$transactionActive = false;

try {
    if ($action === 'login') {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        if (
            strlen($email) > 254 ||
            filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
            $password === '' ||
            strlen($password) > 72
        ) {
            access_respond(422, 'Ilagay ang valid na email at password.');
        }

        $now = time();
        $emailKey = hash('sha256', $email);
        $db->begin_transaction();
        $transactionActive = true;
        $statement = $db->prepare(
            'INSERT IGNORE INTO admin_login_attempts
            (email_key, failed_attempts, window_started_at, locked_until)
            VALUES (?, 0, ?, NULL)'
        );
        $statement->bind_param('si', $emailKey, $now);
        $statement->execute();

        $statement = $db->prepare(
            'SELECT failed_attempts, window_started_at, locked_until
            FROM admin_login_attempts WHERE email_key = ? FOR UPDATE'
        );
        $statement->bind_param('s', $emailKey);
        $statement->execute();
        $attempt = $statement->get_result()->fetch_assoc();

        if ($attempt['locked_until'] !== null && (int)$attempt['locked_until'] > $now) {
            $db->commit();
            $transactionActive = false;
            access_respond(429, 'Pansamantalang naka-lock ang login. Subukan muli makalipas ang 15 minuto.');
        }

        $statement = $db->prepare(
            'SELECT id, full_name, email, password_hash, role
            FROM admin_users WHERE email = ? AND is_active = 1 LIMIT 1'
        );
        $statement->bind_param('s', $email);
        $statement->execute();
        $admin = $statement->get_result()->fetch_assoc();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            $statement = $db->prepare('DELETE FROM admin_login_attempts WHERE email_key = ?');
            $statement->bind_param('s', $emailKey);
            $statement->execute();
            $db->commit();
            $transactionActive = false;

            session_regenerate_id(true);
            unset($_SESSION['client_id'], $_SESSION['client_name'], $_SESSION['client_email']);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
            $auditAction = 'admin_login';
            $audit->bind_param('is', $admin['id'], $auditAction);
            $audit->execute();
            access_respond(200, 'Matagumpay ang pag-login.', [
                'csrf' => $_SESSION['csrf_token'],
                'admin' => [
                    'id' => (int)$admin['id'],
                    'full_name' => $admin['full_name'],
                    'email' => $admin['email'],
                    'role' => $admin['role'],
                ],
            ]);
        }

        if (!$admin) {
            $statement = $db->prepare(
                'SELECT password_hash, status FROM access_requests WHERE email = ? LIMIT 1'
            );
            $statement->bind_param('s', $email);
            $statement->execute();
            $request = $statement->get_result()->fetch_assoc();
            if ($request && password_verify($password, $request['password_hash'])) {
                $db->commit();
                $transactionActive = false;
                $message = $request['status'] === 'pending'
                    ? 'Pending pa ang access request. Admin ang magre-review nito.'
                    : 'Hindi naaprubahan ang access request. Makipag-ugnayan sa clinic.';
                access_respond(403, $message);
            }
        }

        $failed = (int)$attempt['failed_attempts'];
        $window = (int)$attempt['window_started_at'];
        if ($window <= $now - 900 || $attempt['locked_until'] !== null) {
            $failed = 0;
            $window = $now;
        }
        $failed++;
        $lockedUntil = $failed >= 5 ? $now + 900 : null;
        $statement = $db->prepare(
            'UPDATE admin_login_attempts SET failed_attempts = ?, window_started_at = ?,
            locked_until = ? WHERE email_key = ?'
        );
        $statement->bind_param('iiis', $failed, $window, $lockedUntil, $emailKey);
        $statement->execute();
        $db->commit();
        $transactionActive = false;
        if ($lockedUntil !== null) {
            access_respond(429, 'Masyadong maraming nabigong pagtatangka. Naka-lock ang login nang 15 minuto.');
        }
        access_respond(401, 'Hindi tama ang email o password.');
    }

    $admin = access_current_admin($db);
    if ($action === 'me') {
        if (!$admin) {
            access_respond(401, 'Kailangan munang mag-admin login.');
        }
        access_respond(200, 'Active admin session.', [
            'admin' => $admin,
            'csrf' => $_SESSION['csrf_token'] ?? '',
        ]);
    }
    if (!$admin) {
        access_respond(401, 'Kailangan munang mag-admin login.');
    }

    $moduleActions = [
        'dashboard' => ['dashboard', false],
        'reports' => ['reports-analytics', false],
        'financial-reports' => ['financial-reports', false],
        'clients-list' => ['financial-reports', false],
        'payments-list' => ['financial-reports', false],
        'payment-create' => ['financial-reports', true],
        'payment-status' => ['financial-reports', true],
        'pet-owners-list' => ['pet-owner-management', false],
        'pet-owner-update' => ['pet-owner-management', true],
        'pet-owner-history' => ['pet-owner-management', false],
        'users-list' => ['user-management', false],
        'user-update' => ['user-management', true],
        'user-status' => ['user-management', true],
        'user-reset-password' => ['user-management', true],
        'approval-history' => ['user-approval', false],
        'list' => ['user-approval', false],
        'approve' => ['user-approval', true],
        'reject' => ['user-approval', true],
        'staff-list' => ['staff-management', false],
        'staff-save' => ['staff-management', true],
        'staff-toggle' => ['staff-management', true],
        'pets-list' => ['pet-records', false],
        'pet-save' => ['pet-records', true],
        'checkins-list' => ['patient-check-in', false],
        'checkin-create' => ['patient-check-in', true],
        'checkin-update' => ['patient-check-in', true],
        'veterinarian-schedule' => ['veterinarian-schedule', false],
        'veterinarian-unavailability-list' => ['veterinarian-schedule', false],
        'veterinarian-unavailability-save' => ['veterinarian-management', true],
        'appointments-list' => ['appointment-management', false],
        'appointment-update' => ['appointment-management', true],
        'appointment-create' => ['appointment-management', true],
        'reschedule-requests-list' => ['appointment-management', false],
        'reschedule-request-review' => ['appointment-management', true],
        'reservations-list' => ['reservation-management', false],
        'reservation-update' => ['reservation-management', true],
        'reservation-create' => ['reservation-management', true],
        'veterinarians-list' => ['veterinarian-management', false],
        'veterinarian-save' => ['veterinarian-management', true],
        'services-list' => ['service-management', false],
        'service-save' => ['service-management', true],
        'service-toggle' => ['service-management', true],
        'service-proposals-list' => ['service-management', false],
        'service-proposal-submit' => ['service-management', true],
        'service-proposal-review' => ['service-management', true],
        'medical-records-list' => ['medical-records', false],
        'medical-record-save' => ['medical-records', true],
        'notifications-list' => ['notifications', false],
        'notification-send' => ['notifications', true],
        'my-profile' => ['my-profile', false],
        'my-profile-update' => ['my-profile', true],
        'my-password-change' => ['my-profile', true],
        'clinical-patients-list' => ['pet-records', false],
        'clinical-patient-update' => ['medical-records', true],
        'clinical-records-list' => ['medical-records', false],
        'clinical-triage-results-list' => ['medical-records', false],
        'clinical-triage-review' => ['medical-records', true],
        'pet-qr-lookup' => ['medical-records', false],
        'clinical-consultation-save' => ['medical-records', true],
        'clinical-diagnosis-save' => ['medical-records', true],
        'clinical-treatment-save' => ['medical-records', true],
        'vaccination-record-save' => ['medical-records', true],
        'prescription-save' => ['medical-records', true],
        'medical-certificate-save' => ['medical-records', true],
        'follow-up-save' => ['medical-records', true],
        'settings-list' => ['system-settings', false],
        'settings-save' => ['system-settings', true],
        'audit-list' => ['audit-logs', false],
        'permissions-list' => ['role-management', false],
        'permission-save' => ['role-management', true],
    ];
    if (isset($moduleActions[$action])) {
        [$moduleKey, $requiresManage] = $moduleActions[$action];
        $permissionRole = $admin['role'] === 'super_admin' ? 'admin' : $admin['role'];
        $permission = $db->prepare(
            'SELECT can_view,can_manage FROM role_permissions WHERE role_name=? AND module_key=? LIMIT 1'
        );
        $permission->bind_param('ss', $permissionRole, $moduleKey);
        $permission->execute();
        $allowed = $permission->get_result()->fetch_assoc();
        if (!$allowed || (int)$allowed['can_view'] !== 1 ||
            ($requiresManage && (int)$allowed['can_manage'] !== 1)) {
            access_respond(403, 'Wala kang pahintulot para sa module na ito.');
        }
    }

    if ($action === 'dashboard') {
        if ($admin['role'] === 'veterinarian') {
            $veterinarianId = (int)$admin['id'];
            $countStatement = $db->prepare(
                "SELECT
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND DATE(a.appointment_at)=CURDATE()) AS today_appointments,
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND a.status='pending') AS pending_appointments,
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND a.status='approved') AS approved_appointments,
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND a.status='completed') AS completed_appointments,
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND a.status='cancelled') AS cancelled_appointments,
                   (SELECT COUNT(DISTINCT a.pet_id) FROM appointments a WHERE a.veterinarian_id=vet.id
                      AND a.status NOT IN ('rejected','cancelled')) AS assigned_patients,
                   (SELECT COUNT(*) FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
                      WHERE a.veterinarian_id=vet.id AND q.queue_date=CURDATE()
                      AND q.consultation_status='waiting' AND q.checked_out_at IS NULL) AS waiting_patients,
                   (SELECT COUNT(*) FROM clinical_consultations c WHERE c.veterinarian_id=vet.id
                      AND c.status='in_progress') AS ongoing_consultations,
                   (SELECT COUNT(*) FROM clinical_consultations c WHERE c.veterinarian_id=vet.id
                      AND c.status='pending') AS pending_consultations,
                   (SELECT COUNT(*) FROM clinical_consultations c WHERE c.veterinarian_id=vet.id
                      AND c.status='completed') AS completed_consultations,
                   (SELECT COUNT(*) FROM follow_up_records f WHERE f.veterinarian_id=vet.id
                      AND f.follow_up_status='pending' AND f.follow_up_date>=CURRENT_DATE) AS follow_up_appointments,
                   (SELECT COUNT(*) FROM vaccination_records v WHERE v.veterinarian_id=vet.id
                      AND v.vaccination_status<>'cancelled' AND v.next_vaccination_date BETWEEN CURDATE()
                      AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)) AS upcoming_vaccinations,
                   (SELECT COUNT(*) FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
                      WHERE a.veterinarian_id=vet.id AND q.consultation_status='completed'
                      AND NOT EXISTS (SELECT 1 FROM clinical_consultations c WHERE c.checkin_id=q.id
                                     AND c.status='completed')) AS pending_medical_records,
                   (SELECT COUNT(*) FROM pet_triage_assessments t
                      WHERE t.classification='red' AND t.reviewed_at IS NULL) AS emergency_triage_alerts
                 FROM (SELECT ? AS id) vet"
            );
            $countStatement->bind_param('i', $veterinarianId);
            $countStatement->execute();
            $counts = $countStatement->get_result()->fetch_assoc();

            $statement = $db->prepare(
                "SELECT a.id,a.appointment_at,a.status,a.triage_level,a.service_id,c.full_name AS client_name,
                        c.phone AS client_phone,p.id AS pet_id,p.name AS pet_name,p.species,p.breed,
                        s.service_name
                 FROM appointments a JOIN clients c ON c.id=a.client_id
                 JOIN pets p ON p.id=a.pet_id LEFT JOIN services s ON s.id=a.service_id
                 WHERE a.veterinarian_id=? AND DATE(a.appointment_at)=CURDATE()
                 ORDER BY FIELD(a.triage_level,'red','yellow','green'),a.appointment_at,a.id"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $todayAppointments = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

            $statement = $db->query(
                "SELECT t.id,t.created_at,t.symptoms,t.selected_flags,t.recommendation,
                        p.name AS pet_name,p.species,c.full_name AS client_name,c.phone AS client_phone
                 FROM pet_triage_assessments t
                 JOIN pets p ON p.id=t.pet_id
                 JOIN clients c ON c.id=t.client_id
                 WHERE t.classification='red' AND t.reviewed_at IS NULL
                 ORDER BY t.created_at ASC LIMIT 50"
            );
            $emergencyTriage = $statement->fetch_all(MYSQLI_ASSOC);

            $statement = $db->prepare(
                "SELECT q.id,q.queue_number,q.consultation_status,q.checked_in_at,q.checked_out_at,a.triage_level,
                        a.id AS appointment_id,c.full_name AS client_name,p.name AS pet_name,
                        p.species,s.service_name
                 FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
                 JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
                 LEFT JOIN services s ON s.id=a.service_id
                 WHERE a.veterinarian_id=? AND q.queue_date=CURDATE()
                 ORDER BY FIELD(a.triage_level,'red','yellow','green'),q.queue_number"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $patientQueue = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

            $statement = $db->prepare(
                "SELECT f.id,f.pet_id,f.follow_up_date,f.follow_up_instructions,f.follow_up_status,
                        p.name AS pet_name,c.full_name AS owner_name
                 FROM follow_up_records f JOIN pets p ON p.id=f.pet_id
                 JOIN clients c ON c.id=p.owner_id
                 WHERE f.veterinarian_id=? AND f.follow_up_status='pending'
                   AND f.follow_up_date>=CURRENT_DATE
                 ORDER BY f.follow_up_date LIMIT 6"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $followUps = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

            $statement = $db->prepare(
                "SELECT v.id,v.pet_id,v.vaccine_name,v.next_vaccination_date,p.name AS pet_name,
                        c.full_name AS owner_name
                 FROM vaccination_records v JOIN pets p ON p.id=v.pet_id
                 JOIN clients c ON c.id=p.owner_id
                 WHERE v.veterinarian_id=? AND v.vaccination_status<>'cancelled'
                   AND v.next_vaccination_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)
                 ORDER BY v.next_vaccination_date LIMIT 6"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $upcomingVaccinations = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

            $statement = $db->prepare(
                "SELECT c.id,c.full_name AS client_name,p.name AS pet_name,
                        q.updated_at AS activity_at,CONCAT('Queue ',q.consultation_status) AS activity
                 FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
                 JOIN pets p ON p.id=a.pet_id JOIN clients c ON c.id=a.client_id
                 WHERE a.veterinarian_id=?
                 ORDER BY q.updated_at DESC LIMIT 8"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $recentActivities = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
            $statement = $db->prepare(
                "SELECT c.id,c.full_name AS client_name,p.name AS pet_name,
                        cns.updated_at AS activity_at,CONCAT('Consultation ',cns.status) AS activity
                 FROM clinical_consultations cns JOIN pets p ON p.id=cns.pet_id
                 JOIN clients c ON c.id=p.owner_id
                 WHERE cns.veterinarian_id=?
                 ORDER BY cns.updated_at DESC LIMIT 8"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $recentActivities = array_merge(
                $recentActivities,
                $statement->get_result()->fetch_all(MYSQLI_ASSOC)
            );
            usort($recentActivities, static fn(array $left, array $right): int =>
                strcmp((string)$right['activity_at'], (string)$left['activity_at'])
            );
            $recentActivities = array_slice($recentActivities, 0, 8);

            $statement = $db->prepare(
                "SELECT COALESCE(availability_schedule,'') AS availability_schedule,
                        COALESCE(specialization,'') AS specialization
                 FROM veterinarian_profiles WHERE admin_user_id=?"
            );
            $statement->bind_param('i', $veterinarianId);
            $statement->execute();
            $workSchedule = $statement->get_result()->fetch_assoc() ?: [
                'availability_schedule' => '',
                'specialization' => '',
            ];
            access_respond(200, 'Veterinarian dashboard data loaded.', [
                'counts' => $counts,
                'today_appointments' => $todayAppointments,
                'emergency_triage' => $emergencyTriage,
                'patient_queue' => $patientQueue,
                'follow_ups' => $followUps,
                'upcoming_vaccinations' => $upcomingVaccinations,
                'recent_patient_activities' => $recentActivities,
                'work_schedule' => $workSchedule,
            ]);
        }
        $counts = $db->query(
            "SELECT
              (SELECT COUNT(*) FROM clients WHERE is_active = 1) AS clients,
              (SELECT COUNT(*) FROM pets) AS pets,
              (SELECT COUNT(*) FROM admin_users WHERE role = 'veterinarian' AND is_active = 1) AS veterinarians,
              (SELECT COUNT(*) FROM admin_users WHERE role = 'staff' AND is_active = 1) AS staff,
              (SELECT COUNT(*) FROM access_requests WHERE status = 'pending') AS pending_approvals,
              (SELECT COUNT(*) FROM appointments WHERE status = 'pending') AS pending_appointments,
              (SELECT COUNT(*) FROM client_reschedule_requests WHERE status = 'pending') AS pending_reschedule_requests,
              (SELECT COUNT(*) FROM pet_triage_assessments WHERE classification='red' AND reviewed_at IS NULL) AS emergency_triage_alerts,
              (SELECT COUNT(*) FROM appointments WHERE DATE(appointment_at) = CURDATE()) AS today_appointments,
              (SELECT COUNT(*) FROM reservations WHERE DATE(reservation_at) = CURDATE()) AS today_reservations,
              (SELECT COUNT(*) FROM reservations WHERE status = 'pending') AS pending_reservations,
              (SELECT COUNT(*) FROM reservations WHERE status = 'completed') AS completed_reservations,
              (SELECT COUNT(*) FROM medical_records) AS completed_consultations,
              (SELECT COUNT(*) FROM medical_records WHERE DATE(consultation_at)=CURDATE()) AS today_consultations,
              (SELECT COUNT(*) FROM patient_checkins WHERE queue_date=CURDATE() AND checked_out_at IS NULL) AS checked_in_patients,
              (SELECT COUNT(*) FROM patient_checkins WHERE queue_date=CURDATE() AND consultation_status='waiting' AND checked_out_at IS NULL) AS waiting_patients,
              (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid') AS total_income,
              (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE(paid_at)=CURDATE()) AS today_income,
              (SELECT COUNT(*) FROM payments WHERE DATE(created_at)=CURDATE()) AS today_payment_transactions,
              (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND YEAR(paid_at)=YEAR(CURDATE()) AND MONTH(paid_at)=MONTH(CURDATE())) AS monthly_income"
        )->fetch_assoc();
        $activities = $db->query(
            'SELECT l.action, l.created_at, u.full_name, u.role
             FROM admin_audit_logs l LEFT JOIN admin_users u ON u.id = l.admin_id
             ORDER BY l.created_at DESC LIMIT 8'
        )->fetch_all(MYSQLI_ASSOC);
        $appointments = $db->query(
            "SELECT a.id, a.appointment_at, a.status, a.triage_level,c.full_name AS client_name,
                    p.name AS pet_name, u.full_name AS veterinarian_name
             FROM appointments a
             JOIN clients c ON c.id = a.client_id
             JOIN pets p ON p.id = a.pet_id
             LEFT JOIN admin_users u ON u.id = a.veterinarian_id
             WHERE DATE(a.appointment_at) = CURDATE()
             ORDER BY FIELD(a.triage_level,'red','yellow','green'),a.appointment_at LIMIT 10"
        )->fetch_all(MYSQLI_ASSOC);
        $todayReservations = $db->query(
            "SELECT r.id,r.reservation_at,r.status,c.full_name AS client_name,p.name AS pet_name,
                    s.service_name
             FROM reservations r JOIN clients c ON c.id=r.client_id JOIN pets p ON p.id=r.pet_id
             JOIN services s ON s.id=r.service_id
             WHERE DATE(r.reservation_at)=CURDATE() ORDER BY r.reservation_at LIMIT 10"
        )->fetch_all(MYSQLI_ASSOC);
        $upcomingAppointments = $db->query(
            "            SELECT a.id,a.appointment_at,a.status,a.triage_level,c.full_name AS client_name,p.name AS pet_name,
                    s.service_name,v.full_name AS veterinarian_name
             FROM appointments a JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE a.appointment_at>=CURRENT_TIMESTAMP AND a.status IN ('pending','approved')
             ORDER BY FIELD(a.triage_level,'red','yellow','green'),a.appointment_at LIMIT 8"
        )->fetch_all(MYSQLI_ASSOC);
        $emergencyTriage = $db->query(
            "SELECT t.id,t.created_at,t.symptoms,t.selected_flags,t.recommendation,
                    p.name AS pet_name,p.species,c.full_name AS client_name,c.phone AS client_phone
             FROM pet_triage_assessments t JOIN pets p ON p.id=t.pet_id
             JOIN clients c ON c.id=t.client_id
             WHERE t.classification='red' AND t.reviewed_at IS NULL
             ORDER BY t.created_at ASC LIMIT 50"
        )->fetch_all(MYSQLI_ASSOC);
        $patientQueue = $db->query(
            "SELECT q.queue_number,q.consultation_status,q.checked_in_at,
                    a.id AS appointment_id,a.appointment_at,c.full_name AS client_name,
                    p.name AS pet_name,s.service_name,v.full_name AS veterinarian_name
             FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
             JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE q.queue_date=CURDATE() AND q.checked_out_at IS NULL
             ORDER BY q.queue_number"
        )->fetch_all(MYSQLI_ASSOC);
        $monthlyPerformance = $db->query(
            "SELECT period, SUM(clients) AS clients, SUM(appointments) AS appointments,
                    SUM(consultations) AS consultations, SUM(income) AS income
             FROM (
               SELECT DATE_FORMAT(created_at,'%Y-%m') AS period,COUNT(*) AS clients,0 AS appointments,0 AS consultations,0 AS income
               FROM clients WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY period
               UNION ALL
               SELECT DATE_FORMAT(appointment_at,'%Y-%m') AS period,0,COUNT(*),0,0
               FROM appointments WHERE appointment_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY period
               UNION ALL
               SELECT DATE_FORMAT(consultation_at,'%Y-%m') AS period,0,0,COUNT(*),0
               FROM medical_records WHERE consultation_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY period
               UNION ALL
               SELECT DATE_FORMAT(paid_at,'%Y-%m') AS period,0,0,0,SUM(amount)
               FROM payments WHERE status='paid' AND paid_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY period
             ) performance GROUP BY period ORDER BY period"
        )->fetch_all(MYSQLI_ASSOC);
        access_respond(200, 'Dashboard data loaded.', [
            'counts' => $counts,
            'activities' => $activities,
            'appointments' => $appointments,
            'today_reservations' => $todayReservations,
            'upcoming_appointments' => $upcomingAppointments,
            'emergency_triage' => $emergencyTriage,
            'patient_queue' => $patientQueue,
            'monthly_performance' => $monthlyPerformance,
        ]);
    }

    if ($action === 'reports') {
        $clientMonths = $db->query(
            "SELECT DATE_FORMAT(created_at,'%Y-%m') AS period, COUNT(*) AS total
             FROM clients WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY period ORDER BY period"
        )->fetch_all(MYSQLI_ASSOC);
        $petMonths = $db->query(
            "SELECT DATE_FORMAT(created_at,'%Y-%m') AS period, COUNT(*) AS total
             FROM pets WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY period ORDER BY period"
        )->fetch_all(MYSQLI_ASSOC);
        $appointments = $db->query(
            'SELECT status, COUNT(*) AS total FROM appointments GROUP BY status ORDER BY status'
        )->fetch_all(MYSQLI_ASSOC);
        $reservations = $db->query(
            'SELECT status, COUNT(*) AS total FROM reservations GROUP BY status ORDER BY status'
        )->fetch_all(MYSQLI_ASSOC);
        $consultations = $db->query(
            "SELECT DATE_FORMAT(consultation_at,'%Y-%m') AS period, COUNT(*) AS total
             FROM medical_records WHERE consultation_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY period ORDER BY period"
        )->fetch_all(MYSQLI_ASSOC);
        $dailyAppointments = $db->query(
            "SELECT a.id,a.appointment_at,a.status,c.full_name AS client_name,p.name AS pet_name,
                    s.service_name,v.full_name AS veterinarian_name
             FROM appointments a JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE DATE(a.appointment_at)=CURDATE() ORDER BY a.appointment_at"
        )->fetch_all(MYSQLI_ASSOC);
        $weeklyAppointments = $db->query(
            "SELECT DATE(a.appointment_at) AS period,a.status,COUNT(*) AS total
             FROM appointments a
             WHERE YEARWEEK(a.appointment_at,1)=YEARWEEK(CURDATE(),1)
             GROUP BY DATE(a.appointment_at),a.status ORDER BY period,a.status"
        )->fetch_all(MYSQLI_ASSOC);
        $dailyReservations = $db->query(
            "SELECT r.id,r.reservation_at,r.status,c.full_name AS client_name,p.name AS pet_name,s.service_name
             FROM reservations r JOIN clients c ON c.id=r.client_id JOIN pets p ON p.id=r.pet_id
             JOIN services s ON s.id=r.service_id
             WHERE DATE(r.reservation_at)=CURDATE() ORDER BY r.reservation_at"
        )->fetch_all(MYSQLI_ASSOC);
        $checkinReports = $db->query(
            "SELECT q.queue_number,q.consultation_status,q.checked_in_at,q.checked_out_at,
                    a.id AS appointment_id,c.full_name AS client_name,p.name AS pet_name
             FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
             JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
             WHERE q.queue_date>=DATE_SUB(CURDATE(),INTERVAL 6 DAY)
             ORDER BY q.queue_date DESC,q.queue_number"
        )->fetch_all(MYSQLI_ASSOC);
        $paymentReports = $db->query(
            "SELECT DATE(created_at) AS period,payment_method,status,COUNT(*) AS transactions,
                    SUM(amount) AS total_amount
             FROM payments WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 6 DAY)
             GROUP BY DATE(created_at),payment_method,status ORDER BY period DESC,payment_method"
        )->fetch_all(MYSQLI_ASSOC);
        $vetScheduleReports = $db->query(
            "SELECT DATE(a.appointment_at) AS period,v.full_name AS veterinarian_name,
                    COUNT(*) AS assigned_appointments
             FROM appointments a JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE YEARWEEK(a.appointment_at,1)=YEARWEEK(CURDATE(),1)
             GROUP BY DATE(a.appointment_at),v.id,v.full_name
             ORDER BY period,v.full_name"
        )->fetch_all(MYSQLI_ASSOC);
        access_respond(200, 'Reports loaded.', [
            'client_registrations' => $clientMonths,
            'pet_registrations' => $petMonths,
            'appointments' => $appointments,
            'reservations' => $reservations,
            'consultations' => $consultations,
            'daily_appointments' => $dailyAppointments,
            'weekly_appointments' => $weeklyAppointments,
            'daily_reservations' => $dailyReservations,
            'checkins' => $checkinReports,
            'payments' => $paymentReports,
            'veterinarian_schedule' => $vetScheduleReports,
        ]);
    }

    if ($action === 'financial-reports') {
        $summary = $db->query(
            "SELECT
              COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) AS total_income,
              COALESCE(SUM(CASE WHEN status='paid' AND DATE(paid_at)=CURDATE() THEN amount ELSE 0 END),0) AS daily_income,
              COALESCE(SUM(CASE WHEN status='paid' AND YEARWEEK(paid_at,1)=YEARWEEK(CURDATE(),1) THEN amount ELSE 0 END),0) AS weekly_income,
              COALESCE(SUM(CASE WHEN status='paid' AND YEAR(paid_at)=YEAR(CURDATE()) AND MONTH(paid_at)=MONTH(CURDATE()) THEN amount ELSE 0 END),0) AS monthly_income,
              COALESCE(SUM(CASE WHEN status='paid' AND YEAR(paid_at)=YEAR(CURDATE()) THEN amount ELSE 0 END),0) AS annual_income,
              SUM(status='paid') AS paid_transactions,
              SUM(status='unpaid') AS unpaid_transactions
             FROM payments"
        )->fetch_assoc();
        $methods = $db->query(
            "SELECT payment_method,COUNT(*) AS transactions,
                    COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) AS income
             FROM payments GROUP BY payment_method ORDER BY income DESC"
        )->fetch_all(MYSQLI_ASSOC);
        $serviceRevenue = $db->query(
            "SELECT COALESCE(s.service_name,'Other / unlinked') AS service_name,
                    COUNT(p.id) AS transactions,SUM(p.amount) AS income
             FROM payments p
             LEFT JOIN appointments a ON a.id=p.appointment_id
             LEFT JOIN reservations r ON r.id=p.reservation_id
             LEFT JOIN services s ON s.id=COALESCE(p.service_id,a.service_id,r.service_id)
             WHERE p.status='paid' GROUP BY s.id,s.service_name ORDER BY income DESC"
        )->fetch_all(MYSQLI_ASSOC);
        $history = $db->query(
            "SELECT p.id,p.amount,p.service_price,p.additional_charges,p.payment_method,p.status,
                    p.paid_at,p.created_at,c.full_name AS client_name,pet.name AS pet_name,
                    s.service_name,a.id AS appointment_id,r.id AS reservation_id
             FROM payments p JOIN clients c ON c.id=p.client_id
             LEFT JOIN pets pet ON pet.id=p.pet_id
             LEFT JOIN services s ON s.id=p.service_id
             LEFT JOIN appointments a ON a.id=p.appointment_id
             LEFT JOIN reservations r ON r.id=p.reservation_id
             ORDER BY p.created_at DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        access_respond(200, 'Financial reports loaded.', [
            'summary' => $summary,
            'methods' => $methods,
            'service_revenue' => $serviceRevenue,
            'payments' => $history,
        ]);
    }

    if ($action === 'payments-list') {
        $result = $db->query(
            "SELECT p.id,p.client_id,p.pet_id,p.service_id,p.appointment_id,p.reservation_id,
                    p.service_price,p.additional_charges,p.amount,p.payment_method,p.reference_number,p.status,
                    p.paid_at,p.created_at,c.full_name AS client_name,pet.name AS pet_name,
                    s.service_name
             FROM payments p JOIN clients c ON c.id=p.client_id
             LEFT JOIN pets pet ON pet.id=p.pet_id LEFT JOIN services s ON s.id=p.service_id
             ORDER BY p.created_at DESC LIMIT 500"
        );
        access_respond(200, 'Payments loaded.', ['payments' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'clients-list') {
        $result = $db->query(
            'SELECT id,full_name,email FROM clients WHERE is_active=1 ORDER BY full_name'
        );
        access_respond(200, 'Clients loaded.', ['clients' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'payment-create') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff o Admin lang ang maaaring magtala ng payment.');
        }
        $clientId = filter_var($input['client_id'] ?? null, FILTER_VALIDATE_INT);
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $appointmentId = filter_var($input['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $reservationId = filter_var($input['reservation_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $additionalCharges = filter_var($input['additional_charges'] ?? 0, FILTER_VALIDATE_FLOAT);
        $method = (string)($input['payment_method'] ?? '');
        $referenceNumber = trim((string)($input['reference_number'] ?? ''));
        $status = (string)($input['status'] ?? '');
        if (!$clientId || $additionalCharges === false || $additionalCharges < 0 ||
            strlen($referenceNumber) > 120 ||
            !in_array($method,['cash','gcash','bank_transfer','card','other'],true) ||
            !in_array($status,['paid','unpaid'],true) ||
            ($appointmentId !== null && $reservationId !== null)) {
            access_respond(422, 'Suriin ang client, pet, service, charges, payment method, at linked appointment o reservation.');
        }
        if ($appointmentId !== null) {
            $check = $db->prepare(
                "SELECT client_id,pet_id,service_id,status FROM appointments WHERE id=?"
            );
            $check->bind_param('i', $appointmentId);
            $check->execute();
            $booking = $check->get_result()->fetch_assoc();
            if (!$booking || (int)$booking['client_id'] !== $clientId ||
                !in_array($booking['status'],['approved','completed'],true)) {
                access_respond(422, 'Hindi tumutugma ang appointment sa napiling client.');
            }
            if ($petId !== null && $petId !== (int)$booking['pet_id']) {
                access_respond(422, 'Hindi tumutugma ang pet sa napiling appointment.');
            }
            if ($serviceId !== null && $booking['service_id'] !== null && $serviceId !== (int)$booking['service_id']) {
                access_respond(422, 'Hindi tumutugma ang service sa napiling appointment.');
            }
            $petId = (int)$booking['pet_id'];
            $serviceId = $serviceId ?: (filter_var($booking['service_id'],FILTER_VALIDATE_INT) ?: null);
        }
        if ($reservationId !== null) {
            $check = $db->prepare(
                "SELECT client_id,pet_id,service_id,status FROM reservations WHERE id=?"
            );
            $check->bind_param('i', $reservationId);
            $check->execute();
            $booking = $check->get_result()->fetch_assoc();
            if (!$booking || (int)$booking['client_id'] !== $clientId ||
                !in_array($booking['status'],['approved','completed'],true)) {
                access_respond(422, 'Hindi tumutugma ang reservation sa napiling client.');
            }
            if ($petId !== null && $petId !== (int)$booking['pet_id']) {
                access_respond(422, 'Hindi tumutugma ang pet sa napiling reservation.');
            }
            if ($serviceId !== null && $serviceId !== (int)$booking['service_id']) {
                access_respond(422, 'Hindi tumutugma ang service sa napiling reservation.');
            }
            $petId = (int)$booking['pet_id'];
            $serviceId = (int)$booking['service_id'];
        }
        if (!$petId || !$serviceId) {
            access_respond(422, 'Kailangan ang pet at service para maitakda ang payment.');
        }
        $petCheck = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $petCheck->bind_param('ii', $petId, $clientId);
        $petCheck->execute();
        if (!$petCheck->get_result()->fetch_assoc()) {
            access_respond(422, 'Hindi pag-aari ng napiling client ang pet na ito.');
        }
        $serviceCheck = $db->prepare('SELECT price FROM services WHERE id=?');
        $serviceCheck->bind_param('i', $serviceId);
        $serviceCheck->execute();
        $service = $serviceCheck->get_result()->fetch_assoc();
        if (!$service) {
            access_respond(422, 'Hindi matagpuan ang napiling service.');
        }
        $servicePrice = (float)$service['price'];
        $amount = round($servicePrice + (float)$additionalCharges, 2);
        if ($amount <= 0) {
            access_respond(422, 'Dapat mas mataas sa zero ang total amount.');
        }
        $statement = $db->prepare(
            "INSERT INTO payments
             (client_id,appointment_id,reservation_id,pet_id,service_id,service_price,additional_charges,
              amount,payment_method,reference_number,status,paid_at,created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,IF(?='paid',NOW(),NULL),?)"
        );
        $statement->bind_param(
            'iiiiidddssssi',
            $clientId,$appointmentId,$reservationId,$petId,$serviceId,$servicePrice,
            $additionalCharges,$amount,$method,$referenceNumber,$status,$status,$admin['id']
        );
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'payment_recorded');
        $paymentId = (int)$db->insert_id;
        $noticeTitle = 'Payment recorded';
        $noticeMessage = "Payment #{$paymentId} has been recorded.";
        $notice = $db->prepare(
            "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
             VALUES ('client',?,?,?,?)"
        );
        $notice->bind_param('issi', $clientId, $noticeTitle, $noticeMessage, $admin['id']);
        $notice->execute();
        access_respond(201, 'Payment record saved.', ['payment_id' => $paymentId, 'amount' => $amount]);
    }

    if ($action === 'payment-status') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff o Admin lang ang maaaring magbago ng payment status.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['status'] ?? '');
        if (!$id || !in_array($status,['paid','unpaid'],true)) {
            access_respond(422, 'Hindi valid ang payment status.');
        }
        $statement = $db->prepare(
            "UPDATE payments SET status=?,paid_at=IF(?='paid',COALESCE(paid_at,NOW()),NULL) WHERE id=?"
        );
        $statement->bind_param('ssi', $status, $status, $id);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'payment_status_' . $status);
        access_respond(200, 'Payment status updated.');
    }

    if ($action === 'staff-list') {
        $result = $db->query(
            "SELECT u.id,u.full_name,u.email,u.is_active,u.created_at,
                    COALESCE(p.employee_code,'') AS employee_code,
                    COALESCE(p.position,'') AS position,
                    COALESCE(p.department,'') AS department,
                    COALESCE(p.contact_number,'') AS contact_number,
                    COALESCE(p.responsibilities,'') AS responsibilities,
                    COALESCE(p.work_schedule,'') AS work_schedule,
                    COALESCE(p.attendance_summary,'') AS attendance_summary,
                    (SELECT COUNT(*) FROM admin_audit_logs l
                     WHERE l.admin_id=u.id AND l.created_at>=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 30 DAY)) AS audited_actions_30d
             FROM admin_users u LEFT JOIN staff_profiles p ON p.admin_user_id=u.id
             WHERE u.role='staff' ORDER BY u.full_name"
        );
        access_respond(200, 'Staff profiles loaded.', ['staff' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'staff-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-update ng staff profile.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $employeeCode = trim((string)($input['employee_code'] ?? ''));
        $position = trim((string)($input['position'] ?? ''));
        $department = trim((string)($input['department'] ?? ''));
        $contact = trim((string)($input['contact_number'] ?? ''));
        $responsibilities = trim((string)($input['responsibilities'] ?? ''));
        $schedule = trim((string)($input['work_schedule'] ?? ''));
        $attendance = trim((string)($input['attendance_summary'] ?? ''));
        if (!$id || $employeeCode === '' || strlen($employeeCode) > 40 ||
            strlen($position) > 120 || strlen($department) > 120 || strlen($contact) > 40 ||
            strlen($responsibilities) > 1000 || strlen($schedule) > 500 || strlen($attendance) > 500) {
            access_respond(422, 'Suriin ang employee code at staff profile details.');
        }
        $check = $db->prepare("SELECT id FROM admin_users WHERE id=? AND role='staff'");
        $check->bind_param('i', $id);
        $check->execute();
        if (!$check->get_result()->fetch_assoc()) {
            access_respond(404, 'Hindi matagpuan ang staff account.');
        }
        $statement = $db->prepare(
            'INSERT INTO staff_profiles
             (admin_user_id,employee_code,position,department,contact_number,responsibilities,work_schedule,attendance_summary)
             VALUES (?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE employee_code=VALUES(employee_code),position=VALUES(position),
               department=VALUES(department),contact_number=VALUES(contact_number),
               responsibilities=VALUES(responsibilities),work_schedule=VALUES(work_schedule),
               attendance_summary=VALUES(attendance_summary)'
        );
        $statement->bind_param('isssssss', $id, $employeeCode, $position, $department, $contact, $responsibilities, $schedule, $attendance);
        $statement->execute();
        access_audit(
            $db,
            (int)$admin['id'],
            $admin['role'] === 'veterinarian' ? 'veterinarian_profile_updated' : 'staff_profile_updated'
        );
        access_respond(200, 'Na-save ang staff profile.');
    }

    if ($action === 'staff-toggle') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbago ng staff account status.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $active = filter_var($input['is_active'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !in_array($active, [0,1], true) || $id === (int)$admin['id']) {
            access_respond(422, 'Hindi valid ang staff account status.');
        }
        $statement = $db->prepare("UPDATE admin_users SET is_active=? WHERE id=? AND role='staff'");
        $statement->bind_param('ii', $active, $id);
        $statement->execute();
        if ($statement->affected_rows !== 1) {
            access_respond(404, 'Hindi matagpuan ang staff account o wala nang pagbabago.');
        }
        access_audit($db, (int)$admin['id'], $active ? 'staff_activated' : 'staff_deactivated');
        access_respond(200, $active ? 'Na-activate ang staff account.' : 'Na-deactivate ang staff account.');
    }

    if ($action === 'my-profile') {
        if (!in_array($admin['role'], ['staff','veterinarian'], true)) {
            access_respond(403, 'Hindi ka maaaring magbukas ng personal profile page na ito.');
        }
        $profileSql = $admin['role'] === 'veterinarian'
            ? "SELECT u.id,u.full_name,u.email,u.is_active,u.created_at,
                      COALESCE(p.license_number,CONCAT('VET-',u.id)) AS employee_code,
                      COALESCE(p.clinic_position,'Veterinarian') AS position,
                      COALESCE(p.contact_number,'') AS contact_number,
                      COALESCE(p.profile_picture,'') AS profile_picture,
                      COALESCE(p.license_number,'') AS license_number,
                      COALESCE(p.specialization,'') AS specialization
               FROM admin_users u LEFT JOIN veterinarian_profiles p ON p.admin_user_id=u.id
               WHERE u.id=? AND u.role='veterinarian'"
            : "SELECT u.id,u.full_name,u.email,u.is_active,u.created_at,
                      COALESCE(p.employee_code,CONCAT('STAFF-',u.id)) AS employee_code,
                      COALESCE(p.position,'') AS position,COALESCE(p.contact_number,'') AS contact_number,
                      COALESCE(p.address,'') AS address,COALESCE(p.profile_picture,'') AS profile_picture,
                      '' AS license_number,'' AS specialization
               FROM admin_users u LEFT JOIN staff_profiles p ON p.admin_user_id=u.id
               WHERE u.id=? AND u.role='staff'";
        $statement = $db->prepare($profileSql);
        $statement->bind_param('i', $admin['id']);
        $statement->execute();
        $profile = $statement->get_result()->fetch_assoc();
        if (!$profile) {
            access_respond(404, 'Hindi matagpuan ang personal profile.');
        }
        access_respond(
            200,
            $admin['role'] === 'veterinarian' ? 'Veterinarian profile loaded.' : 'Staff profile loaded.',
            ['profile' => $profile]
        );
    }

    if ($action === 'my-profile-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['staff','veterinarian'], true)) {
            access_respond(403, 'Hindi ka maaaring mag-update ng personal profile dito.');
        }
        $name = trim((string)($input['full_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['contact_number'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $picture = trim((string)($input['profile_picture'] ?? ''));
        $licenseNumber = trim((string)($input['license_number'] ?? ''));
        if ($name === '' || strlen($name) > 120 || filter_var($email,FILTER_VALIDATE_EMAIL) === false ||
            strlen($phone) > 40 || strlen($address) > 250 || strlen($picture) > 500 ||
            strlen($licenseNumber) > 80) {
            access_respond(422, 'Suriin ang pangalan, email, contact number, address, at profile picture URL.');
        }
        if ($picture !== '') {
            $scheme = strtolower((string)parse_url($picture, PHP_URL_SCHEME));
            if (filter_var($picture,FILTER_VALIDATE_URL) === false || !in_array($scheme,['http','https'],true)) {
                access_respond(422, 'Profile picture ay dapat valid na HTTP o HTTPS image URL.');
            }
        }
        $db->begin_transaction();
        $transactionActive = true;
        $role = $admin['role'];
        $statement = $db->prepare('UPDATE admin_users SET full_name=?,email=? WHERE id=? AND role=?');
        $statement->bind_param('ssis', $name, $email, $admin['id'], $role);
        $statement->execute();
        if ($admin['role'] === 'veterinarian') {
            $profile = $db->prepare(
                "INSERT INTO veterinarian_profiles
                   (admin_user_id,license_number,contact_number,profile_picture,clinic_position)
                 VALUES (?,?, ?,?,'Veterinarian')
                 ON DUPLICATE KEY UPDATE license_number=VALUES(license_number),
                   contact_number=VALUES(contact_number),profile_picture=VALUES(profile_picture)"
            );
            $profile->bind_param('isss', $admin['id'], $licenseNumber, $phone, $picture);
            $profile->execute();
            access_audit($db, (int)$admin['id'], 'veterinarian_profile_updated');
            $db->commit();
            $transactionActive = false;
            access_respond(200, 'Na-update ang profile information.', [
                'full_name' => $name,
                'email' => $email,
            ]);
        }
        $profileCheck = $db->prepare('SELECT admin_user_id FROM staff_profiles WHERE admin_user_id=?');
        $profileCheck->bind_param('i', $admin['id']);
        $profileCheck->execute();
        if ($profileCheck->get_result()->fetch_assoc()) {
            $profile = $db->prepare(
                'UPDATE staff_profiles SET contact_number=?,address=?,profile_picture=? WHERE admin_user_id=?'
            );
            $profile->bind_param('sssi', $phone, $address, $picture, $admin['id']);
        } else {
            $employeeCode = 'STAFF-' . $admin['id'] . '-' . bin2hex(random_bytes(4));
            $profile = $db->prepare(
                'INSERT INTO staff_profiles (admin_user_id,employee_code,contact_number,address,profile_picture)
                 VALUES (?,?,?,?,?)'
            );
            $profile->bind_param('issss', $admin['id'], $employeeCode, $phone, $address, $picture);
        }
        $profile->execute();
        access_audit($db, (int)$admin['id'], 'staff_profile_updated');
        $db->commit();
        $transactionActive = false;
        access_respond(200, 'Na-update ang profile information.', [
            'full_name' => $name,
            'email' => $email,
        ]);
    }

    if ($action === 'my-password-change') {
        access_check_csrf();
        if (!in_array($admin['role'], ['staff','veterinarian'], true)) {
            access_respond(403, 'Hindi ka maaaring magpalit ng password dito.');
        }
        $currentPassword = (string)($input['current_password'] ?? '');
        $newPassword = (string)($input['new_password'] ?? '');
        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            access_respond(422, 'Ang bagong password ay dapat may 8 hanggang 72 character.');
        }
        $statement = $db->prepare("SELECT password_hash FROM admin_users WHERE id=? AND role IN ('staff','veterinarian')");
        $statement->bind_param('i', $admin['id']);
        $statement->execute();
        $account = $statement->get_result()->fetch_assoc();
        if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
            access_respond(403, 'Hindi tama ang kasalukuyang password.');
        }
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $statement = $db->prepare('UPDATE admin_users SET password_hash=? WHERE id=?');
        $statement->bind_param('si', $passwordHash, $admin['id']);
        $statement->execute();
        access_audit(
            $db,
            (int)$admin['id'],
            $admin['role'] === 'veterinarian' ? 'veterinarian_password_changed' : 'staff_password_changed'
        );
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        access_respond(200, 'Na-update ang password.', ['csrf' => $_SESSION['csrf_token']]);
    }

    if ($action === 'pet-owners-list') {
        $result = $db->query(
            "SELECT c.id,c.full_name,c.phone,c.email,c.address,c.created_at,
                    COUNT(DISTINCT p.id) AS registered_pets
             FROM clients c LEFT JOIN pets p ON p.owner_id=c.id
             WHERE c.is_active=1
             GROUP BY c.id,c.full_name,c.phone,c.email,c.address,c.created_at
             ORDER BY c.full_name"
        );
        access_respond(200, 'Pet owners loaded.', ['clients' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'pet-owner-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff o Admin lang ang maaaring mag-edit ng basic client information.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string)($input['full_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $address = trim((string)($input['address'] ?? ''));
        if (!$id || $name === '' || strlen($name) > 120 || strlen($phone) > 40 ||
            strlen($address) > 250 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            access_respond(422, 'Suriin ang pangalan, contact number, email, at address.');
        }
        $check = $db->prepare('SELECT id FROM clients WHERE id=? AND is_active=1');
        $check->bind_param('i', $id);
        $check->execute();
        if (!$check->get_result()->fetch_assoc()) {
            access_respond(404, 'Hindi matagpuan ang client account.');
        }
        $statement = $db->prepare(
            'UPDATE clients SET full_name=?,phone=?,email=?,address=? WHERE id=? AND is_active=1'
        );
        $statement->bind_param('ssssi', $name, $phone, $email, $address, $id);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'client_profile_updated');
        access_respond(200, 'Na-update ang pet owner information.');
    }

    if ($action === 'pet-owner-history') {
        $clientId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$clientId) {
            access_respond(422, 'Hindi valid ang client ID.');
        }
        $statement = $db->prepare(
            "SELECT a.id,a.appointment_at,a.status,p.name AS pet_name,s.service_name,
                    v.full_name AS veterinarian_name
             FROM appointments a JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id
             LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE a.client_id=? ORDER BY a.appointment_at DESC LIMIT 100"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        $appointments = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement = $db->prepare(
            "SELECT r.id,r.reservation_at,r.status,p.name AS pet_name,s.service_name
             FROM reservations r JOIN pets p ON p.id=r.pet_id
             JOIN services s ON s.id=r.service_id
             WHERE r.client_id=? ORDER BY r.reservation_at DESC LIMIT 100"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        access_respond(200, 'Client history loaded.', [
            'appointments' => $appointments,
            'reservations' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'users-list') {
        $users = $db->query(
            "SELECT id, full_name, email, '' AS phone, role, is_active, 'staff' AS user_type, created_at
             FROM admin_users
             UNION ALL
             SELECT id, full_name, email, phone, 'client' AS role, is_active, 'client' AS user_type, created_at
             FROM clients
             ORDER BY created_at DESC"
        )->fetch_all(MYSQLI_ASSOC);
        access_respond(200, 'Users loaded.', ['users' => $users]);
    }

    if ($action === 'user-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-edit ng user accounts.');
        }
        $userType = (string)($input['user_type'] ?? '');
        $userId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string)($input['full_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $role = (string)($input['role'] ?? '');
        if (!$userId || $userId < 1 || $name === '' || strlen($name) > 120 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            access_respond(422, 'Suriin ang pangalan at email address.');
        }
        if ($userType === 'client') {
            $statement = $db->prepare('UPDATE clients SET full_name=?, email=?, phone=? WHERE id=?');
            $statement->bind_param('sssi', $name, $email, $phone, $userId);
        } elseif ($userType === 'staff') {
            if (!in_array($role, ['admin', 'staff', 'veterinarian'], true)) {
                access_respond(422, 'Hindi valid ang account role.');
            }
            if ($userId === (int)$admin['id'] && $role !== $admin['role']) {
                access_respond(409, 'Hindi maaaring baguhin ang sariling role habang naka-login.');
            }
            $statement = $db->prepare('UPDATE admin_users SET full_name=?, email=?, role=? WHERE id=?');
            $statement->bind_param('sssi', $name, $email, $role, $userId);
        } else {
            access_respond(422, 'Hindi valid ang user type.');
        }
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = 'user_updated';
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        access_respond(200, 'Na-update ang user account.');
    }

    if ($action === 'user-status') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbago ng account status.');
        }
        $userType = (string)($input['user_type'] ?? '');
        $userId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $active = filter_var($input['is_active'] ?? null, FILTER_VALIDATE_INT);
        if (!$userId || !in_array($active, [0, 1], true)) {
            access_respond(422, 'Hindi valid ang account status.');
        }
        if ($userType === 'client') {
            $statement = $db->prepare('UPDATE clients SET is_active=? WHERE id=?');
        } elseif ($userType === 'staff') {
            if ($userId === (int)$admin['id'] && $active === 0) {
                access_respond(409, 'Hindi maaaring i-deactivate ang kasalukuyang naka-login na account.');
            }
            $statement = $db->prepare('UPDATE admin_users SET is_active=? WHERE id=?');
        } else {
            access_respond(422, 'Hindi valid ang user type.');
        }
        $statement->bind_param('ii', $active, $userId);
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = $active ? 'user_activated' : 'user_deactivated';
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        access_respond(200, $active ? 'Na-activate ang account.' : 'Na-deactivate ang account.');
    }

    if ($action === 'user-reset-password') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-reset ng password.');
        }
        $userType = (string)($input['user_type'] ?? '');
        $userId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $password = (string)($input['password'] ?? '');
        if (!$userId || strlen($password) < 8 || strlen($password) > 72) {
            access_respond(422, 'Ang bagong password ay dapat may 8 hanggang 72 character.');
        }
        $table = $userType === 'client' ? 'clients' : ($userType === 'staff' ? 'admin_users' : '');
        if ($table === '') {
            access_respond(422, 'Hindi valid ang user type.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $db->prepare("UPDATE {$table} SET password_hash=? WHERE id=?");
        $statement->bind_param('si', $hash, $userId);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'password_reset');
        access_respond(200, 'Na-reset ang password.');
    }

    if ($action === 'approval-history') {
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring tumingin ng approval history.');
        }
        $result = $db->query(
            "SELECT r.id, r.account_type, r.full_name, r.email, r.status, r.created_at,
                    r.review_note, r.reviewed_at, reviewer.full_name AS reviewed_by_name
             FROM access_requests r LEFT JOIN admin_users reviewer ON reviewer.id = r.reviewed_by
             WHERE r.status IN ('approved','rejected') ORDER BY r.reviewed_at DESC LIMIT 200"
        );
        access_respond(200, 'Approval history loaded.', ['requests' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'pets-list') {
        $result = $db->query(
            'SELECT p.id,p.name,p.species,p.breed,p.age_years,p.sex,p.birthday,p.weight_kg,p.color,p.created_at,
                    c.id AS owner_id, c.full_name AS owner_name, c.email AS owner_email,
                    (SELECT COUNT(*) FROM medical_records m WHERE m.pet_id=p.id) AS medical_record_count,
                    (SELECT COUNT(*) FROM medical_records m WHERE m.pet_id=p.id AND m.vaccination_history<>\'\') AS vaccination_record_count
             FROM pets p JOIN clients c ON c.id = p.owner_id ORDER BY p.created_at DESC'
        );
        access_respond(200, 'Pet records loaded.', ['pets' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'pet-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring mag-edit ng pet profiles.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $ownerId = filter_var($input['owner_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string)($input['name'] ?? ''));
        $species = trim((string)($input['species'] ?? ''));
        $breed = trim((string)($input['breed'] ?? ''));
        $age = trim((string)($input['age_years'] ?? ''));
        $sex = (string)($input['sex'] ?? 'unknown');
        $birthday = trim((string)($input['birthday'] ?? ''));
        $color = trim((string)($input['color'] ?? ''));
        $weight = trim((string)($input['weight_kg'] ?? ''));
        if (!$ownerId || $name === '' || $species === '' || strlen($color) > 80 ||
            !in_array($sex, ['male', 'female', 'unknown'], true)) {
            access_respond(422, 'Ilagay ang may-ari, pangalan, uri, at kasarian ng alagang hayop.');
        }
        $ageValue = $age === '' ? null : (float)$age;
        if ($ageValue !== null && ($ageValue < 0 || $ageValue > 99)) {
            access_respond(422, 'Hindi valid ang edad.');
        }
        $birthdayValue = null;
        if ($birthday !== '') {
            $dateParts = explode('-', $birthday);
            if (count($dateParts) !== 3 || !checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0])) {
                access_respond(422, 'Hindi valid ang birthday.');
            }
            $birthdayValue = $birthday;
        }
        $weightValue = $weight === '' ? null : filter_var($weight, FILTER_VALIDATE_FLOAT);
        if ($weightValue !== null && ($weightValue === false || $weightValue < 0 || $weightValue > 9999)) {
            access_respond(422, 'Hindi valid ang timbang.');
        }
        if ($id > 0) {
            $statement = $db->prepare(
                'UPDATE pets SET owner_id=?,name=?,species=?,breed=?,age_years=?,sex=?,birthday=?,weight_kg=?,color=? WHERE id=?'
            );
            $statement->bind_param('isssdssdsi', $ownerId, $name, $species, $breed, $ageValue, $sex, $birthdayValue, $weightValue, $color, $id);
        } else {
            $statement = $db->prepare(
                'INSERT INTO pets (owner_id,name,species,breed,age_years,sex,birthday,weight_kg,color)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param('isssdssds', $ownerId, $name, $species, $breed, $ageValue, $sex, $birthdayValue, $weightValue, $color);
        }
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = $id ? 'pet_updated' : 'pet_registered';
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        access_respond(200, 'Na-save ang pet profile.');
    }

    if ($action === 'appointments-list') {
        $vetFilter = $admin['role'] === 'veterinarian' ? ' WHERE a.veterinarian_id=?' : '';
        $statement = $db->prepare(
            "SELECT a.id,a.client_id,a.pet_id,a.service_id,a.appointment_at,a.status,a.triage_level,a.notes,c.full_name AS client_name,
                    c.email AS client_email,c.phone AS client_phone,p.name AS pet_name,p.species,p.breed,p.age_years,p.sex,
                    s.service_name,
                    a.veterinarian_id, v.full_name AS veterinarian_name
             FROM appointments a JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             {$vetFilter}
             ORDER BY a.appointment_at DESC LIMIT 500"
        );
        if ($admin['role'] === 'veterinarian') {
            $statement->bind_param('i', $admin['id']);
        }
        $statement->execute();
        access_respond(200, 'Appointments loaded.', ['appointments' => $statement->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'reschedule-requests-list') {
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff o Admin lang ang maaaring mag-review ng reschedule requests.');
        }
        $result = $db->query(
            "SELECT r.id,r.appointment_id,r.client_id,r.requested_at,r.reason,r.created_at,
                    c.full_name AS client_name,c.email AS client_email,p.name AS pet_name,
                    a.appointment_at AS current_appointment_at,a.status AS appointment_status,
                    a.veterinarian_id,a.service_id,s.service_name,v.full_name AS veterinarian_name
             FROM client_reschedule_requests r
             JOIN appointments a ON a.id=r.appointment_id
             JOIN clients c ON c.id=r.client_id
             JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id
             LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             WHERE r.status='pending'
             ORDER BY r.created_at ASC,r.id ASC"
        );
        access_respond(200, 'Pending reschedule requests loaded.', [
            'requests' => $result->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'reschedule-request-review') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff o Admin lang ang maaaring mag-review ng reschedule requests.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string)($input['decision'] ?? '');
        $reviewNote = trim((string)($input['review_note'] ?? ''));
        if (!$id || !in_array($decision, ['approved','rejected'], true) || strlen($reviewNote) > 500) {
            access_respond(422, 'Suriin ang request, desisyon, at review note.');
        }
        $db->begin_transaction();
        $transactionActive = true;
        try {
            if ($decision === 'approved') {
                $schedulerLock = $db->query(
                    'SELECT lock_id FROM appointment_scheduler_lock WHERE lock_id=1 FOR UPDATE'
                );
                if (!$schedulerLock->fetch_assoc()) {
                    $db->rollback();
                    $transactionActive = false;
                    access_respond(503, 'Hindi available ang scheduling service. Pakisubukan muli.');
                }
            }
            $statement = $db->prepare(
                "SELECT r.id,r.appointment_id,r.client_id,r.requested_at,a.status AS appointment_status,
                        a.veterinarian_id,a.service_id,COALESCE(s.duration_minutes,30) AS duration_minutes
                 FROM client_reschedule_requests r
                 JOIN appointments a ON a.id=r.appointment_id
                 LEFT JOIN services s ON s.id=a.service_id
                 WHERE r.id=? AND r.status='pending' FOR UPDATE"
            );
            $statement->bind_param('i', $id);
            $statement->execute();
            $request = $statement->get_result()->fetch_assoc();
            if (!$request || !in_array($request['appointment_status'], ['pending','approved'], true)) {
                $db->rollback();
                $transactionActive = false;
                access_respond(409, 'Hindi na maaaring i-review ang request na ito.');
            }
            if ($decision === 'approved') {
                $requestedAt = new DateTimeImmutable($request['requested_at']);
                if ($requestedAt <= new DateTimeImmutable()) {
                    $db->rollback();
                    $transactionActive = false;
                    access_respond(409, 'Lumipas na ang requested schedule; hindi ito maaaring aprubahan.');
                }
                if (!access_appointment_slot_available(
                    $db,
                    $request['requested_at'],
                    $request['service_id'] === null ? null : (int)$request['service_id'],
                    $request['veterinarian_id'] === null ? null : (int)$request['veterinarian_id'],
                    (int)$request['appointment_id']
                )) {
                    $db->rollback();
                    $transactionActive = false;
                    access_respond(409, 'Hindi na available ang requested schedule. Humingi ng bagong oras sa Client.');
                }
                $statement = $db->prepare('UPDATE appointments SET appointment_at=? WHERE id=?');
                $statement->bind_param('si', $request['requested_at'], $request['appointment_id']);
                $statement->execute();
            }
            $statement = $db->prepare(
                "UPDATE client_reschedule_requests
                 SET status=?,review_note=?,reviewed_by=?,reviewed_at=CURRENT_TIMESTAMP
                 WHERE id=? AND status='pending'"
            );
            $statement->bind_param('ssii', $decision, $reviewNote, $admin['id'], $id);
            $statement->execute();
            $noticeTitle = $decision === 'approved' ? 'Reschedule request approved' : 'Reschedule request declined';
            $noticeMessage = $decision === 'approved'
                ? "Your appointment #{$request['appointment_id']} was rescheduled to {$request['requested_at']}."
                : "Your request to reschedule appointment #{$request['appointment_id']} was not approved. {$reviewNote}";
            $notice = $db->prepare(
                "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
                 VALUES ('client',?,?,?,?)"
            );
            $notice->bind_param('issi', $request['client_id'], $noticeTitle, $noticeMessage, $admin['id']);
            $notice->execute();
            access_audit($db, (int)$admin['id'], 'client_reschedule_' . $decision);
            $db->commit();
            $transactionActive = false;
            access_respond(200, $decision === 'approved'
                ? 'Reschedule request approved and appointment updated.'
                : 'Reschedule request declined.');
        } catch (mysqli_sql_exception $exception) {
            if ($transactionActive) {
                $db->rollback();
                $transactionActive = false;
            }
            throw $exception;
        }
    }

    if ($action === 'checkins-list') {
        $vetFilter = $admin['role'] === 'veterinarian' ? ' AND a.veterinarian_id=?' : '';
        $sql = "SELECT q.id,q.appointment_id,q.queue_date,q.queue_number,q.checked_in_at,
                       q.consultation_status,q.checked_out_at,q.notes,a.appointment_at,a.status AS appointment_status,
                       a.veterinarian_id,a.pet_id,c.full_name AS client_name,c.phone AS client_phone,
                       p.name AS pet_name,p.species,s.service_name,v.full_name AS veterinarian_name
                FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
                JOIN clients c ON c.id=a.client_id JOIN pets p ON p.id=a.pet_id
                LEFT JOIN services s ON s.id=a.service_id LEFT JOIN admin_users v ON v.id=a.veterinarian_id
                WHERE q.queue_date>=DATE_SUB(CURDATE(),INTERVAL 6 DAY){$vetFilter}
                ORDER BY q.queue_date DESC,q.queue_number";
        $statement = $db->prepare($sql);
        if ($admin['role'] === 'veterinarian') {
            $statement->bind_param('i', $admin['id']);
        }
        $statement->execute();
        access_respond(200, 'Patient check-in history loaded.', [
            'checkins' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'checkin-create') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin','staff'], true)) {
            access_respond(403, 'Staff lang ang maaaring mag-check-in ng pasyente.');
        }
        $appointmentId = filter_var($input['appointment_id'] ?? null, FILTER_VALIDATE_INT);
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$appointmentId || strlen($notes) > 500) {
            access_respond(422, 'Hindi valid ang appointment o check-in note.');
        }
        $db->begin_transaction();
        $transactionActive = true;
        try {
            $statement = $db->prepare(
                "SELECT id,client_id,status,appointment_at FROM appointments
                 WHERE id=? AND DATE(appointment_at)=CURDATE() FOR UPDATE"
            );
            $statement->bind_param('i', $appointmentId);
            $statement->execute();
            $appointment = $statement->get_result()->fetch_assoc();
            if (!$appointment || $appointment['status'] !== 'approved') {
                $db->rollback();
                $transactionActive = false;
                access_respond(409, 'Approved na appointment ngayong araw lang ang maaaring i-check-in.');
            }
            $existing = $db->prepare('SELECT id FROM patient_checkins WHERE appointment_id=? FOR UPDATE');
            $existing->bind_param('i', $appointmentId);
            $existing->execute();
            if ($existing->get_result()->fetch_assoc()) {
                $db->rollback();
                $transactionActive = false;
                access_respond(409, 'May check-in record na para sa appointment na ito.');
            }
            $counter = $db->prepare(
                'INSERT INTO patient_queue_counters (queue_date,last_number) VALUES (CURDATE(),0)
                 ON DUPLICATE KEY UPDATE last_number=last_number'
            );
            $counter->execute();
            $counter = $db->query('SELECT last_number FROM patient_queue_counters WHERE queue_date=CURDATE() FOR UPDATE')->fetch_assoc();
            $queueNumber = (int)$counter['last_number'] + 1;
            $counterUpdate = $db->prepare('UPDATE patient_queue_counters SET last_number=? WHERE queue_date=CURDATE()');
            $counterUpdate->bind_param('i', $queueNumber);
            $counterUpdate->execute();
            $statement = $db->prepare(
                'INSERT INTO patient_checkins
                 (appointment_id,queue_date,queue_number,checked_in_by,notes)
                 VALUES (?,CURDATE(),?,?,?)'
            );
            $statement->bind_param('iiis', $appointmentId, $queueNumber, $admin['id'], $notes);
            $statement->execute();
            $checkinId = (int)$db->insert_id;
            $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id,action,request_id) VALUES (?,?,NULL)');
            $auditAction = 'patient_checked_in';
            $audit->bind_param('is', $admin['id'], $auditAction);
            $audit->execute();
            $noticeTitle = 'Pet checked in';
            $noticeMessage = sprintf('Appointment #%d is checked in. Queue number: #%03d.', $appointmentId, $queueNumber);
            $notice = $db->prepare(
                "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
                 VALUES ('client',?,?,?,?)"
            );
            $notice->bind_param('issi', $appointment['client_id'], $noticeTitle, $noticeMessage, $admin['id']);
            $notice->execute();
            $db->commit();
            $transactionActive = false;
            access_respond(201, 'Na-check-in ang pasyente at naidagdag sa queue.', [
                'checkin_id' => $checkinId,
                'queue_number' => $queueNumber,
            ]);
        } catch (mysqli_sql_exception $exception) {
            if ($transactionActive) {
                $db->rollback();
                $transactionActive = false;
            }
            throw $exception;
        }
    }

    if ($action === 'checkin-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['staff','veterinarian'], true)) {
            access_respond(403, 'Staff o ang nakatalagang Veterinarian lang ang maaaring mag-update ng patient queue.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['consultation_status'] ?? '');
        $checkedOut = filter_var($input['checked_out'] ?? 0, FILTER_VALIDATE_INT);
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$id || !in_array($status,['waiting','in_consultation','completed'],true) ||
            !in_array($checkedOut,[0,1],true) || strlen($notes) > 500 ||
            ($checkedOut === 1 && $status !== 'completed')) {
            access_respond(422, 'Suriin ang consultation status, check-out, at notes.');
        }
        $check = $db->prepare(
            'SELECT q.id FROM patient_checkins q JOIN appointments a ON a.id=q.appointment_id
             WHERE q.id=? AND (?<>\'veterinarian\' OR a.veterinarian_id=?)'
        );
        $check->bind_param('isi', $id, $admin['role'], $admin['id']);
        $check->execute();
        if (!$check->get_result()->fetch_assoc()) {
            access_respond(404, 'Hindi matagpuan ang patient queue item o wala kang access dito.');
        }
        $statement = $db->prepare(
            'UPDATE patient_checkins
             SET consultation_status=?,checked_out_by=IF(?=1,?,NULL),
                 checked_out_at=IF(?=1,CURRENT_TIMESTAMP,NULL),notes=?
             WHERE id=?'
        );
        $statement->bind_param('siiisi', $status, $checkedOut, $admin['id'], $checkedOut, $notes, $id);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'patient_queue_' . $status);
        access_respond(200, 'Na-update ang patient queue.');
    }

    if ($action === 'veterinarian-schedule') {
        $range = (string)($input['range'] ?? 'week');
        $startDate = trim((string)($input['start_date'] ?? ''));
        if (!in_array($range,['day','week'],true)) {
            access_respond(422, 'Pumili ng daily o weekly schedule.');
        }
        if ($startDate === '') {
            $startDate = (string)$db->query('SELECT CURDATE() AS today')->fetch_assoc()['today'];
        }
        $parts = explode('-', $startDate);
        if (count($parts) !== 3 || !checkdate((int)$parts[1],(int)$parts[2],(int)$parts[0])) {
            access_respond(422, 'Hindi valid ang schedule date.');
        }
        $endDate = $range === 'day' ? $startDate : date('Y-m-d', strtotime($startDate . ' +6 days'));
        $vetOnly = $admin['role'] === 'veterinarian';
        $vets = $vetOnly
            ? $db->prepare(
                "SELECT u.id,u.full_name,COALESCE(p.specialization,'') AS specialization,
                        COALESCE(p.availability_schedule,'') AS availability_schedule
                 FROM admin_users u LEFT JOIN veterinarian_profiles p ON p.admin_user_id=u.id
                 WHERE u.id=? AND u.role='veterinarian'"
            )
            : null;
        if ($vets) {
            $vets->bind_param('i', $admin['id']);
            $vets->execute();
            $veterinarians = $vets->get_result()->fetch_all(MYSQLI_ASSOC);
        } else {
            $veterinarians = $db->query(
                "SELECT u.id,u.full_name,COALESCE(p.specialization,'') AS specialization,
                        COALESCE(p.availability_schedule,'') AS availability_schedule
                 FROM admin_users u LEFT JOIN veterinarian_profiles p ON p.admin_user_id=u.id
                 WHERE u.role='veterinarian' AND u.is_active=1 ORDER BY u.full_name"
            )->fetch_all(MYSQLI_ASSOC);
        }
        $appointmentSql = "SELECT a.id,a.appointment_at,a.status,a.veterinarian_id,
                                  c.full_name AS client_name,p.name AS pet_name,s.service_name,
                                  v.full_name AS veterinarian_name
                           FROM appointments a JOIN clients c ON c.id=a.client_id
                           JOIN pets p ON p.id=a.pet_id LEFT JOIN services s ON s.id=a.service_id
                           LEFT JOIN admin_users v ON v.id=a.veterinarian_id
                           WHERE DATE(a.appointment_at) BETWEEN ? AND ?"
                         . ($vetOnly ? ' AND a.veterinarian_id=?' : '')
                         . ' ORDER BY a.appointment_at';
        $statement = $db->prepare($appointmentSql);
        if ($vetOnly) {
            $statement->bind_param('ssi', $startDate, $endDate, $admin['id']);
        } else {
            $statement->bind_param('ss', $startDate, $endDate);
        }
        $statement->execute();
        $appointments = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $unavailabilitySql = 'SELECT u.id,u.veterinarian_id,v.full_name AS veterinarian_name,
                                     u.starts_at,u.ends_at,u.reason
                              FROM veterinarian_unavailability u JOIN admin_users v ON v.id=u.veterinarian_id
                              WHERE u.starts_at<DATE_ADD(?,INTERVAL 1 DAY) AND u.ends_at>?'
                           . ($vetOnly ? ' AND u.veterinarian_id=?' : '')
                           . ' ORDER BY u.starts_at';
        $statement = $db->prepare($unavailabilitySql);
        if ($vetOnly) {
            $statement->bind_param('ssi', $endDate, $startDate, $admin['id']);
        } else {
            $statement->bind_param('ss', $endDate, $startDate);
        }
        $statement->execute();
        access_respond(200, 'Veterinarian schedule loaded.', [
            'range' => $range,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'veterinarians' => $veterinarians,
            'appointments' => $appointments,
            'unavailability' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'veterinarian-unavailability-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magtala ng unavailable schedule.');
        }
        $vetId = filter_var($input['veterinarian_id'] ?? null, FILTER_VALIDATE_INT);
        $start = trim((string)($input['starts_at'] ?? ''));
        $end = trim((string)($input['ends_at'] ?? ''));
        $reason = trim((string)($input['reason'] ?? ''));
        if (!$vetId || $start === '' || $end === '' || strtotime($end) <= strtotime($start) || strlen($reason) > 500) {
            access_respond(422, 'Suriin ang veterinarian, unavailable period, at dahilan.');
        }
        $start = str_replace('T',' ',$start);
        $end = str_replace('T',' ',$end);
        if (strlen($start) === 16) $start .= ':00';
        if (strlen($end) === 16) $end .= ':00';
        $statement = $db->prepare(
            "INSERT INTO veterinarian_unavailability (veterinarian_id,starts_at,ends_at,reason,created_by)
             SELECT id,?,?,?,? FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1"
        );
        $statement->bind_param('sssii', $start, $end, $reason, $admin['id'], $vetId);
        $statement->execute();
        if ($statement->affected_rows !== 1) {
            access_respond(404, 'Hindi matagpuan ang active veterinarian account.');
        }
        access_audit($db, (int)$admin['id'], 'veterinarian_unavailable_added');
        access_respond(201, 'Na-save ang veterinarian unavailable schedule.');
    }

    if ($action === 'appointment-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring mag-update ng appointment.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['status'] ?? '');
        $vetInput = trim((string)($input['veterinarian_id'] ?? ''));
        $vetId = $vetInput === '' ? null : filter_var($vetInput, FILTER_VALIDATE_INT);
        $date = trim((string)($input['appointment_at'] ?? ''));
        if (!$id || $vetId === false || ($vetId !== null && $vetId < 1) ||
            !in_array($status, ['pending','approved','rejected','completed','cancelled'], true)) {
            access_respond(422, 'Hindi valid ang appointment o status.');
        }
        $date = str_replace('T', ' ', $date);
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        if ($date !== '' && !access_valid_datetime($date)) {
            access_respond(422, 'Hindi valid ang appointment date at oras.');
        }
        $vetValue = $vetId;
        if ($vetValue !== null) {
            $vetCheck = $db->prepare("SELECT id FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1");
            $vetCheck->bind_param('i', $vetValue);
            $vetCheck->execute();
            if (!$vetCheck->get_result()->fetch_assoc()) {
                access_respond(422, 'Pumili ng aktibong veterinarian account.');
            }
        }
        $db->begin_transaction();
        $transactionActive = true;
        $schedulerLock = $db->query(
            'SELECT lock_id FROM appointment_scheduler_lock WHERE lock_id=1 FOR UPDATE'
        );
        if (!$schedulerLock->fetch_assoc()) {
            $db->rollback();
            $transactionActive = false;
            access_respond(503, 'Hindi available ang scheduling service. Pakisubukan muli.');
        }
        $statement = $db->prepare(
            'SELECT appointment_at,veterinarian_id,service_id FROM appointments WHERE id=? FOR UPDATE'
        );
        $statement->bind_param('i', $id);
        $statement->execute();
        $currentAppointment = $statement->get_result()->fetch_assoc();
        if (!$currentAppointment) {
            $db->rollback();
            $transactionActive = false;
            access_respond(404, 'Hindi matagpuan ang appointment.');
        }
        $dateToSave = $date !== '' ? $date : (string)$currentAppointment['appointment_at'];
        $vetChanged = ($currentAppointment['veterinarian_id'] === null) !== ($vetValue === null) ||
            (int)$currentAppointment['veterinarian_id'] !== (int)$vetValue;
        $scheduleChanged = $dateToSave !== $currentAppointment['appointment_at'] || $vetChanged;
        if ($scheduleChanged && in_array($status, ['pending','approved'], true) &&
            !access_appointment_slot_available(
                $db,
                $dateToSave,
                $currentAppointment['service_id'] === null ? null : (int)$currentAppointment['service_id'],
                $vetValue,
                (int)$id
            )) {
            $db->rollback();
            $transactionActive = false;
            access_respond(409, 'Hindi available ang bagong schedule sa clinic hours o may conflict.');
        }
        $statement = $db->prepare(
            'UPDATE appointments SET status=?,veterinarian_id=?,appointment_at=? WHERE id=?'
        );
        $statement->bind_param('sisi', $status, $vetValue, $dateToSave, $id);
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = 'appointment_' . $status;
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        $clientLookup = $db->prepare('SELECT client_id FROM appointments WHERE id=?');
        $clientLookup->bind_param('i', $id);
        $clientLookup->execute();
        $appointmentClient = $clientLookup->get_result()->fetch_assoc();
        if ($appointmentClient) {
            $noticeTitle = 'Appointment status updated';
            $noticeMessage = "Your appointment #{$id} is now {$status}.";
            $notice = $db->prepare(
                "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
                 VALUES ('client',?,?,?,?)"
            );
            $notice->bind_param('issi', $appointmentClient['client_id'], $noticeTitle, $noticeMessage, $admin['id']);
            $notice->execute();
        }
        $db->commit();
        $transactionActive = false;
        access_respond(200, 'Na-update ang appointment.');
    }

    if ($action === 'appointment-create') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring gumawa ng appointment.');
        }
        $clientId = filter_var($input['client_id'] ?? null, FILTER_VALIDATE_INT);
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $vetInput = trim((string)($input['veterinarian_id'] ?? ''));
        $vetId = $vetInput === '' ? null : filter_var($vetInput, FILTER_VALIDATE_INT);
        $serviceInput = trim((string)($input['service_id'] ?? ''));
        $serviceId = $serviceInput === '' ? null : filter_var($serviceInput, FILTER_VALIDATE_INT);
        $date = trim((string)($input['appointment_at'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$clientId || !$petId || $date === '' || $vetId === false ||
            ($vetId !== null && $vetId < 1) || $serviceId === false ||
            ($serviceId !== null && $serviceId < 1)) {
            access_respond(422, 'Piliin ang client, pet, at appointment schedule.');
        }
        $date = str_replace('T', ' ', $date);
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        if (!access_valid_datetime($date) || strlen($notes) > 1000) {
            access_respond(422, 'Suriin ang appointment schedule at notes.');
        }
        $statement = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $statement->bind_param('ii', $petId, $clientId);
        $statement->execute();
        if (!$statement->get_result()->fetch_assoc()) {
            access_respond(422, 'Hindi pag-aari ng napiling client ang pet na ito.');
        }
        if ($serviceId !== null) {
            $serviceCheck = $db->prepare('SELECT id FROM services WHERE id=? AND is_available=1');
            $serviceCheck->bind_param('i', $serviceId);
            $serviceCheck->execute();
            if (!$serviceCheck->get_result()->fetch_assoc()) {
                access_respond(422, 'Pumili ng available clinic service.');
            }
        }
        if ($vetId !== null) {
            $vetCheck = $db->prepare("SELECT id FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1");
            $vetCheck->bind_param('i', $vetId);
            $vetCheck->execute();
            if (!$vetCheck->get_result()->fetch_assoc()) {
                access_respond(422, 'Pumili ng aktibong veterinarian account.');
            }
        }
        $db->begin_transaction();
        $transactionActive = true;
        $schedulerLock = $db->query(
            'SELECT lock_id FROM appointment_scheduler_lock WHERE lock_id=1 FOR UPDATE'
        );
        if (!$schedulerLock->fetch_assoc()) {
            $db->rollback();
            $transactionActive = false;
            access_respond(503, 'Hindi available ang scheduling service. Pakisubukan muli.');
        }
        if (!access_appointment_slot_available($db, $date, $serviceId, $vetId)) {
            $db->rollback();
            $transactionActive = false;
            access_respond(409, 'Hindi available ang schedule sa clinic hours o may conflict. Pumili ng ibang oras.');
        }
        $statement = $db->prepare(
            "INSERT INTO appointments (client_id,pet_id,veterinarian_id,service_id,appointment_at,status,notes)
             VALUES (?,?,?,?,?,'pending',?)"
        );
        $statement->bind_param('iiiiss', $clientId, $petId, $vetId, $serviceId, $date, $notes);
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = 'appointment_created';
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        $appointmentId = $db->insert_id;
        $noticeTitle = 'Appointment request received';
        $noticeMessage = "Your appointment request #{$appointmentId} has been received.";
        $notice = $db->prepare(
            "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
             VALUES ('client',?,?,?,?)"
        );
        $notice->bind_param('issi', $clientId, $noticeTitle, $noticeMessage, $admin['id']);
        $notice->execute();
        $db->commit();
        $transactionActive = false;
        access_respond(201, 'Nagawa ang appointment request.', ['appointment_id' => (int)$appointmentId]);
    }

    if ($action === 'reservations-list') {
        $result = $db->query(
            "SELECT r.id,r.client_id,r.pet_id,r.service_id,r.reservation_at,r.status,r.notes,c.full_name AS client_name,
                    p.name AS pet_name, s.service_name
             FROM reservations r JOIN clients c ON c.id=r.client_id JOIN pets p ON p.id=r.pet_id
             JOIN services s ON s.id=r.service_id ORDER BY r.reservation_at DESC LIMIT 500"
        );
        access_respond(200, 'Reservations loaded.', ['reservations' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'reservation-update') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring mag-update ng reservation.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['status'] ?? '');
        if (!$id || !in_array($status, ['pending','approved','rejected','completed','cancelled'], true)) {
            access_respond(422, 'Hindi valid ang reservation o status.');
        }
        $statement = $db->prepare('UPDATE reservations SET status=? WHERE id=?');
        $statement->bind_param('si', $status, $id);
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = 'reservation_' . $status;
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        $clientLookup = $db->prepare('SELECT client_id FROM reservations WHERE id=?');
        $clientLookup->bind_param('i', $id);
        $clientLookup->execute();
        $reservationClient = $clientLookup->get_result()->fetch_assoc();
        if ($reservationClient) {
            $noticeTitle = 'Reservation status updated';
            $noticeMessage = "Your reservation #{$id} is now {$status}.";
            $notice = $db->prepare(
                "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
                 VALUES ('client',?,?,?,?)"
            );
            $notice->bind_param('issi', $reservationClient['client_id'], $noticeTitle, $noticeMessage, $admin['id']);
            $notice->execute();
        }
        access_respond(200, 'Na-update ang reservation.');
    }

    if ($action === 'reservation-create') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring gumawa ng reservation.');
        }
        $clientId = filter_var($input['client_id'] ?? null, FILTER_VALIDATE_INT);
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $date = trim((string)($input['reservation_at'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$clientId || !$petId || !$serviceId || $date === '') {
            access_respond(422, 'Piliin ang client, pet, service, at reservation schedule.');
        }
        $date = str_replace('T', ' ', $date);
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        $statement = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $statement->bind_param('ii', $petId, $clientId);
        $statement->execute();
        if (!$statement->get_result()->fetch_assoc()) {
            access_respond(422, 'Hindi pag-aari ng napiling client ang pet na ito.');
        }
        $serviceCheck = $db->prepare('SELECT id FROM services WHERE id=? AND is_available=1');
        $serviceCheck->bind_param('i', $serviceId);
        $serviceCheck->execute();
        if (!$serviceCheck->get_result()->fetch_assoc()) {
            access_respond(422, 'Pumili ng available clinic service.');
        }
        $statement = $db->prepare(
            "INSERT INTO reservations (client_id,pet_id,service_id,reservation_at,status,notes)
             VALUES (?,?,?,?,'pending',?)"
        );
        $statement->bind_param('iiiss', $clientId, $petId, $serviceId, $date, $notes);
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = 'reservation_created';
        $audit->bind_param('is', $admin['id'], $auditAction);
        $audit->execute();
        $reservationId = $db->insert_id;
        $noticeTitle = 'Service reservation received';
        $noticeMessage = "Your service reservation #{$reservationId} has been received.";
        $notice = $db->prepare(
            "INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
             VALUES ('client',?,?,?,?)"
        );
        $notice->bind_param('issi', $clientId, $noticeTitle, $noticeMessage, $admin['id']);
        $notice->execute();
        access_respond(201, 'Nagawa ang service reservation.');
    }

    if ($action === 'veterinarians-list') {
        $result = $db->query(
            "SELECT u.id, u.full_name, u.email, u.is_active, u.created_at,
                    COALESCE(p.specialization,'') AS specialization,
                    COALESCE(p.contact_number,'') AS contact_number,
                    COALESCE(p.availability_schedule,'') AS availability_schedule,
                   COALESCE(p.employment_status,'active') AS employment_status,
                   (SELECT COUNT(*) FROM appointments a WHERE a.veterinarian_id=u.id) AS assigned_appointments,
                   (SELECT COUNT(DISTINCT a.pet_id) FROM appointments a WHERE a.veterinarian_id=u.id) AS assigned_patients,
                   (SELECT COUNT(*) FROM medical_records m WHERE m.veterinarian_id=u.id) AS completed_consultations
             FROM admin_users u LEFT JOIN veterinarian_profiles p ON p.admin_user_id=u.id
             WHERE u.role='veterinarian' ORDER BY u.full_name"
        );
        access_respond(200, 'Veterinarians loaded.', ['veterinarians' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'veterinarian-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-manage ng veterinarian profiles.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $specialization = trim((string)($input['specialization'] ?? ''));
        $phone = trim((string)($input['contact_number'] ?? ''));
        $schedule = trim((string)($input['availability_schedule'] ?? ''));
        $statement = $db->prepare(
            "INSERT INTO veterinarian_profiles (admin_user_id,specialization,contact_number,availability_schedule)
             SELECT id,?,?,? FROM admin_users WHERE id=? AND role='veterinarian'
             ON DUPLICATE KEY UPDATE specialization=VALUES(specialization),
               contact_number=VALUES(contact_number), availability_schedule=VALUES(availability_schedule)"
        );
        $statement->bind_param('sssi', $specialization, $phone, $schedule, $id);
        $vetCheck = $db->prepare("SELECT id FROM admin_users WHERE id=? AND role='veterinarian'");
        $vetCheck->bind_param('i', $id);
        $vetCheck->execute();
        if (!$vetCheck->get_result()->fetch_assoc()) {
            access_respond(404, 'Hindi matagpuan ang veterinarian account.');
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'veterinarian_profile_updated');
        access_respond(200, 'Na-save ang veterinarian profile.');
    }

    if ($action === 'services-list') {
        $result = $db->query(
            "SELECT s.*,
                    (SELECT COUNT(*) FROM reservations r WHERE r.service_id=s.id) AS reservations_count,
                    (SELECT COUNT(*) FROM appointments a WHERE a.service_id=s.id) AS appointments_count
             FROM services s ORDER BY s.service_name"
        );
        access_respond(200, 'Services loaded.', ['services' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'service-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-manage ng services.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string)($input['service_name'] ?? ''));
        $category = trim((string)($input['category'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $duration = filter_var($input['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($name === '' || $price === false || $price < 0 || !$duration || $duration > 1440) {
            access_respond(422, 'Suriin ang pangalan, presyo, at tagal ng serbisyo.');
        }
        if ($id) {
            if ($admin['role'] !== 'super_admin') {
                $current = $db->prepare('SELECT price FROM services WHERE id=?');
                $current->bind_param('i', $id);
                $current->execute();
                $existing = $current->get_result()->fetch_assoc();
                if (!$existing) {
                    access_respond(404, 'Hindi matagpuan ang service.');
                }
                if (abs((float)$existing['price'] - (float)$price) >= 0.005) {
                    access_respond(409, 'Kailangan munang magsumite ng price change proposal para sa Admin approval.');
                }
            }
            $statement = $db->prepare('UPDATE services SET service_name=?,category=?,description=?,price=?,duration_minutes=? WHERE id=?');
            $statement->bind_param('sssdii', $name, $category, $description, $price, $duration, $id);
        } else {
            if ($admin['role'] !== 'super_admin') {
                access_respond(409, 'Magsumite muna ng bagong service proposal para sa Admin approval.');
            }
            $statement = $db->prepare('INSERT INTO services (service_name,category,description,price,duration_minutes) VALUES (?,?,?,?,?)');
            $statement->bind_param('sssdi', $name, $category, $description, $price, $duration);
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], $id ? 'service_updated' : 'service_created');
        access_respond(200, 'Na-save ang service.');
    }

    if ($action === 'service-toggle') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbago ng service availability.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $available = filter_var($input['is_available'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !in_array($available, [0,1], true)) {
            access_respond(422, 'Hindi valid ang service status.');
        }
        $statement = $db->prepare('UPDATE services SET is_available=? WHERE id=?');
        $statement->bind_param('ii', $available, $id);
        $statement->execute();
        access_audit($db, (int)$admin['id'], $available ? 'service_activated' : 'service_deactivated');
        access_respond(200, $available ? 'Available na ang service.' : 'Hindi na available ang service.');
    }

    if ($action === 'service-proposals-list') {
        $result = $db->query(
            "SELECT p.id,p.proposal_type,p.service_id,p.service_name,p.category,p.description,
                    p.proposed_price,p.duration_minutes,p.status,p.review_note,p.created_at,
                    author.full_name AS proposed_by_name,reviewer.full_name AS reviewed_by_name,
                    p.reviewed_at,COALESCE(s.price,0) AS current_price,
                    COALESCE(s.service_name,p.service_name) AS current_service_name
             FROM service_proposals p
             JOIN admin_users author ON author.id=p.proposed_by
             LEFT JOIN admin_users reviewer ON reviewer.id=p.reviewed_by
             LEFT JOIN services s ON s.id=p.service_id
             WHERE p.status='pending' ORDER BY p.created_at"
        );
        access_respond(200, 'Service proposals loaded.', ['proposals' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'service-proposal-submit') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magsumite ng service proposal.');
        }
        $type = (string)($input['proposal_type'] ?? '');
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $name = trim((string)($input['service_name'] ?? ''));
        $category = trim((string)($input['category'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $price = filter_var($input['proposed_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $duration = filter_var($input['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($type,['new_service','price_change'],true) || $price === false || $price < 0 ||
            !$duration || $duration > 1440 ||
            ($type === 'new_service' && ($serviceId !== null || $name === '')) ||
            ($type === 'price_change' && !$serviceId) ||
            strlen($name) > 160 || strlen($category) > 100) {
            access_respond(422, 'Suriin ang uri, detalye, presyo, at tagal ng proposal.');
        }
        if ($type === 'price_change') {
            $check = $db->prepare('SELECT service_name FROM services WHERE id=?');
            $check->bind_param('i', $serviceId);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            if (!$existing) {
                access_respond(404, 'Hindi matagpuan ang service para sa price proposal.');
            }
            $name = $existing['service_name'];
        }
        $statement = $db->prepare(
            'INSERT INTO service_proposals
             (proposal_type,service_id,service_name,category,description,proposed_price,duration_minutes,proposed_by)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $statement->bind_param('sisssdii', $type, $serviceId, $name, $category, $description, $price, $duration, $admin['id']);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'service_proposal_submitted');
        access_respond(201, 'Naipadala ang proposal para sa Admin review.');
    }

    if ($action === 'service-proposal-review') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring mag-review ng service proposal.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string)($input['decision'] ?? '');
        $note = trim((string)($input['reason'] ?? ''));
        if (!$id || !in_array($decision,['approve','reject'],true) ||
            ($decision === 'reject' && $note === '') || strlen($note) > 500) {
            access_respond(422, 'Pumili ng valid na desisyon at maglagay ng dahilan sa pagtanggi.');
        }
        $db->begin_transaction();
        $transactionActive = true;
        try {
            $statement = $db->prepare("SELECT * FROM service_proposals WHERE id=? AND status='pending' FOR UPDATE");
            $statement->bind_param('i', $id);
            $statement->execute();
            $proposal = $statement->get_result()->fetch_assoc();
            if (!$proposal) {
                $db->rollback();
                $transactionActive = false;
                access_respond(409, 'Hindi na pending ang proposal na ito.');
            }
            if ($decision === 'approve' && $proposal['proposal_type'] === 'new_service') {
                $statement = $db->prepare(
                    'INSERT INTO services (service_name,category,description,price,duration_minutes)
                     VALUES (?,?,?,?,?)'
                );
                $statement->bind_param(
                    'sssdi',
                    $proposal['service_name'],
                    $proposal['category'],
                    $proposal['description'],
                    $proposal['proposed_price'],
                    $proposal['duration_minutes']
                );
                $statement->execute();
            } elseif ($decision === 'approve') {
                $statement = $db->prepare('UPDATE services SET price=?,duration_minutes=? WHERE id=?');
                $statement->bind_param('dii', $proposal['proposed_price'], $proposal['duration_minutes'], $proposal['service_id']);
                $statement->execute();
                if ($statement->affected_rows !== 1) {
                    throw new mysqli_sql_exception('Proposed service no longer exists.', 1452);
                }
            }
            $status = $decision === 'approve' ? 'approved' : 'rejected';
            $statement = $db->prepare(
                'UPDATE service_proposals SET status=?,review_note=?,reviewed_by=?,reviewed_at=CURRENT_TIMESTAMP
                 WHERE id=? AND status=\'pending\''
            );
            $statement->bind_param('ssii', $status, $note, $admin['id'], $id);
            $statement->execute();
            access_audit($db, (int)$admin['id'], 'service_proposal_' . $status);
            $db->commit();
            $transactionActive = false;
            access_respond(200, $status === 'approved' ? 'Naaprubahan ang service proposal.' : 'Tinanggihan ang service proposal.');
        } catch (mysqli_sql_exception $exception) {
            if ($transactionActive) {
                $db->rollback();
                $transactionActive = false;
            }
            throw $exception;
        }
    }

    if ($action === 'medical-records-list') {
        $result = $db->query(
            "SELECT m.id, m.pet_id, m.veterinarian_id, m.consultation_at, m.diagnosis, m.treatment, m.prescribed_medication,
                    m.vaccination_history, p.name AS pet_name, c.full_name AS owner_name,
                    v.full_name AS veterinarian_name
             FROM medical_records m JOIN pets p ON p.id=m.pet_id
             JOIN clients c ON c.id=p.owner_id JOIN admin_users v ON v.id=m.veterinarian_id
             ORDER BY m.consultation_at DESC LIMIT 500"
        );
        $consultations = $db->query(
            "SELECT cns.id,cns.pet_id,cns.veterinarian_id,cns.consultation_at,cns.chief_complaint,
                    cns.examination_findings,cns.consultation_notes,cns.status,p.name AS pet_name,
                    cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM clinical_consultations cns JOIN pets p ON p.id=cns.pet_id
             JOIN clients cl ON cl.id=p.owner_id JOIN admin_users v ON v.id=cns.veterinarian_id
             ORDER BY cns.consultation_at DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $diagnoses = $db->query(
            "SELECT d.id,d.diagnosis_date,d.diagnosis_name,d.diagnosis_description,d.disease_category,
                    d.severity,d.laboratory_results,cns.id AS consultation_id,
                    cns.id AS consultation_reference,p.name AS pet_name,
                    cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM clinical_diagnoses d JOIN clinical_consultations cns ON cns.id=d.consultation_id
             JOIN pets p ON p.id=cns.pet_id JOIN clients cl ON cl.id=p.owner_id
             JOIN admin_users v ON v.id=d.veterinarian_id
             ORDER BY d.diagnosis_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $treatments = $db->query(
            "SELECT t.id,t.treatment_date,t.treatment_type,t.treatment_description,
                    t.medication_administered,t.dosage,t.treatment_status,
                    cns.id AS consultation_id,cns.id AS consultation_reference,
                    p.name AS pet_name,cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM clinical_treatments t JOIN clinical_consultations cns ON cns.id=t.consultation_id
             JOIN pets p ON p.id=cns.pet_id JOIN clients cl ON cl.id=p.owner_id
             JOIN admin_users v ON v.id=t.veterinarian_id
             ORDER BY t.treatment_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $vaccinations = $db->query(
            "SELECT r.id,r.vaccine_name,r.vaccine_type,r.vaccination_date,r.dosage,r.lot_number,
                    r.next_vaccination_date,r.vaccination_status,p.name AS pet_name,
                    cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM vaccination_records r JOIN pets p ON p.id=r.pet_id
             JOIN clients cl ON cl.id=p.owner_id JOIN admin_users v ON v.id=r.veterinarian_id
             ORDER BY r.vaccination_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $prescriptions = $db->query(
            "SELECT r.id,r.medication_name,r.dosage,r.frequency,r.duration,r.quantity,
                    r.administration_instructions,r.prescription_date,r.prescription_status,
                    p.name AS pet_name,cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM prescriptions r JOIN pets p ON p.id=r.pet_id
             JOIN clients cl ON cl.id=p.owner_id JOIN admin_users v ON v.id=r.veterinarian_id
             ORDER BY r.prescription_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $certificates = $db->query(
            "SELECT r.id,r.certificate_type,r.examination_date,r.medical_findings,r.diagnosis,
                    r.vaccination_status,r.certificate_date,r.certificate_remarks,r.certificate_status,
                    p.name AS pet_name,cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM medical_certificates r JOIN pets p ON p.id=r.pet_id
             JOIN clients cl ON cl.id=p.owner_id JOIN admin_users v ON v.id=r.veterinarian_id
             ORDER BY r.certificate_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $followUps = $db->query(
            "SELECT r.id,r.previous_diagnosis,r.previous_treatment,r.follow_up_date,
                    r.follow_up_instructions,r.follow_up_status,r.patient_progress,r.completed_at,
                    p.name AS pet_name,cl.full_name AS owner_name,v.full_name AS veterinarian_name
             FROM follow_up_records r JOIN pets p ON p.id=r.pet_id
             JOIN clients cl ON cl.id=p.owner_id JOIN admin_users v ON v.id=r.veterinarian_id
             ORDER BY r.follow_up_date DESC LIMIT 500"
        )->fetch_all(MYSQLI_ASSOC);
        $legacyRecords = $result->fetch_all(MYSQLI_ASSOC);
        access_respond(200, 'Medical records loaded.', [
            'records' => $legacyRecords,
            'legacy_records' => $legacyRecords,
            'consultations' => $consultations,
            'diagnoses' => $diagnoses,
            'treatments' => $treatments,
            'vaccinations' => $vaccinations,
            'prescriptions' => $prescriptions,
            'certificates' => $certificates,
            'follow_ups' => $followUps,
        ]);
    }

    if ($action === 'medical-record-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring gumawa o mag-update ng clinical record.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $date = trim((string)($input['consultation_at'] ?? ''));
        $diagnosis = trim((string)($input['diagnosis'] ?? ''));
        $treatment = trim((string)($input['treatment'] ?? ''));
        $medication = trim((string)($input['prescribed_medication'] ?? ''));
        $vaccinations = trim((string)($input['vaccination_history'] ?? ''));
        if (!$petId || $date === '' || $diagnosis === '' || $treatment === '') {
            access_respond(422, 'Kailangan ang pet, consultation date, diagnosis, at treatment.');
        }
        $date = str_replace('T', ' ', $date);
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        $veterinarianId = (int)$admin['id'];
        if (!access_valid_datetime($date) ||
            !access_veterinarian_has_patient($db, $veterinarianId, (int)$petId)) {
            access_respond(404, 'Hindi matagpuan ang assigned patient o valid na consultation date.');
        }
        if ($id) {
            $existing = $db->prepare('SELECT id FROM medical_records WHERE id=? AND veterinarian_id=?');
            $existing->bind_param('ii', $id, $veterinarianId);
            $existing->execute();
            if (!$existing->get_result()->fetch_assoc()) {
                access_respond(404, 'Hindi matagpuan ang medical record.');
            }
            $statement = $db->prepare(
                'UPDATE medical_records SET pet_id=?,consultation_at=?,diagnosis=?,treatment=?,
                 prescribed_medication=?,vaccination_history=? WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param('isssssii', $petId, $date, $diagnosis, $treatment, $medication, $vaccinations, $id, $veterinarianId);
        } else {
            $statement = $db->prepare(
                'INSERT INTO medical_records (pet_id,veterinarian_id,consultation_at,diagnosis,treatment,prescribed_medication,vaccination_history)
                 VALUES (?,?,?,?,?,?,?)'
            );
            $statement->bind_param('iisssss', $petId, $veterinarianId, $date, $diagnosis, $treatment, $medication, $vaccinations);
        }
        $statement->execute();
        $audit = $db->prepare('INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)');
        $auditAction = $id ? 'medical_record_updated' : 'medical_record_created';
        $audit->bind_param('is', $veterinarianId, $auditAction);
        $audit->execute();
        access_respond(200, 'Na-save ang medical record.');
    }

    if ($action === 'clinical-patients-list') {
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring magbukas ng assigned patient list.');
        }
        $veterinarianId = (int)$admin['id'];
        $statement = $db->prepare(
            "SELECT p.id,p.name,p.species,p.breed,p.age_years,p.sex,p.birthday,p.weight_kg,p.color,
                    p.allergies,p.existing_conditions,p.created_at,c.full_name AS owner_name,
                    c.email AS owner_email,c.phone AS owner_phone,c.address AS owner_address,
                    latest.id AS latest_appointment_id,latest.appointment_at AS latest_appointment_at,
                    CASE
                      WHEN q.checked_out_at IS NOT NULL THEN 'Checked out'
                      WHEN q.consultation_status='waiting' THEN 'Waiting'
                      WHEN q.consultation_status='in_consultation' THEN 'In consultation'
                      WHEN q.consultation_status='completed' THEN 'Consultation completed'
                      WHEN latest.status='approved' THEN 'Appointment approved'
                      WHEN latest.status='pending' THEN 'Awaiting approval'
                      WHEN latest.status='completed' THEN 'Appointment completed'
                      ELSE 'Previously assigned'
                    END AS current_patient_status
             FROM pets p JOIN clients c ON c.id=p.owner_id
             LEFT JOIN appointments latest ON latest.id=(
               SELECT a.id FROM appointments a
               WHERE a.pet_id=p.id AND a.veterinarian_id=?
                 AND a.status NOT IN ('rejected','cancelled')
               ORDER BY a.appointment_at DESC,a.id DESC LIMIT 1
             )
             LEFT JOIN patient_checkins q ON q.appointment_id=latest.id
             WHERE EXISTS(SELECT 1 FROM appointments a WHERE a.pet_id=p.id AND a.veterinarian_id=?
                          AND a.status NOT IN ('rejected','cancelled'))
                OR EXISTS(SELECT 1 FROM clinical_consultations cns
                          WHERE cns.pet_id=p.id AND cns.veterinarian_id=?)
                OR EXISTS(SELECT 1 FROM medical_records mr
                          WHERE mr.pet_id=p.id AND mr.veterinarian_id=?)
             ORDER BY p.name,p.id"
        );
        $statement->bind_param('iiii', $veterinarianId, $veterinarianId, $veterinarianId, $veterinarianId);
        $statement->execute();
        access_respond(200, 'Assigned patients loaded.', [
            'patients' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'clinical-patient-update') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-update ng clinical patient details.');
        }
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $allergies = trim((string)($input['allergies'] ?? ''));
        $conditions = trim((string)($input['existing_conditions'] ?? ''));
        if (!$petId || strlen($allergies) > 1000 || strlen($conditions) > 1000 ||
            !access_veterinarian_has_patient($db, (int)$admin['id'], $petId)) {
            access_respond(422, 'Suriin ang pasyente, allergies, at existing conditions.');
        }
        $statement = $db->prepare('UPDATE pets SET allergies=?,existing_conditions=? WHERE id=?');
        $statement->bind_param('ssi', $allergies, $conditions, $petId);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'clinical_patient_profile_updated');
        access_respond(200, 'Na-update ang clinical patient information.');
    }

    if ($action === 'clinical-records-list') {
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring magbukas ng clinical records workspace.');
        }
        $veterinarianId = (int)$admin['id'];
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($petId && !access_veterinarian_has_patient($db, $veterinarianId, $petId)) {
            access_respond(404, 'Hindi matagpuan ang assigned patient.');
        }
        $fetchRecords = static function (
            string $sql,
            string $veterinarianColumn,
            string $petColumn,
            string $orderColumn
        ) use ($db, $veterinarianId, $petId): array {
            $sql .= $petId > 0 ? " AND {$petColumn}=?" : " AND {$veterinarianColumn}=?";
            $sql .= " ORDER BY {$orderColumn} DESC LIMIT 500";
            $statement = $db->prepare($sql);
            if ($petId > 0) {
                $statement->bind_param('i', $petId);
            } else {
                $statement->bind_param('i', $veterinarianId);
            }
            $statement->execute();
            return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        };
        $consultations = $fetchRecords(
            "SELECT cns.*,p.name AS pet_name,p.species,p.breed,cl.full_name AS owner_name,
                    cl.phone AS owner_phone,a.id AS appointment_reference,q.queue_number
             FROM clinical_consultations cns JOIN pets p ON p.id=cns.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             LEFT JOIN appointments a ON a.id=cns.appointment_id
             LEFT JOIN patient_checkins q ON q.id=cns.checkin_id
             WHERE 1=1",
            'cns.veterinarian_id',
            'cns.pet_id',
            'cns.consultation_at'
        );
        $diagnoses = $fetchRecords(
            "SELECT d.*,cns.pet_id,p.name AS pet_name,cl.full_name AS owner_name,cns.id AS consultation_reference
             FROM clinical_diagnoses d JOIN clinical_consultations cns ON cns.id=d.consultation_id
             JOIN pets p ON p.id=cns.pet_id JOIN clients cl ON cl.id=p.owner_id
             WHERE 1=1",
            'd.veterinarian_id',
            'cns.pet_id',
            'd.diagnosis_date'
        );
        $treatments = $fetchRecords(
            "SELECT t.*,cns.pet_id,p.name AS pet_name,cl.full_name AS owner_name,
                    cns.id AS consultation_reference,d.diagnosis_name
             FROM clinical_treatments t JOIN clinical_consultations cns ON cns.id=t.consultation_id
             JOIN pets p ON p.id=cns.pet_id JOIN clients cl ON cl.id=p.owner_id
             LEFT JOIN clinical_diagnoses d ON d.id=t.diagnosis_id
             WHERE 1=1",
            't.veterinarian_id',
            'cns.pet_id',
            't.treatment_date'
        );
        $vaccinations = $fetchRecords(
            "SELECT v.*,p.name AS pet_name,p.species,cl.full_name AS owner_name
             FROM vaccination_records v JOIN pets p ON p.id=v.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             WHERE 1=1",
            'v.veterinarian_id',
            'v.pet_id',
            'v.vaccination_date'
        );
        $prescriptions = $fetchRecords(
            "SELECT r.*,p.name AS pet_name,p.species,cl.full_name AS owner_name,
                    cns.id AS consultation_reference
             FROM prescriptions r JOIN pets p ON p.id=r.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             LEFT JOIN clinical_consultations cns ON cns.id=r.consultation_id
             WHERE 1=1",
            'r.veterinarian_id',
            'r.pet_id',
            'r.prescription_date'
        );
        $certificates = $fetchRecords(
            "SELECT cert.*,p.name AS pet_name,p.species,cl.full_name AS owner_name
             FROM medical_certificates cert JOIN pets p ON p.id=cert.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             WHERE 1=1",
            'cert.veterinarian_id',
            'cert.pet_id',
            'cert.certificate_date'
        );
        $followUps = $fetchRecords(
            "SELECT f.*,p.name AS pet_name,p.species,cl.full_name AS owner_name
             FROM follow_up_records f JOIN pets p ON p.id=f.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             WHERE 1=1",
            'f.veterinarian_id',
            'f.pet_id',
            'f.follow_up_date'
        );
        $legacyRecords = $fetchRecords(
            "SELECT m.*,p.name AS pet_name,p.species,cl.full_name AS owner_name
             FROM medical_records m JOIN pets p ON p.id=m.pet_id
             JOIN clients cl ON cl.id=p.owner_id
             WHERE 1=1",
            'm.veterinarian_id',
            'm.pet_id',
            'm.consultation_at'
        );
        access_respond(200, 'Clinical history loaded.', [
            'consultations' => $consultations,
            'diagnoses' => $diagnoses,
            'treatments' => $treatments,
            'vaccinations' => $vaccinations,
            'prescriptions' => $prescriptions,
            'certificates' => $certificates,
            'follow_ups' => $followUps,
            'legacy_records' => $legacyRecords,
        ]);
    }

    if ($action === 'clinical-triage-results-list') {
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-review ng triage results.');
        }
        $result = $db->query(
            "SELECT t.id,t.appointment_id,t.classification,t.symptoms,t.selected_flags,t.recommendation,
                    t.created_at,t.reviewed_at,p.id AS pet_id,p.name AS pet_name,p.species,
                    c.full_name AS owner_name,c.phone AS owner_phone
             FROM pet_triage_assessments t
             JOIN pets p ON p.id=t.pet_id
             JOIN clients c ON c.id=t.client_id
             WHERE t.classification IN ('red','yellow')
             ORDER BY (t.reviewed_at IS NULL) DESC,FIELD(t.classification,'red','yellow'),t.created_at ASC
             LIMIT 200"
        );
        access_respond(200, 'Preliminary triage results loaded.', [
            'triage_results' => $result->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'clinical-triage-review') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-review ng triage result.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            access_respond(422, 'Hindi valid ang triage result.');
        }
        $veterinarianId = (int)$admin['id'];
        $statement = $db->prepare(
            "UPDATE pet_triage_assessments SET reviewed_by=?,reviewed_at=CURRENT_TIMESTAMP
             WHERE id=? AND classification IN ('red','yellow') AND reviewed_at IS NULL"
        );
        $statement->bind_param('ii', $veterinarianId, $id);
        $statement->execute();
        if ($statement->affected_rows !== 1) {
            access_respond(409, 'Na-review na ang triage result o hindi na ito available.');
        }
        access_audit($db, $veterinarianId, 'triage_result_reviewed');
        access_respond(200, 'Na-review ang preliminary triage result.');
    }

    if ($action === 'pet-qr-lookup') {
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-scan ng pet QR code.');
        }
        $token = trim((string)($input['token'] ?? ''));
        if (str_starts_with($token, 'NVP-PET:')) {
            $token = substr($token, 8);
        }
        if (!preg_match('/\\A[a-f0-9]{64}\\z/', $token)) {
            access_respond(422, 'Hindi valid ang NVP pet QR code.');
        }
        $statement = $db->prepare(
            'SELECT p.id,p.name,p.species,p.breed,p.age_years,p.sex,p.birthday,p.weight_kg,p.color,
                    p.allergies,p.existing_conditions,c.full_name AS owner_name,c.phone AS owner_phone
             FROM pets p JOIN clients c ON c.id=p.owner_id WHERE BINARY p.qr_token=BINARY ? LIMIT 1'
        );
        $statement->bind_param('s', $token);
        $statement->execute();
        $pet = $statement->get_result()->fetch_assoc();
        if (!$pet || !access_veterinarian_has_patient($db, (int)$admin['id'], (int)$pet['id'])) {
            access_respond(404, 'Hindi matagpuan ang assigned patient para sa QR code na ito.');
        }
        access_respond(200, 'Assigned patient found.', ['patient' => $pet]);
    }

    if ($action === 'clinical-consultation-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring magtala ng consultation.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $appointmentId = filter_var($input['appointment_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $checkinId = filter_var($input['checkin_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $petId = filter_var($input['pet_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $date = str_replace('T', ' ', trim((string)($input['consultation_at'] ?? '')));
        if (strlen($date) === 16) $date .= ':00';
        $chiefComplaint = trim((string)($input['chief_complaint'] ?? ''));
        $symptoms = trim((string)($input['presenting_symptoms'] ?? ''));
        $physicalExam = trim((string)($input['physical_examination'] ?? ''));
        $temperatureRaw = trim((string)($input['body_temperature'] ?? ''));
        $weightRaw = trim((string)($input['weight_kg'] ?? ''));
        $heartRaw = trim((string)($input['heart_rate'] ?? ''));
        $respiratoryRaw = trim((string)($input['respiratory_rate'] ?? ''));
        $findings = trim((string)($input['examination_findings'] ?? ''));
        $notes = trim((string)($input['consultation_notes'] ?? ''));
        $status = (string)($input['status'] ?? 'in_progress');
        $temperature = $temperatureRaw === '' ? null : filter_var($temperatureRaw, FILTER_VALIDATE_FLOAT);
        $weight = $weightRaw === '' ? null : filter_var($weightRaw, FILTER_VALIDATE_FLOAT);
        $heartRate = $heartRaw === '' ? null : filter_var($heartRaw, FILTER_VALIDATE_INT);
        $respiratoryRate = $respiratoryRaw === '' ? null : filter_var($respiratoryRaw, FILTER_VALIDATE_INT);
        if (!$petId || !access_valid_datetime($date) || $chiefComplaint === '' ||
            strlen($chiefComplaint) > 500 || strlen($symptoms) > 10000 ||
            strlen($physicalExam) > 10000 || strlen($findings) > 10000 || strlen($notes) > 10000 ||
            ($temperature !== null && ($temperature === false || $temperature < 20 || $temperature > 50)) ||
            ($weight !== null && ($weight === false || $weight < 0 || $weight > 9999)) ||
            ($heartRate !== null && ($heartRate === false || $heartRate < 1 || $heartRate > 1000)) ||
            ($respiratoryRate !== null && ($respiratoryRate === false || $respiratoryRate < 1 || $respiratoryRate > 1000)) ||
            !in_array($status, ['pending','in_progress','completed','cancelled'], true)) {
            access_respond(422, 'Suriin ang consultation date, patient, complaint, examination values, at status.');
        }
        $veterinarianId = (int)$admin['id'];
        if ($checkinId > 0) {
            $checkin = $db->prepare(
                "SELECT q.appointment_id,a.pet_id FROM patient_checkins q
                 JOIN appointments a ON a.id=q.appointment_id
                 WHERE q.id=? AND a.veterinarian_id=?
                   AND (q.checked_out_at IS NULL OR EXISTS(
                     SELECT 1 FROM clinical_consultations existing
                     WHERE existing.id=? AND existing.checkin_id=q.id
                       AND existing.veterinarian_id=?
                   ))"
            );
            $checkin->bind_param('iiii', $checkinId, $veterinarianId, $id, $veterinarianId);
            $checkin->execute();
            $queue = $checkin->get_result()->fetch_assoc();
            if (!$queue || ($appointmentId > 0 && $appointmentId !== (int)$queue['appointment_id'])) {
                access_respond(404, 'Hindi matagpuan ang active patient queue item na nakatalaga sa iyo.');
            }
            $appointmentId = (int)$queue['appointment_id'];
            if ($petId !== (int)$queue['pet_id']) {
                access_respond(422, 'Hindi tugma ang pasyente sa napiling queue item.');
            }
        }
        if ($appointmentId > 0) {
            $appointment = $db->prepare(
                "SELECT pet_id FROM appointments
                 WHERE id=? AND veterinarian_id=? AND status NOT IN ('rejected','cancelled')"
            );
            $appointment->bind_param('ii', $appointmentId, $veterinarianId);
            $appointment->execute();
            $assignedAppointment = $appointment->get_result()->fetch_assoc();
            if (!$assignedAppointment || (int)$assignedAppointment['pet_id'] !== $petId) {
                access_respond(422, 'Hindi tugma ang pasyente sa appointment na nakatalaga sa iyo.');
            }
        } elseif (!access_veterinarian_has_patient($db, $veterinarianId, $petId)) {
            access_respond(404, 'Hindi matagpuan ang assigned patient.');
        }
        if ($id > 0) {
            $existing = $db->prepare('SELECT id FROM clinical_consultations WHERE id=? AND veterinarian_id=?');
            $existing->bind_param('ii', $id, $veterinarianId);
            $existing->execute();
            if (!$existing->get_result()->fetch_assoc()) {
                access_respond(404, 'Hindi matagpuan ang consultation record.');
            }
        }
        if ($checkinId > 0) {
            $duplicate = $db->prepare(
                'SELECT id FROM clinical_consultations WHERE checkin_id=? AND id<>?'
            );
            $duplicate->bind_param('ii', $checkinId, $id);
            $duplicate->execute();
            if ($duplicate->get_result()->fetch_assoc()) {
                access_respond(409, 'May consultation record na para sa check-in na ito.');
            }
        }
        $appointmentValue = $appointmentId ?: null;
        $checkinValue = $checkinId ?: null;
        $db->begin_transaction();
        $transactionActive = true;
        if ($id > 0) {
            $statement = $db->prepare(
                'UPDATE clinical_consultations
                 SET appointment_id=?,checkin_id=?,pet_id=?,consultation_at=?,chief_complaint=?,
                     presenting_symptoms=?,physical_examination=?,body_temperature=?,weight_kg=?,
                     heart_rate=?,respiratory_rate=?,examination_findings=?,consultation_notes=?,status=?
                 WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iiissssddiisssii',
                $appointmentValue,$checkinValue,$petId,$date,$chiefComplaint,$symptoms,$physicalExam,
                $temperature,$weight,$heartRate,$respiratoryRate,$findings,$notes,$status,$id,$veterinarianId
            );
            $statement->execute();
        } else {
            $statement = $db->prepare(
                'INSERT INTO clinical_consultations
                 (appointment_id,checkin_id,pet_id,veterinarian_id,consultation_at,chief_complaint,
                  presenting_symptoms,physical_examination,body_temperature,weight_kg,heart_rate,
                  respiratory_rate,examination_findings,consultation_notes,status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiiissssddiisss',
                $appointmentValue,$checkinValue,$petId,$veterinarianId,$date,$chiefComplaint,
                $symptoms,$physicalExam,$temperature,$weight,$heartRate,$respiratoryRate,
                $findings,$notes,$status
            );
            $statement->execute();
            $id = (int)$db->insert_id;
        }
        if ($checkinId > 0) {
            $queueStatus = $status === 'in_progress'
                ? 'in_consultation'
                : ($status === 'completed' ? 'completed' : 'waiting');
            $queueUpdate = $db->prepare(
                'UPDATE patient_checkins SET consultation_status=? WHERE id=? AND checked_out_at IS NULL'
            );
            $queueUpdate->bind_param('si', $queueStatus, $checkinId);
            $queueUpdate->execute();
        }
        access_audit($db, $veterinarianId, $isUpdate ? 'clinical_consultation_updated' : 'clinical_consultation_created');
        if ($status === 'completed') {
            access_clinical_notice(
                $db,
                $petId,
                'Consultation completed',
                'Your pet consultation has been completed. Sign in to view the updated medical record.',
                $veterinarianId
            );
        }
        $db->commit();
        $transactionActive = false;
        access_respond(200, 'Na-save ang consultation record.', ['consultation_id' => $id]);
    }

    if ($action === 'clinical-diagnosis-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring magtala ng diagnosis.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT);
        $diagnosisDate = str_replace('T', ' ', trim((string)($input['diagnosis_date'] ?? '')));
        if (strlen($diagnosisDate) === 16) $diagnosisDate .= ':00';
        $chief = trim((string)($input['chief_complaint'] ?? ''));
        $findings = trim((string)($input['clinical_findings'] ?? ''));
        $name = trim((string)($input['diagnosis_name'] ?? ''));
        $description = trim((string)($input['diagnosis_description'] ?? ''));
        $category = trim((string)($input['disease_category'] ?? ''));
        $severity = (string)($input['severity'] ?? 'unspecified');
        $notes = trim((string)($input['diagnostic_notes'] ?? ''));
        $labResults = trim((string)($input['laboratory_results'] ?? ''));
        if (!$consultationId || !access_valid_datetime($diagnosisDate) || $name === '' ||
            strlen($name) > 180 || strlen($chief) > 500 || strlen($category) > 120 ||
            strlen($findings) > 10000 || strlen($description) > 10000 ||
            strlen($notes) > 10000 || strlen($labResults) > 10000 ||
            !in_array($severity, ['unspecified','mild','moderate','severe','critical'], true)) {
            access_respond(422, 'Suriin ang consultation, diagnosis, date, disease category, at severity.');
        }
        $veterinarianId = (int)$admin['id'];
        $consultation = $db->prepare(
            'SELECT id,pet_id FROM clinical_consultations WHERE id=? AND veterinarian_id=?'
        );
        $consultation->bind_param('ii', $consultationId, $veterinarianId);
        $consultation->execute();
        $consultationRecord = $consultation->get_result()->fetch_assoc();
        if (!$consultationRecord) {
            access_respond(404, 'Hindi matagpuan ang consultation record.');
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'clinical_diagnoses', $id, $veterinarianId)) {
                access_respond(404, 'Hindi matagpuan ang diagnosis record.');
            }
            $statement = $db->prepare(
                'UPDATE clinical_diagnoses SET consultation_id=?,diagnosis_date=?,chief_complaint=?,
                 clinical_findings=?,diagnosis_name=?,diagnosis_description=?,disease_category=?,
                 severity=?,diagnostic_notes=?,laboratory_results=?
                 WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'isssssssssii',
                $consultationId,$diagnosisDate,$chief,$findings,$name,$description,$category,
                $severity,$notes,$labResults,$id,$veterinarianId
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO clinical_diagnoses
                 (consultation_id,veterinarian_id,diagnosis_date,chief_complaint,clinical_findings,
                  diagnosis_name,diagnosis_description,disease_category,severity,diagnostic_notes,laboratory_results)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iisssssssss',
                $consultationId,$veterinarianId,$diagnosisDate,$chief,$findings,$name,
                $description,$category,$severity,$notes,$labResults
            );
        }
        $statement->execute();
        access_audit($db, $veterinarianId, $isUpdate ? 'clinical_diagnosis_updated' : 'clinical_diagnosis_created');
        access_clinical_notice(
            $db,
            (int)$consultationRecord['pet_id'],
            'Medical diagnosis updated',
            'A veterinarian updated the diagnosis for your pet. Sign in to review the medical record.',
            $veterinarianId
        );
        access_respond(200, 'Na-save ang diagnosis.');
    }

    if ($action === 'clinical-treatment-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring magtala ng treatment.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT);
        $diagnosisId = filter_var($input['diagnosis_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $date = str_replace('T', ' ', trim((string)($input['treatment_date'] ?? '')));
        if (strlen($date) === 16) $date .= ':00';
        $type = trim((string)($input['treatment_type'] ?? ''));
        $description = trim((string)($input['treatment_description'] ?? ''));
        $procedures = trim((string)($input['medical_procedures'] ?? ''));
        $medication = trim((string)($input['medication_administered'] ?? ''));
        $dosage = trim((string)($input['dosage'] ?? ''));
        $instructions = trim((string)($input['treatment_instructions'] ?? ''));
        $progress = trim((string)($input['treatment_progress'] ?? ''));
        $status = (string)($input['treatment_status'] ?? 'planned');
        $nextRaw = trim((string)($input['next_treatment_at'] ?? ''));
        $nextAt = $nextRaw === '' ? null : str_replace('T', ' ', $nextRaw);
        if ($nextAt !== null && strlen($nextAt) === 16) $nextAt .= ':00';
        if (!$consultationId || !access_valid_datetime($date) || $type === '' || $description === '' ||
            strlen($type) > 120 || strlen($medication) > 500 || strlen($dosage) > 120 ||
            strlen($description) > 10000 || strlen($procedures) > 10000 ||
            strlen($instructions) > 10000 || strlen($progress) > 10000 ||
            ($nextAt !== null && !access_valid_datetime($nextAt)) ||
            !in_array($status, ['planned','in_progress','completed','cancelled'], true)) {
            access_respond(422, 'Suriin ang consultation, treatment, schedule, at status.');
        }
        $veterinarianId = (int)$admin['id'];
        $consultation = $db->prepare(
            'SELECT id,pet_id FROM clinical_consultations WHERE id=? AND veterinarian_id=?'
        );
        $consultation->bind_param('ii', $consultationId, $veterinarianId);
        $consultation->execute();
        $consultationRecord = $consultation->get_result()->fetch_assoc();
        if (!$consultationRecord) {
            access_respond(404, 'Hindi matagpuan ang consultation record.');
        }
        if ($diagnosisId !== null) {
            $diagnosis = $db->prepare(
                'SELECT id FROM clinical_diagnoses WHERE id=? AND consultation_id=? AND veterinarian_id=?'
            );
            $diagnosis->bind_param('iii', $diagnosisId, $consultationId, $veterinarianId);
            $diagnosis->execute();
            if (!$diagnosis->get_result()->fetch_assoc()) {
                access_respond(422, 'Hindi tumutugma ang diagnosis sa consultation na ito.');
            }
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'clinical_treatments', $id, $veterinarianId)) {
                access_respond(404, 'Hindi matagpuan ang treatment record.');
            }
            $statement = $db->prepare(
                'UPDATE clinical_treatments SET consultation_id=?,diagnosis_id=?,treatment_date=?,
                 treatment_type=?,treatment_description=?,medical_procedures=?,medication_administered=?,
                 dosage=?,treatment_instructions=?,treatment_progress=?,treatment_status=?,next_treatment_at=?
                 WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iissssssssssii',
                $consultationId,$diagnosisId,$date,$type,$description,$procedures,$medication,$dosage,
                $instructions,$progress,$status,$nextAt,$id,$veterinarianId
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO clinical_treatments
                 (consultation_id,diagnosis_id,veterinarian_id,treatment_date,treatment_type,
                  treatment_description,medical_procedures,medication_administered,dosage,
                  treatment_instructions,treatment_progress,treatment_status,next_treatment_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiissssssssss',
                $consultationId,$diagnosisId,$veterinarianId,$date,$type,$description,$procedures,
                $medication,$dosage,$instructions,$progress,$status,$nextAt
            );
        }
        $statement->execute();
        access_audit($db, $veterinarianId, $isUpdate ? 'clinical_treatment_updated' : 'clinical_treatment_created');
        access_clinical_notice(
            $db,
            (int)$consultationRecord['pet_id'],
            'Treatment plan updated',
            'A veterinarian updated the treatment plan for your pet. Sign in to review the medical record.',
            $veterinarianId
        );
        access_respond(200, 'Na-save ang treatment record.');
    }

    if ($action === 'vaccination-record-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-update ng vaccination records.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $name = trim((string)($input['vaccine_name'] ?? ''));
        $type = trim((string)($input['vaccine_type'] ?? ''));
        $vaccinationDate = trim((string)($input['vaccination_date'] ?? ''));
        $dosage = trim((string)($input['dosage'] ?? ''));
        $lot = trim((string)($input['lot_number'] ?? ''));
        $administeredBy = trim((string)($input['administered_by'] ?? $admin['full_name']));
        $nextDate = trim((string)($input['next_vaccination_date'] ?? '')) ?: null;
        $status = (string)($input['vaccination_status'] ?? 'administered');
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$petId || $name === '' || strlen($name) > 180 || strlen($type) > 120 ||
            strlen($dosage) > 120 || strlen($lot) > 120 || strlen($administeredBy) > 120 ||
            !access_valid_date($vaccinationDate) ||
            ($nextDate !== null && !access_valid_date($nextDate)) ||
            !in_array($status, ['scheduled','administered','cancelled'], true) ||
            !access_veterinarian_has_patient($db, (int)$admin['id'], $petId)) {
            access_respond(422, 'Suriin ang patient, vaccine, dates, dosage, batch number, at status.');
        }
        if ($consultationId !== null) {
            $consultation = $db->prepare(
                'SELECT id FROM clinical_consultations WHERE id=? AND pet_id=? AND veterinarian_id=?'
            );
            $consultation->bind_param('iii', $consultationId, $petId, $admin['id']);
            $consultation->execute();
            if (!$consultation->get_result()->fetch_assoc()) {
                access_respond(422, 'Hindi tumutugma ang consultation sa patient.');
            }
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'vaccination_records', $id, (int)$admin['id'])) {
                access_respond(404, 'Hindi matagpuan ang vaccination record.');
            }
            $statement = $db->prepare(
                'UPDATE vaccination_records SET pet_id=?,consultation_id=?,vaccine_name=?,vaccine_type=?,
                 vaccination_date=?,dosage=?,lot_number=?,administered_by=?,next_vaccination_date=?,
                 vaccination_status=?,notes=? WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iisssssssssii',
                $petId,$consultationId,$name,$type,$vaccinationDate,$dosage,$lot,$administeredBy,
                $nextDate,$status,$notes,$id,$admin['id']
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO vaccination_records
                 (pet_id,consultation_id,veterinarian_id,vaccine_name,vaccine_type,vaccination_date,
                  dosage,lot_number,administered_by,next_vaccination_date,vaccination_status,notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiisssssssss',
                $petId,$consultationId,$admin['id'],$name,$type,$vaccinationDate,$dosage,$lot,
                $administeredBy,$nextDate,$status,$notes
            );
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], $isUpdate ? 'vaccination_record_updated' : 'vaccination_record_created');
        if ($status === 'administered' || $nextDate !== null) {
            access_clinical_notice(
                $db,
                $petId,
                $status === 'administered' ? 'Vaccination record updated' : 'Vaccination reminder scheduled',
                $nextDate !== null
                    ? "A vaccination record for your pet has been saved. Next vaccination: {$nextDate}."
                    : 'A vaccination record for your pet has been saved. Sign in to view the history.',
                (int)$admin['id']
            );
        }
        access_respond(200, 'Na-save ang vaccination record.');
    }

    if ($action === 'prescription-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring gumawa o mag-update ng prescription.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $name = trim((string)($input['medication_name'] ?? ''));
        $type = trim((string)($input['medication_type'] ?? ''));
        $dosage = trim((string)($input['dosage'] ?? ''));
        $frequency = trim((string)($input['frequency'] ?? ''));
        $duration = trim((string)($input['duration'] ?? ''));
        $quantity = trim((string)($input['quantity'] ?? ''));
        $instructions = trim((string)($input['administration_instructions'] ?? ''));
        $date = trim((string)($input['prescription_date'] ?? ''));
        $status = (string)($input['prescription_status'] ?? 'issued');
        if (!$petId || $name === '' || strlen($name) > 180 || strlen($type) > 120 ||
            $dosage === '' || strlen($dosage) > 120 || $frequency === '' || strlen($frequency) > 120 ||
            $duration === '' || strlen($duration) > 120 || strlen($quantity) > 80 ||
            !access_valid_date($date) || strlen($instructions) > 10000 ||
            !in_array($status, ['issued','completed','cancelled'], true) ||
            !access_veterinarian_has_patient($db, (int)$admin['id'], $petId)) {
            access_respond(422, 'Suriin ang patient, medication details, prescription date, at status.');
        }
        if ($consultationId !== null) {
            $consultation = $db->prepare(
                'SELECT id FROM clinical_consultations WHERE id=? AND pet_id=? AND veterinarian_id=?'
            );
            $consultation->bind_param('iii', $consultationId, $petId, $admin['id']);
            $consultation->execute();
            if (!$consultation->get_result()->fetch_assoc()) {
                access_respond(422, 'Hindi tumutugma ang consultation sa patient.');
            }
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'prescriptions', $id, (int)$admin['id'])) {
                access_respond(404, 'Hindi matagpuan ang prescription record.');
            }
            $statement = $db->prepare(
                'UPDATE prescriptions SET pet_id=?,consultation_id=?,medication_name=?,medication_type=?,
                 dosage=?,frequency=?,duration=?,quantity=?,administration_instructions=?,prescription_date=?,
                 prescription_status=? WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iisssssssssii',
                $petId,$consultationId,$name,$type,$dosage,$frequency,$duration,$quantity,
                $instructions,$date,$status,$id,$admin['id']
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO prescriptions
                 (pet_id,consultation_id,veterinarian_id,medication_name,medication_type,dosage,frequency,
                  duration,quantity,administration_instructions,prescription_date,prescription_status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiisssssssss',
                $petId,$consultationId,$admin['id'],$name,$type,$dosage,$frequency,$duration,
                $quantity,$instructions,$date,$status
            );
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], $isUpdate ? 'prescription_updated' : 'prescription_created');
        access_clinical_notice(
            $db,
            $petId,
            'Pet prescription updated',
            'A veterinarian created or updated a prescription for your pet. Sign in to review it.',
            (int)$admin['id']
        );
        access_respond(200, 'Na-save ang prescription.');
    }

    if ($action === 'medical-certificate-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-isyu ng medical certificate.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $type = trim((string)($input['certificate_type'] ?? ''));
        $examinationDate = trim((string)($input['examination_date'] ?? ''));
        $findings = trim((string)($input['medical_findings'] ?? ''));
        $diagnosis = trim((string)($input['diagnosis'] ?? ''));
        $vaccinationStatus = trim((string)($input['vaccination_status'] ?? ''));
        $certificateDate = trim((string)($input['certificate_date'] ?? date('Y-m-d')));
        $remarks = trim((string)($input['certificate_remarks'] ?? ''));
        $status = (string)($input['certificate_status'] ?? 'issued');
        if (!$petId || $type === '' || strlen($type) > 120 ||
            !access_valid_date($examinationDate) || !access_valid_date($certificateDate) ||
            strlen($vaccinationStatus) > 180 || strlen($findings) > 10000 ||
            strlen($diagnosis) > 10000 || strlen($remarks) > 10000 ||
            !in_array($status, ['issued','revoked'], true) ||
            !access_veterinarian_has_patient($db, (int)$admin['id'], $petId)) {
            access_respond(422, 'Suriin ang patient, certificate type, dates, findings, at status.');
        }
        if ($consultationId !== null) {
            $consultation = $db->prepare(
                'SELECT id FROM clinical_consultations WHERE id=? AND pet_id=? AND veterinarian_id=?'
            );
            $consultation->bind_param('iii', $consultationId, $petId, $admin['id']);
            $consultation->execute();
            if (!$consultation->get_result()->fetch_assoc()) {
                access_respond(422, 'Hindi tumutugma ang consultation sa patient.');
            }
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'medical_certificates', $id, (int)$admin['id'])) {
                access_respond(404, 'Hindi matagpuan ang medical certificate.');
            }
            $statement = $db->prepare(
                'UPDATE medical_certificates SET pet_id=?,consultation_id=?,certificate_type=?,
                 examination_date=?,medical_findings=?,diagnosis=?,vaccination_status=?,certificate_date=?,
                 certificate_remarks=?,certificate_status=? WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iissssssssii',
                $petId,$consultationId,$type,$examinationDate,$findings,$diagnosis,$vaccinationStatus,
                $certificateDate,$remarks,$status,$id,$admin['id']
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO medical_certificates
                 (pet_id,consultation_id,veterinarian_id,certificate_type,examination_date,
                  medical_findings,diagnosis,vaccination_status,certificate_date,certificate_remarks,certificate_status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiissssssss',
                $petId,$consultationId,$admin['id'],$type,$examinationDate,$findings,$diagnosis,
                $vaccinationStatus,$certificateDate,$remarks,$status
            );
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], $isUpdate
            ? ($status === 'issued' ? 'medical_certificate_updated' : 'medical_certificate_revoked')
            : ($status === 'issued' ? 'medical_certificate_issued' : 'medical_certificate_revoked'));
        if ($status === 'issued') {
            access_clinical_notice(
                $db,
                $petId,
                'Medical certificate issued',
                'A veterinarian issued a medical certificate for your pet. Sign in to view your medical records.',
                (int)$admin['id']
            );
        }
        access_respond(200, $status === 'issued' ? 'Na-isyu ang medical certificate.' : 'Na-revoke ang medical certificate.');
    }

    if ($action === 'follow-up-save') {
        access_check_csrf();
        if ($admin['role'] !== 'veterinarian') {
            access_respond(403, 'Veterinarian lang ang maaaring mag-schedule ng follow-up.');
        }
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $isUpdate = $id > 0;
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $consultationId = filter_var($input['consultation_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $previousDiagnosis = trim((string)($input['previous_diagnosis'] ?? ''));
        $previousTreatment = trim((string)($input['previous_treatment'] ?? ''));
        $date = str_replace('T', ' ', trim((string)($input['follow_up_date'] ?? '')));
        if (strlen($date) === 16) $date .= ':00';
        $instructions = trim((string)($input['follow_up_instructions'] ?? ''));
        $status = (string)($input['follow_up_status'] ?? 'pending');
        $progress = trim((string)($input['patient_progress'] ?? ''));
        $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
        if (!$petId || !access_valid_datetime($date) || $instructions === '' ||
            strlen($instructions) > 10000 || strlen($previousDiagnosis) > 10000 ||
            strlen($previousTreatment) > 10000 || strlen($progress) > 10000 ||
            !in_array($status, ['pending','completed','cancelled'], true) ||
            !access_veterinarian_has_patient($db, (int)$admin['id'], $petId)) {
            access_respond(422, 'Suriin ang assigned patient, follow-up schedule, instructions, at status.');
        }
        if ($consultationId !== null) {
            $consultation = $db->prepare(
                'SELECT id FROM clinical_consultations WHERE id=? AND pet_id=? AND veterinarian_id=?'
            );
            $consultation->bind_param('iii', $consultationId, $petId, $admin['id']);
            $consultation->execute();
            if (!$consultation->get_result()->fetch_assoc()) {
                access_respond(422, 'Hindi tumutugma ang consultation sa patient.');
            }
        }
        if ($id > 0) {
            if (!access_veterinarian_owns_record($db, 'follow_up_records', $id, (int)$admin['id'])) {
                access_respond(404, 'Hindi matagpuan ang follow-up record.');
            }
            $statement = $db->prepare(
                'UPDATE follow_up_records SET pet_id=?,consultation_id=?,previous_diagnosis=?,
                 previous_treatment=?,follow_up_date=?,follow_up_instructions=?,follow_up_status=?,
                 patient_progress=?,completed_at=? WHERE id=? AND veterinarian_id=?'
            );
            $statement->bind_param(
                'iisssssssii',
                $petId,$consultationId,$previousDiagnosis,$previousTreatment,$date,$instructions,
                $status,$progress,$completedAt,$id,$admin['id']
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO follow_up_records
                 (pet_id,consultation_id,veterinarian_id,previous_diagnosis,previous_treatment,
                  follow_up_date,follow_up_instructions,follow_up_status,patient_progress,completed_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->bind_param(
                'iiisssssss',
                $petId,$consultationId,$admin['id'],$previousDiagnosis,$previousTreatment,
                $date,$instructions,$status,$progress,$completedAt
            );
        }
        $statement->execute();
        access_audit($db, (int)$admin['id'], $isUpdate ? 'follow_up_updated' : 'follow_up_scheduled');
        if ($status === 'pending') {
            access_clinical_notice(
                $db,
                $petId,
                'Pet follow-up scheduled',
                'A follow-up for your pet is scheduled for ' . $date . '. Sign in to review the instructions.',
                (int)$admin['id']
            );
        }
        access_respond(200, $status === 'completed' ? 'Na-update ang follow-up progress.' : 'Na-save ang follow-up schedule.');
    }

    if ($action === 'notifications-list') {
        $result = $db->query(
            'SELECT n.id,n.audience_role,n.title,n.message,n.created_at,
                    u.full_name AS created_by_name,c.full_name AS recipient_name
             FROM clinic_notifications n JOIN admin_users u ON u.id=n.created_by
             LEFT JOIN clients c ON c.id=n.recipient_client_id
             ORDER BY n.created_at DESC LIMIT 200'
        );
        access_respond(200, 'Notifications loaded.', ['notifications' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'notification-send') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin', 'staff'], true)) {
            access_respond(403, 'Hindi ka maaaring magpadala ng clinic notification.');
        }
        $title = trim((string)($input['title'] ?? ''));
        $message = trim((string)($input['message'] ?? ''));
        $audience = (string)($input['audience_role'] ?? 'all');
        $recipientClientId = filter_var($input['recipient_client_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        if ($title === '' || strlen($title) > 180 || $message === '' ||
            !in_array($audience, ['all','client','admin','staff','veterinarian'], true) ||
            ($admin['role'] === 'staff' && ($audience !== 'client' || !$recipientClientId)) ||
            ($recipientClientId !== null && $audience !== 'client')) {
            access_respond(422, 'Ilagay ang title, message, at valid na audience.');
        }
        if ($recipientClientId !== null) {
            $clientCheck = $db->prepare('SELECT id FROM clients WHERE id=? AND is_active=1');
            $clientCheck->bind_param('i', $recipientClientId);
            $clientCheck->execute();
            if (!$clientCheck->get_result()->fetch_assoc()) {
                access_respond(404, 'Hindi matagpuan ang active client.');
            }
        }
        $statement = $db->prepare(
            'INSERT INTO clinic_notifications (audience_role,recipient_client_id,title,message,created_by)
             VALUES (?,?,?,?,?)'
        );
        $statement->bind_param('sissi', $audience, $recipientClientId, $title, $message, $admin['id']);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'announcement_sent');
        access_respond(201, 'Naipadala ang announcement.');
    }

    if ($action === 'settings-list') {
        $result = $db->query('SELECT setting_key,setting_value,updated_at FROM clinic_settings ORDER BY setting_key');
        access_respond(200, 'Settings loaded.', ['settings' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'settings-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbago ng system settings.');
        }
        $settings = $input['settings'] ?? null;
        if (!is_array($settings)) {
            access_respond(422, 'Hindi valid ang system settings.');
        }
        $statement = $db->prepare(
            'INSERT INTO clinic_settings (setting_key,setting_value,updated_by) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)'
        );
        foreach ($settings as $key => $value) {
            if (!in_array($key, [
                'clinic_name','clinic_address','clinic_contact','operating_hours',
                'appointment_advance_days','reservation_settings','notification_settings',
                'password_security_settings','maintenance_mode',
            ], true) || !is_string($value)) {
                access_respond(422, 'May hindi valid na system setting.');
            }
            $statement->bind_param('ssi', $key, $value, $admin['id']);
            $statement->execute();
        }
        access_audit($db, (int)$admin['id'], 'settings_updated');
        access_respond(200, 'Na-save ang system settings.');
    }

    if ($action === 'audit-list') {
        $result = $db->query(
            'SELECT l.id,l.action,l.request_id,l.created_at,u.full_name,u.email,u.role
             FROM admin_audit_logs l LEFT JOIN admin_users u ON u.id=l.admin_id
             ORDER BY l.created_at DESC LIMIT 500'
        );
        access_respond(200, 'Audit logs loaded.', ['logs' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'permissions-list') {
        $result = $db->query('SELECT role_name,module_key,can_view,can_manage FROM role_permissions ORDER BY role_name,module_key');
        access_respond(200, 'Role permissions loaded.', ['permissions' => $result->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'permission-save') {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin', 'super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbago ng role permissions.');
        }
        $role = (string)($input['role_name'] ?? '');
        $module = trim((string)($input['module_key'] ?? ''));
        $view = filter_var($input['can_view'] ?? null, FILTER_VALIDATE_INT);
        $manage = filter_var($input['can_manage'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($role, ['admin','staff','veterinarian','client'], true) || $module === '' ||
            !in_array($view,[0,1],true) || !in_array($manage,[0,1],true) ||
            ($manage === 1 && $view !== 1)) {
            access_respond(422, 'Hindi valid ang permission values.');
        }
        $statement = $db->prepare(
            'INSERT INTO role_permissions (role_name,module_key,can_view,can_manage) VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE can_view=VALUES(can_view),can_manage=VALUES(can_manage)'
        );
        $statement->bind_param('ssii', $role, $module, $view, $manage);
        $statement->execute();
        access_audit($db, (int)$admin['id'], 'role_permission_updated');
        access_respond(200, 'Na-save ang module permission.');
    }

    if ($action === 'logout') {
        access_check_csrf();
        $_SESSION = [];
        session_destroy();
        access_respond(200, 'Naka-log out na.');
    }

    if ($action === 'list') {
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring tumingin ng access requests.');
        }
        $result = $db->query(
            "SELECT id, account_type, full_name, email, phone, address, created_at, status,
                    email_verified_at
             FROM access_requests WHERE status = 'pending' ORDER BY created_at ASC"
        );
        access_respond(200, 'Access requests loaded.', [
            'requests' => $result->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        access_check_csrf();
        if (!in_array($admin['role'], ['admin','super_admin'], true)) {
            access_respond(403, 'Admin lang ang maaaring magbigay ng final approval o rejection.');
        }
        $requestId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $reviewNote = trim((string)($input['reason'] ?? ''));
        if (!$requestId || $requestId < 1) {
            access_respond(422, 'Hindi valid ang request ID.');
        }
        if ($action === 'reject' && ($reviewNote === '' || strlen($reviewNote) > 500)) {
            access_respond(422, 'Maglagay ng dahilan sa pagtanggi (hanggang 500 character).');
        }

        $db->begin_transaction();
        $transactionActive = true;
        try {
            $statement = $db->prepare(
                "SELECT id, status, account_type, full_name, email, phone, address,
                        password_hash, email_verified_at
                FROM access_requests WHERE id = ? AND status = 'pending' FOR UPDATE"
            );
            $statement->bind_param('i', $requestId);
            $statement->execute();
            $request = $statement->get_result()->fetch_assoc();
            if (!$request) {
                $db->rollback();
                $transactionActive = false;
                access_respond(409, 'Hindi na pending ang request na ito o hindi na ito matagpuan.');
            }
            $reviewStatus = $request['status'];

            $status = $action === 'approve' ? 'approved' : 'rejected';
            if ($action === 'approve') {
                foreach (['clients', 'admin_users'] as $table) {
                    $statement = $db->prepare("SELECT id FROM {$table} WHERE email = ? LIMIT 1");
                    $statement->bind_param('s', $request['email']);
                    $statement->execute();
                    if ($statement->get_result()->fetch_assoc()) {
                        $db->rollback();
                        $transactionActive = false;
                        access_respond(409, 'May account na para sa email na ito.');
                    }
                }

                if ($request['account_type'] === 'client') {
                    $statement = $db->prepare(
                        'INSERT INTO clients (full_name, email, phone, address, password_hash, is_active)
                         VALUES (?, ?, ?, ?, ?, 1)'
                    );
                    $statement->bind_param(
                        'sssss',
                        $request['full_name'],
                        $request['email'],
                        $request['phone'],
                        $request['address'],
                        $request['password_hash']
                    );
                } else {
                    $statement = $db->prepare(
                        'INSERT INTO admin_users (full_name, email, password_hash, role)
                         VALUES (?, ?, ?, ?)'
                    );
                    $statement->bind_param(
                        'ssss',
                        $request['full_name'],
                        $request['email'],
                        $request['password_hash'],
                        $request['account_type']
                    );
                }
                $statement->execute();
            }

            $statement = $db->prepare(
                'UPDATE access_requests SET status = ?, review_note = ?, reviewed_by = ?,
                 reviewed_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
            );
            $statement->bind_param('ssiis', $status, $reviewNote, $admin['id'], $requestId, $reviewStatus);
            $statement->execute();

            $statement = $db->prepare(
                'INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, ?)'
            );
            $statement->bind_param('isi', $admin['id'], $action, $requestId);
            $statement->execute();
            $db->commit();
            $transactionActive = false;

            try {
                nvp_send_access_decision_email(
                    (string)$request['email'],
                    (string)$request['full_name'],
                    (string)$request['account_type'],
                    $status,
                    $reviewNote
                );
            } catch (RuntimeException $exception) {
                error_log('NVP access decision email failed: ' . $exception->getMessage());
                access_respond(502, $status === 'approved'
                    ? 'Naaprubahan ang account, pero hindi naipadala ang email notification. Suriin ang email configuration.'
                    : 'Tinanggihan ang request, pero hindi naipadala ang email notification. Suriin ang email configuration.');
            }

            access_respond(200, $action === 'approve'
                ? 'Naaprubahan ang account at naipasa sa mail server ang email notification.'
                : 'Tinanggihan ang request at naipasa sa mail server ang email notification.', [
                'reason' => $reviewNote,
            ]);
        } catch (mysqli_sql_exception $exception) {
            if ($transactionActive) {
                $db->rollback();
                $transactionActive = false;
            }
            throw $exception;
        }
    }

    access_respond(400, 'Hindi kinikilala ang admin request.');
} catch (mysqli_sql_exception $exception) {
    if ($transactionActive) {
        $db->rollback();
    }
    error_log('NVP clinic access portal database error: ' . $exception->getMessage());
    if (in_array((int)$exception->getCode(), [1054, 1146], true)) {
        access_respond(503, 'Hindi pa updated ang access database. Ilapat ang registration changes mula sa api/admin_modules.sql.');
    }
    if ((int)$exception->getCode() === 1062) {
        access_respond(409, 'May account na para sa email na ito.');
    }
    access_respond(500, 'Hindi makumpleto ang admin request. Tiyaking na-set up ang database.');
}
