<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(
        ['message' => $message] + $extra,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function character_count(string $value): int
{
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? 0 : $count;
}

function client_check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || $stored === '' || !hash_equals($stored, $sent)) {
        respond(403, 'Nag-expire ang security check. Mag-login muli.');
    }
}

function client_notify(mysqli $db, int $clientId, string $category, string $title, string $message): void
{
    $statement = $db->prepare(
        'INSERT INTO client_activity_notifications (client_id,category,title,message) VALUES (?,?,?,?)'
    );
    $statement->bind_param('isss', $clientId, $category, $title, $message);
    $statement->execute();
}

function client_triage_result(array $flags): array
{
    $redFlags = [
        'breathing_difficulty' => 'Difficulty breathing',
        'collapse_unresponsive' => 'Collapse or unresponsiveness',
        'seizure' => 'Seizure',
        'uncontrolled_bleeding' => 'Uncontrolled bleeding',
        'suspected_poisoning' => 'Possible poisoning',
        'major_trauma' => 'Major injury or trauma',
        'unable_to_urinate' => 'Unable to urinate',
        'pale_blue_gums' => 'Pale or blue gums',
    ];
    $urgentFlags = [
        'repeated_vomiting' => 'Repeated vomiting',
        'bloody_diarrhea' => 'Blood in stool',
        'not_eating' => 'Not eating',
        'significant_pain' => 'Significant pain',
        'eye_injury' => 'Eye injury',
        'unable_to_bear_weight' => 'Unable to bear weight',
        'marked_lethargy' => 'Marked lethargy',
        'rapid_worsening' => 'Symptoms rapidly worsening',
    ];
    foreach ($flags as $flag) {
        if (!is_string($flag) || (!isset($redFlags[$flag]) && !isset($urgentFlags[$flag]))) {
            respond(422, 'May hindi kinikilalang symptom flag. I-refresh ang page at subukan muli.');
        }
    }
    $selectedRed = array_values(array_intersect_key($redFlags, array_flip($flags)));
    $selectedUrgent = array_values(array_intersect_key($urgentFlags, array_flip($flags)));
    if ($selectedRed) {
        return [
            'classification' => 'red',
            'flags' => array_merge($selectedRed, $selectedUrgent),
            'recommendation' => 'Possible emergency. Do not wait for an online response or a routine appointment. Contact the clinic immediately or go to the nearest emergency veterinarian.',
        ];
    }
    if ($selectedUrgent) {
        return [
            'classification' => 'yellow',
            'flags' => $selectedUrgent,
            'recommendation' => 'Urgent veterinary review is recommended. Choose the earliest available appointment and contact the clinic today if symptoms worsen.',
        ];
    }
    return [
        'classification' => 'green',
        'flags' => [],
        'recommendation' => 'No listed emergency warning was selected. This screening is not a diagnosis; arrange routine veterinary care and contact a veterinarian if symptoms worsen or you are unsure.',
    ];
}

function client_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function client_valid_datetime(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d H:i:s') === $value;
}

function client_picture_url(string $value): bool
{
    if ($value === '') {
        return true;
    }
    if (strlen($value) > 500) {
        return false;
    }
    $parts = parse_url($value);
    return is_array($parts) && isset($parts['scheme'], $parts['host']) &&
        strtolower($parts['scheme']) === 'https' && !isset($parts['user'], $parts['pass']);
}

function client_booking_hours(mysqli $db): array
{
    $settings = $db->query(
        "SELECT setting_key,setting_value FROM clinic_settings
         WHERE setting_key IN ('operating_hours','appointment_advance_days')"
    )->fetch_all(MYSQLI_ASSOC);
    $values = [];
    foreach ($settings as $setting) {
        $values[$setting['setting_key']] = $setting['setting_value'];
    }
    $hours = (string)($values['operating_hours'] ?? 'Monday-Saturday: 8:00 AM-5:00 PM');
    $openMinutes = 8 * 60;
    $closeMinutes = 17 * 60;
    if (preg_match('/(\d{1,2}:\d{2}\s*[AP]M)\s*-\s*(\d{1,2}:\d{2}\s*[AP]M)/i', $hours, $match)) {
        $open = DateTimeImmutable::createFromFormat('g:i A', strtoupper(trim($match[1])));
        $close = DateTimeImmutable::createFromFormat('g:i A', strtoupper(trim($match[2])));
        if ($open && $close) {
            $openMinutes = ((int)$open->format('H')) * 60 + (int)$open->format('i');
            $closeMinutes = ((int)$close->format('H')) * 60 + (int)$close->format('i');
        }
    }
    $days = preg_match('/Monday\s*-\s*Friday/i', $hours) ? [1,2,3,4,5]
        : (preg_match('/Daily|Sunday\s*-\s*Saturday/i', $hours) ? [0,1,2,3,4,5,6] : [1,2,3,4,5,6]);
    $advanceDays = filter_var($values['appointment_advance_days'] ?? 30, FILTER_VALIDATE_INT);
    return [
        'open_minutes' => $openMinutes,
        'close_minutes' => $closeMinutes,
        'days' => $days,
        'advance_days' => $advanceDays === false ? 30 : max(1, min(180, $advanceDays)),
    ];
}

function client_datetime_is_open(string $value, array $hours): bool
{
    if (!client_valid_datetime($value)) {
        return false;
    }
    $date = new DateTimeImmutable($value);
    $minute = ((int)$date->format('H')) * 60 + (int)$date->format('i');
    return in_array((int)$date->format('w'), $hours['days'], true) &&
        $minute >= $hours['open_minutes'] && $minute < $hours['close_minutes'];
}

function client_slot_available(
    mysqli $db,
    string $slotStart,
    string $slotEnd,
    int $veterinarianId
): bool {
    $statement = $db->prepare(
        "SELECT a.id FROM appointments a LEFT JOIN services s ON s.id=a.service_id
         WHERE (a.veterinarian_id=? OR a.veterinarian_id IS NULL)
           AND a.status IN ('pending','approved')
           AND a.appointment_at<? AND TIMESTAMPADD(MINUTE,COALESCE(s.duration_minutes,30),a.appointment_at)>?
         LIMIT 1"
    );
    $statement->bind_param('iss', $veterinarianId, $slotEnd, $slotStart);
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

function client_appointment_slots(
    mysqli $db,
    string $date,
    int $serviceId,
    ?int $veterinarianId,
    bool $respondOnInvalid = true
): ?array
{
    if (!client_valid_date($date)) {
        if ($respondOnInvalid) {
            respond(422, 'Pumili ng valid na appointment date.');
        }
        return null;
    }
    $hours = client_booking_hours($db);
    $targetDay = new DateTimeImmutable($date . ' 00:00:00');
    $today = new DateTimeImmutable('today');
    if ($targetDay < $today || $targetDay > $today->modify('+' . $hours['advance_days'] . ' days') ||
        !in_array((int)$targetDay->format('w'), $hours['days'], true)) {
        return [];
    }
    $service = $db->prepare('SELECT duration_minutes FROM services WHERE id=? AND is_available=1');
    $service->bind_param('i', $serviceId);
    $service->execute();
    $serviceRow = $service->get_result()->fetch_assoc();
    if (!$serviceRow) {
        if ($respondOnInvalid) {
            respond(422, 'Pumili ng available clinic service.');
        }
        return null;
    }
    $duration = max(15, (int)$serviceRow['duration_minutes']);
    if ($veterinarianId !== null) {
        $vet = $db->prepare("SELECT id FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1");
        $vet->bind_param('i', $veterinarianId);
        $vet->execute();
        if (!$vet->get_result()->fetch_assoc()) {
            if ($respondOnInvalid) {
                respond(422, 'Pumili ng active veterinarian.');
            }
            return null;
        }
        $veterinarianIds = [$veterinarianId];
    } else {
        $veterinarianIds = array_map(
            static fn(array $row): int => (int)$row['id'],
            $db->query("SELECT id FROM admin_users WHERE role='veterinarian' AND is_active=1")->fetch_all(MYSQLI_ASSOC)
        );
    }
    $slots = [];
    $now = new DateTimeImmutable();
    for ($minute = $hours['open_minutes']; $minute + $duration <= $hours['close_minutes']; $minute += 30) {
        $start = $targetDay->setTime(intdiv($minute, 60), $minute % 60);
        $end = $start->modify('+' . $duration . ' minutes');
        if ($start <= $now) {
            continue;
        }
        foreach ($veterinarianIds as $candidateVet) {
            if (client_slot_available($db, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $candidateVet)) {
                $slots[] = $start->format('H:i');
                break;
            }
        }
    }
    return $slots;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'Hindi suportado ang request na ito.');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(400, 'Hindi nabasa ang ipinadalang impormasyon.');
}

if (!in_array($input['action'] ?? null, [
    'register','login','me','logout','application-status','resend-verification',
    'notifications','notification-read','clinical-records',
    'dashboard','pets-list','pet-save','booking-options','appointment-slots','appointment-create','triage-assess',
    'appointments-list','appointment-cancel','appointment-reschedule-request','services-list',
    'reservation-create','reservations-list','reservation-cancel','payments-list',
    'profile','profile-update','password-change',
], true)) {
    respond(400, 'Hindi kinikilala ang request.');
}

$sessionPath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')));
session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim($sessionPath, '/') . '/',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
ini_set('session.use_strict_mode', '1');
session_start();

$db = null;
$inTransaction = false;

try {
    $db = clinic_db();
    $action = (string)$input['action'];
    $clientActions = [
        'notifications','notification-read','clinical-records','dashboard','pets-list','pet-save',
        'booking-options','appointment-slots','appointment-create','triage-assess','appointments-list',
        'appointment-cancel','appointment-reschedule-request','services-list',
        'reservation-create','reservations-list','reservation-cancel','payments-list',
        'profile','profile-update','password-change',
    ];

    if ($action === 'application-status') {
        $requestId = (int)($_SESSION['pending_request_id'] ?? 0);
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $stored = $_SESSION['csrf_token'] ?? '';
        if (
            $requestId < 1 ||
            !is_string($sent) ||
            $stored === '' ||
            !hash_equals($stored, $sent)
        ) {
            respond(401, 'Mag-login muli para tingnan ang status ng registration.');
        }

        $statement = $db->prepare(
            'SELECT account_type, full_name, status, email_verified_at, review_note
             FROM access_requests WHERE id = ? LIMIT 1'
        );
        $statement->bind_param('i', $requestId);
        $statement->execute();
        $application = $statement->get_result()->fetch_assoc();
        if (!$application || !$application['email_verified_at']) {
            $_SESSION = [];
            session_destroy();
            respond(401, 'Hindi na available ang registration request na ito.');
        }

        respond(200, 'Registration status loaded.', [
            'application' => $application,
            'csrf' => $stored,
        ]);
    }

    $clientId = (int)($_SESSION['client_id'] ?? 0);
    if (in_array($action, $clientActions, true)) {
        if ($clientId < 1) {
            respond(401, 'Kailangan munang mag-client login.');
        }
        $active = $db->prepare('SELECT id FROM clients WHERE id=? AND is_active=1');
        $active->bind_param('i', $clientId);
        $active->execute();
        if (!$active->get_result()->fetch_assoc()) {
            respond(401, 'Hindi aktibo ang client account na ito.');
        }
    }

    if ($action === 'me') {
        $clientId = (int)($_SESSION['client_id'] ?? 0);
        $statement = $db->prepare(
            'SELECT id,full_name,email FROM clients WHERE id=? AND is_active=1 LIMIT 1'
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        $client = $statement->get_result()->fetch_assoc();
        if (!$client) {
            $_SESSION = [];
            session_destroy();
            respond(401, 'Kailangan munang mag-client login.');
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        respond(200, 'Active client session.', [
            'client' => $client,
            'csrf' => $_SESSION['csrf_token'],
        ]);
    }

    if ($action === 'logout') {
        $clientId = (int)($_SESSION['client_id'] ?? 0);
        $pendingRequestId = (int)($_SESSION['pending_request_id'] ?? 0);
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $stored = $_SESSION['csrf_token'] ?? '';
        if (
            ($clientId < 1 && $pendingRequestId < 1) ||
            !is_string($sent) ||
            $stored === '' ||
            !hash_equals($stored, $sent)
        ) {
            respond(403, 'Nag-expire ang security check. Mag-login muli.');
        }
        $_SESSION = [];
        session_destroy();
        respond(200, 'Naka-log out na.');
    }

    if ($action === 'notifications') {
        $reminderStatement = $db->prepare(
            "SELECT a.id,a.client_id,a.appointment_at,p.name AS pet_name
             FROM appointments a JOIN pets p ON p.id=a.pet_id
             WHERE a.client_id=? AND a.status='approved'
               AND a.appointment_at BETWEEN CURRENT_TIMESTAMP AND DATE_ADD(CURRENT_TIMESTAMP,INTERVAL 24 HOUR)
               AND NOT EXISTS (
                 SELECT 1 FROM client_activity_notifications n
                 WHERE n.client_id=a.client_id AND n.category='appointment_reminder'
                   AND n.title=CONCAT('Appointment reminder #',a.id)
               )"
        );
        $reminderStatement->bind_param('i', $clientId);
        $reminderStatement->execute();
        foreach ($reminderStatement->get_result()->fetch_all(MYSQLI_ASSOC) as $reminder) {
            client_notify(
                $db,
                $clientId,
                'appointment_reminder',
                'Appointment reminder #' . $reminder['id'],
                "Reminder: {$reminder['pet_name']} has an approved appointment at {$reminder['appointment_at']}."
            );
        }
        $reminderStatement = $db->prepare(
            "SELECT v.id,v.vaccine_name,v.next_vaccination_date,p.name AS pet_name
             FROM vaccination_records v JOIN pets p ON p.id=v.pet_id
             WHERE p.owner_id=? AND v.next_vaccination_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)
               AND v.vaccination_status<>'cancelled'
               AND NOT EXISTS (
                 SELECT 1 FROM client_activity_notifications n
                 WHERE n.client_id=p.owner_id AND n.category='vaccination_reminder'
                   AND n.title=CONCAT('Vaccination reminder #',v.id)
               )"
        );
        $reminderStatement->bind_param('i', $clientId);
        $reminderStatement->execute();
        foreach ($reminderStatement->get_result()->fetch_all(MYSQLI_ASSOC) as $reminder) {
            client_notify(
                $db,
                $clientId,
                'vaccination_reminder',
                'Vaccination reminder #' . $reminder['id'],
                "Reminder: {$reminder['pet_name']} has a {$reminder['vaccine_name']} vaccination due on {$reminder['next_vaccination_date']}."
            );
        }
        $statement = $db->prepare(
            "SELECT n.id,'clinic' AS source,n.title,n.message,n.created_at,
                    CASE WHEN r.notification_id IS NULL THEN 0 ELSE 1 END AS is_read,
                    'clinic' AS category
             FROM clinic_notifications n
             LEFT JOIN client_notification_reads r ON r.notification_id=n.id AND r.client_id=?
             WHERE n.audience_role='all' OR n.recipient_client_id=?
                OR (n.audience_role='client' AND n.recipient_client_id IS NULL)
             UNION ALL
             SELECT n.id,'activity' AS source,n.title,n.message,n.created_at,
                    IF(n.read_at IS NULL,0,1) AS is_read,n.category
             FROM client_activity_notifications n WHERE n.client_id=?
             ORDER BY created_at DESC LIMIT 100"
        );
        $statement->bind_param('iii', $clientId, $clientId, $clientId);
        $statement->execute();
        respond(200, 'Notifications loaded.', [
            'notifications' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
        ]);
    }

    if ($action === 'notification-read') {
        client_check_csrf();
        $notificationId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $source = (string)($input['source'] ?? '');
        if (!$notificationId || !in_array($source, ['clinic','activity'], true)) {
            respond(422, 'Hindi valid ang notification.');
        }
        if ($source === 'clinic') {
            $visible = $db->prepare(
                "SELECT id FROM clinic_notifications
                 WHERE id=? AND (audience_role='all' OR recipient_client_id=?
                    OR (audience_role='client' AND recipient_client_id IS NULL))"
            );
            $visible->bind_param('ii', $notificationId, $clientId);
            $visible->execute();
            if (!$visible->get_result()->fetch_assoc()) {
                respond(404, 'Hindi matagpuan ang notification.');
            }
            $statement = $db->prepare(
                'INSERT INTO client_notification_reads (client_id,notification_id) VALUES (?,?)
                 ON DUPLICATE KEY UPDATE read_at=CURRENT_TIMESTAMP'
            );
            $statement->bind_param('ii', $clientId, $notificationId);
        } else {
            $visible = $db->prepare(
                'SELECT id FROM client_activity_notifications WHERE id=? AND client_id=?'
            );
            $visible->bind_param('ii', $notificationId, $clientId);
            $visible->execute();
            if (!$visible->get_result()->fetch_assoc()) {
                respond(404, 'Hindi matagpuan ang notification.');
            }
            $statement = $db->prepare(
                'UPDATE client_activity_notifications SET read_at=COALESCE(read_at,CURRENT_TIMESTAMP)
                 WHERE id=? AND client_id=?'
            );
            $statement->bind_param('ii', $notificationId, $clientId);
        }
        $statement->execute();
        respond(200, 'Minarkahang nabasa ang notification.');
    }

    if ($action === 'clinical-records') {

        $queries = [
            'legacy_records' => [
                "SELECT m.id,m.consultation_at,m.diagnosis,m.treatment,m.prescribed_medication,
                        m.vaccination_history,p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM medical_records m JOIN pets p ON p.id=m.pet_id
                 JOIN admin_users v ON v.id=m.veterinarian_id
                 WHERE p.owner_id=? ORDER BY m.consultation_at DESC LIMIT 300",
            ],
            'consultations' => [
                "SELECT c.id,c.consultation_at,c.chief_complaint,c.presenting_symptoms,
                        c.physical_examination,c.body_temperature,c.weight_kg,c.heart_rate,
                        c.respiratory_rate,c.examination_findings,c.consultation_notes,c.status,
                        p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM clinical_consultations c JOIN pets p ON p.id=c.pet_id
                 JOIN admin_users v ON v.id=c.veterinarian_id
                 WHERE p.owner_id=? ORDER BY c.consultation_at DESC LIMIT 300",
            ],
            'diagnoses' => [
                "SELECT d.id,d.diagnosis_date,d.diagnosis_name,d.diagnosis_description,
                        d.disease_category,d.severity,d.diagnostic_notes,d.laboratory_results,
                        p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM clinical_diagnoses d JOIN clinical_consultations c ON c.id=d.consultation_id
                 JOIN pets p ON p.id=c.pet_id JOIN admin_users v ON v.id=d.veterinarian_id
                 WHERE p.owner_id=? ORDER BY d.diagnosis_date DESC LIMIT 300",
            ],
            'treatments' => [
                "SELECT t.id,t.treatment_date,t.treatment_type,t.treatment_description,
                        t.medical_procedures,t.medication_administered,t.dosage,
                        t.treatment_instructions,t.treatment_progress,t.treatment_status,
                        t.next_treatment_at,p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM clinical_treatments t JOIN clinical_consultations c ON c.id=t.consultation_id
                 JOIN pets p ON p.id=c.pet_id JOIN admin_users v ON v.id=t.veterinarian_id
                 WHERE p.owner_id=? ORDER BY t.treatment_date DESC LIMIT 300",
            ],
            'vaccinations' => [
                "SELECT r.id,r.vaccine_name,r.vaccine_type,r.vaccination_date,r.dosage,
                        r.lot_number,r.administered_by,r.next_vaccination_date,r.vaccination_status,r.notes,
                        p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM vaccination_records r JOIN pets p ON p.id=r.pet_id
                 JOIN admin_users v ON v.id=r.veterinarian_id
                 WHERE p.owner_id=? ORDER BY r.vaccination_date DESC LIMIT 300",
            ],
            'prescriptions' => [
                "SELECT r.id,r.medication_name,r.medication_type,r.dosage,r.frequency,r.duration,
                        r.quantity,r.administration_instructions,r.prescription_date,r.prescription_status,
                        p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM prescriptions r JOIN pets p ON p.id=r.pet_id
                 JOIN admin_users v ON v.id=r.veterinarian_id
                 WHERE p.owner_id=? ORDER BY r.prescription_date DESC LIMIT 300",
            ],
            'certificates' => [
                "SELECT r.id,r.certificate_type,r.examination_date,r.medical_findings,r.diagnosis,
                        r.vaccination_status,r.certificate_date,r.certificate_remarks,r.certificate_status,
                        p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM medical_certificates r JOIN pets p ON p.id=r.pet_id
                 JOIN admin_users v ON v.id=r.veterinarian_id
                 WHERE p.owner_id=? ORDER BY r.certificate_date DESC LIMIT 300",
            ],
            'follow_ups' => [
                "SELECT r.id,r.previous_diagnosis,r.previous_treatment,r.follow_up_date,
                        r.follow_up_instructions,r.follow_up_status,r.patient_progress,
                        r.completed_at,p.name AS pet_name,v.full_name AS veterinarian_name
                 FROM follow_up_records r JOIN pets p ON p.id=r.pet_id
                 JOIN admin_users v ON v.id=r.veterinarian_id
                 WHERE p.owner_id=? ORDER BY r.follow_up_date DESC LIMIT 300",
            ],
        ];
        $records = [];
        foreach ($queries as $key => [$sql]) {
            $statement = $db->prepare($sql);
            $statement->bind_param('i', $clientId);
            $statement->execute();
            $records[$key] = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        respond(200, 'Clinical records loaded.', ['clinical_records' => $records]);
    }

    if ($action === 'dashboard') {
        $count = static function (mysqli $db, string $sql, int $clientId): int {
            $statement = $db->prepare($sql);
            $statement->bind_param('i', $clientId);
            $statement->execute();
            return (int)$statement->get_result()->fetch_row()[0];
        };
        $counts = [
            'pets' => $count($db, 'SELECT COUNT(*) FROM pets WHERE owner_id=?', $clientId),
            'upcoming_appointments' => $count(
                $db,
                "SELECT COUNT(*) FROM appointments WHERE client_id=? AND appointment_at>=CURRENT_TIMESTAMP AND status IN ('pending','approved')",
                $clientId
            ),
            'pending_appointments' => $count($db, "SELECT COUNT(*) FROM appointments WHERE client_id=? AND status='pending'", $clientId),
            'approved_appointments' => $count(
                $db,
                "SELECT COUNT(*) FROM appointments WHERE client_id=? AND status='approved' AND appointment_at>=CURRENT_TIMESTAMP",
                $clientId
            ),
            'active_reservations' => $count(
                $db,
                "SELECT COUNT(*) FROM reservations WHERE client_id=? AND status IN ('pending','approved')",
                $clientId
            ),
            'pending_reservations' => $count($db, "SELECT COUNT(*) FROM reservations WHERE client_id=? AND status='pending'", $clientId),
            'medical_records' => $count(
                $db,
                'SELECT COUNT(*) FROM clinical_consultations c JOIN pets p ON p.id=c.pet_id WHERE p.owner_id=?',
                $clientId
            ),
            'upcoming_vaccinations' => $count(
                $db,
                "SELECT COUNT(*) FROM vaccination_records v JOIN pets p ON p.id=v.pet_id
                 WHERE p.owner_id=? AND v.next_vaccination_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)
                   AND v.vaccination_status<>'cancelled'",
                $clientId
            ),
        ];
        $statement = $db->prepare(
            "SELECT COUNT(*) FROM clinic_notifications n
             LEFT JOIN client_notification_reads r ON r.notification_id=n.id AND r.client_id=?
             WHERE r.notification_id IS NULL
               AND (n.audience_role='all' OR n.recipient_client_id=?
                    OR (n.audience_role='client' AND n.recipient_client_id IS NULL))"
        );
        $statement->bind_param('ii', $clientId, $clientId);
        $statement->execute();
        $clinicUnread = (int)$statement->get_result()->fetch_row()[0];
        $counts['unread_notifications'] = $clinicUnread + $count(
            $db,
            'SELECT COUNT(*) FROM client_activity_notifications WHERE client_id=? AND read_at IS NULL',
            $clientId
        );
        $statement = $db->prepare(
            "SELECT c.id,c.consultation_at,c.chief_complaint,c.examination_findings,
                    p.name AS pet_name,v.full_name AS veterinarian_name
             FROM clinical_consultations c JOIN pets p ON p.id=c.pet_id
             JOIN admin_users v ON v.id=c.veterinarian_id
             WHERE p.owner_id=? AND c.status='completed'
             ORDER BY c.consultation_at DESC LIMIT 5"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        $recentMedicalRecords = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement = $db->prepare(
            "SELECT id,activity,detail,created_at FROM (
               SELECT p.id,'Pet registered' AS activity,p.name AS detail,p.created_at
               FROM pets p WHERE p.owner_id=?
               UNION ALL
               SELECT a.id,CONCAT('Appointment ',a.status),pet.name,a.created_at
               FROM appointments a JOIN pets pet ON pet.id=a.pet_id WHERE a.client_id=?
               UNION ALL
               SELECT r.id,CONCAT('Reservation ',r.status),s.service_name,r.created_at
               FROM reservations r JOIN services s ON s.id=r.service_id WHERE r.client_id=?
               UNION ALL
               SELECT pay.id,CONCAT('Payment ',pay.status),COALESCE(s.service_name,'Clinic service'),pay.created_at
               FROM payments pay LEFT JOIN services s ON s.id=pay.service_id WHERE pay.client_id=?
             ) activity_log ORDER BY created_at DESC LIMIT 8"
        );
        $statement->bind_param('iiii', $clientId, $clientId, $clientId, $clientId);
        $statement->execute();
        $recentActivities = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement = $db->prepare(
            "SELECT v.id,v.vaccine_name,v.next_vaccination_date,v.vaccination_status,p.name AS pet_name
             FROM vaccination_records v JOIN pets p ON p.id=v.pet_id
             WHERE p.owner_id=? AND v.next_vaccination_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)
               AND v.vaccination_status<>'cancelled'
             ORDER BY v.next_vaccination_date LIMIT 5"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        respond(200, 'Client dashboard loaded.', [
            'counts' => $counts,
            'recent_medical_records' => $recentMedicalRecords,
            'upcoming_vaccinations' => $statement->get_result()->fetch_all(MYSQLI_ASSOC),
            'recent_activities' => $recentActivities,
        ]);
    }

    if ($action === 'pets-list') {
        $statement = $db->prepare(
            'SELECT id,name,species,breed,age_years,birthday,sex,color,weight_kg,
                   pet_picture_url,qr_token,description,created_at,updated_at
             FROM pets WHERE owner_id=? ORDER BY created_at DESC,id DESC'
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        respond(200, 'Pet profiles loaded.', ['pets' => $statement->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'pet-save') {
        client_check_csrf();
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string)($input['name'] ?? ''));
        $species = trim((string)($input['species'] ?? ''));
        $breed = trim((string)($input['breed'] ?? ''));
        $ageRaw = trim((string)($input['age_years'] ?? ''));
        $birthday = trim((string)($input['birthday'] ?? ''));
        $sex = (string)($input['sex'] ?? 'unknown');
        $color = trim((string)($input['color'] ?? ''));
        $weightRaw = trim((string)($input['weight_kg'] ?? ''));
        $picture = trim((string)($input['pet_picture_url'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $age = $ageRaw === '' ? null : filter_var($ageRaw, FILTER_VALIDATE_FLOAT);
        $weight = $weightRaw === '' ? null : filter_var($weightRaw, FILTER_VALIDATE_FLOAT);
        $birthdayValue = $birthday === '' ? null : $birthday;
        if ($name === '' || character_count($name) > 120 || $species === '' || character_count($species) > 80 ||
            character_count($breed) > 120 || character_count($color) > 80 ||
            !in_array($sex, ['male','female','unknown'], true) ||
            ($ageRaw !== '' && ($age === false || $age < 0 || $age > 99.9)) ||
            ($weightRaw !== '' && ($weight === false || $weight <= 0 || $weight > 9999)) ||
            ($birthday !== '' && !client_valid_date($birthday)) ||
            strlen($description) > 10000 || !client_picture_url($picture)) {
            respond(422, 'Suriin ang pangalan, animal type, breed, age, birthday, at picture URL.');
        }
        if ($id > 0) {
            $owned = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
            $owned->bind_param('ii', $id, $clientId);
            $owned->execute();
            if (!$owned->get_result()->fetch_assoc()) {
                respond(404, 'Hindi matagpuan ang pet profile mo.');
            }
            $statement = $db->prepare(
                'UPDATE pets SET name=?,species=?,breed=?,age_years=?,birthday=?,sex=?,color=?,
                 weight_kg=?,pet_picture_url=?,description=? WHERE id=? AND owner_id=?'
            );
            $statement->bind_param(
                'sssdsssdssii',
                $name,$species,$breed,$age,$birthdayValue,$sex,$color,$weight,$picture,$description,$id,$clientId
            );
        } else {
            $statement = $db->prepare(
                'INSERT INTO pets
                 (owner_id,name,species,breed,age_years,birthday,sex,color,weight_kg,pet_picture_url,description,qr_token)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $qrToken = bin2hex(random_bytes(32));
            $statement->bind_param(
                'isssdsssdsss',
                $clientId,$name,$species,$breed,$age,$birthdayValue,$sex,$color,$weight,$picture,$description,$qrToken
            );
        }
        $statement->execute();
        $petId = $id > 0 ? $id : (int)$db->insert_id;
        client_notify($db, $clientId, 'pet_profile', 'Pet profile saved', "The profile for {$name} was saved.");
        respond(200, 'Na-save ang pet profile.', ['pet_id' => $petId]);
    }

    if ($action === 'booking-options') {
        $pets = $db->prepare(
            'SELECT id,name,species FROM pets WHERE owner_id=? ORDER BY name,id'
        );
        $pets->bind_param('i', $clientId);
        $pets->execute();
        $petRows = $pets->get_result()->fetch_all(MYSQLI_ASSOC);
        $services = $db->query(
            'SELECT id,service_name,category,description,price,duration_minutes
             FROM services WHERE is_available=1 ORDER BY category,service_name'
        )->fetch_all(MYSQLI_ASSOC);
        $veterinarians = $db->query(
            "SELECT u.id,u.full_name,COALESCE(p.specialization,'') AS specialization,
                    COALESCE(p.availability_schedule,'') AS availability_schedule
             FROM admin_users u LEFT JOIN veterinarian_profiles p ON p.admin_user_id=u.id
             WHERE u.role='veterinarian' AND u.is_active=1
             ORDER BY u.full_name"
        )->fetch_all(MYSQLI_ASSOC);
        $hours = client_booking_hours($db);
        $operatingHours = $db->query(
            "SELECT setting_value FROM clinic_settings WHERE setting_key='operating_hours'"
        )->fetch_row();
        respond(200, 'Booking options loaded.', [
            'pets' => $petRows,
            'services' => $services,
            'veterinarians' => $veterinarians,
            'operating_hours' => (string)($operatingHours[0] ?? 'Monday-Saturday: 8:00 AM-5:00 PM'),
            'advance_days' => $hours['advance_days'],
        ]);
    }

    if ($action === 'appointment-slots') {
        $date = trim((string)($input['date'] ?? ''));
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $vetInput = trim((string)($input['veterinarian_id'] ?? ''));
        $vetId = $vetInput === '' ? null : filter_var($vetInput, FILTER_VALIDATE_INT);
        if (!$serviceId) {
            respond(422, 'Pumili ng veterinary service.');
        }
        if ($vetId === false || ($vetId !== null && $vetId < 1)) {
            respond(422, 'Pumili ng valid na veterinarian.');
        }
        respond(200, 'Available time slots loaded.', [
            'slots' => client_appointment_slots($db, $date, $serviceId, $vetId),
        ]);
    }

    if ($action === 'triage-assess') {
        client_check_csrf();
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $symptoms = trim((string)($input['symptoms'] ?? ''));
        $flags = $input['flags'] ?? [];
        if (!$petId || !is_array($flags) || count($flags) > 16 ||
            $symptoms === '' || character_count($symptoms) > 3000) {
            respond(422, 'Piliin ang pet, ilarawan ang mga sintomas, at suriin ang mga warning sign.');
        }
        $pet = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $pet->bind_param('ii', $petId, $clientId);
        $pet->execute();
        if (!$pet->get_result()->fetch_assoc()) {
            respond(404, 'Hindi matagpuan ang pet profile mo.');
        }
        $triage = client_triage_result($flags);
        $selectedFlags = json_encode($triage['flags'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $statement = $db->prepare(
            'INSERT INTO pet_triage_assessments
             (client_id,pet_id,classification,symptoms,selected_flags,recommendation)
             VALUES (?,?,?,?,?,?)'
        );
        $statement->bind_param(
            'iissss',
            $clientId,$petId,$triage['classification'],$symptoms,$selectedFlags,$triage['recommendation']
        );
        $statement->execute();
        $assessmentId = (int)$db->insert_id;
        if ($triage['classification'] === 'red') {
            client_notify(
                $db,
                $clientId,
                'emergency_triage',
                'Emergency warning recorded',
                'The symptom checker detected a possible emergency warning. Contact the clinic or an emergency veterinarian immediately; do not wait for a routine appointment.'
            );
        }
        respond(201, 'Preliminary symptom screening completed.', [
            'assessment_id' => $assessmentId,
            'classification' => $triage['classification'],
            'selected_flags' => $triage['flags'],
            'recommendation' => $triage['recommendation'],
            'is_diagnosis' => false,
        ]);
    }

    if ($action === 'appointment-create') {
        client_check_csrf();
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $vetInput = trim((string)($input['veterinarian_id'] ?? ''));
        $vetId = $vetInput === '' ? null : filter_var($vetInput, FILTER_VALIDATE_INT);
        $date = str_replace('T', ' ', trim((string)($input['appointment_at'] ?? '')));
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        $reason = trim((string)($input['reason_for_visit'] ?? ''));
        $condition = trim((string)($input['pet_condition'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));
        $triageId = filter_var($input['triage_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$petId || !$serviceId || !$triageId || $vetId === false ||
            ($vetId !== null && $vetId < 1) || !client_valid_datetime($date) ||
            strlen($reason) > 300 || strlen($condition) > 10000 || strlen($notes) > 1000) {
            respond(422, 'Suriin ang pet, service, appointment time, at consultation details.');
        }
        $pet = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $pet->bind_param('ii', $petId, $clientId);
        $pet->execute();
        if (!$pet->get_result()->fetch_assoc()) {
            respond(404, 'Hindi matagpuan ang pet profile mo.');
        }
        $db->begin_transaction();
        $inTransaction = true;
        $schedulerLock = $db->query('SELECT lock_id FROM appointment_scheduler_lock WHERE lock_id=1 FOR UPDATE');
        if (!$schedulerLock->fetch_assoc()) {
            $db->rollback();
            $inTransaction = false;
            respond(503, 'Hindi available ang scheduling service. Pakisubukan muli.');
        }
        $triageStatement = $db->prepare(
            'SELECT id,classification FROM pet_triage_assessments
             WHERE id=? AND client_id=? AND pet_id=? AND appointment_id IS NULL FOR UPDATE'
        );
        $triageStatement->bind_param('iii', $triageId, $clientId, $petId);
        $triageStatement->execute();
        $triage = $triageStatement->get_result()->fetch_assoc();
        if (!$triage || $triage['classification'] === 'red') {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'Hindi maaaring i-book bilang routine appointment ang assessment na ito. Sundin ang emergency guidance.');
        }
        $slots = client_appointment_slots($db, substr($date, 0, 10), $serviceId, $vetId, false);
        if ($slots === null) {
            $db->rollback();
            $inTransaction = false;
            respond(422, 'Service, veterinarian, o appointment date ay hindi na valid.');
        }
        if (!in_array(substr($date, 11, 5), $slots, true)) {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'Hindi na available ang napiling appointment time. Pumili ng ibang slot.');
        }
        $statement = $db->prepare(
            "INSERT INTO appointments
             (client_id,pet_id,veterinarian_id,service_id,appointment_at,status,reason_for_visit,pet_condition,notes,triage_level)
             VALUES (?,?,?,?,?,'pending',?,?,?,?)"
        );
        $statement->bind_param(
            'iiiisssss',
            $clientId,$petId,$vetId,$serviceId,$date,$reason,$condition,$notes,$triage['classification']
        );
        $statement->execute();
        $appointmentId = (int)$db->insert_id;
        $triageLink = $db->prepare('UPDATE pet_triage_assessments SET appointment_id=? WHERE id=? AND appointment_id IS NULL');
        $triageLink->bind_param('ii', $appointmentId, $triageId);
        $triageLink->execute();
        client_notify(
            $db,
            $clientId,
            'appointment',
            'Appointment request received',
            "Your appointment request #{$appointmentId} has been submitted for staff review."
        );
        $db->commit();
        $inTransaction = false;
        respond(201, 'Appointment request submitted. Staff will review and confirm it.', [
            'appointment_id' => $appointmentId,
            'status' => 'pending',
            'triage_level' => $triage['classification'],
        ]);
    }

    if ($action === 'appointments-list') {
        $statement = $db->prepare(
            "SELECT a.id,a.pet_id,a.service_id,a.veterinarian_id,a.appointment_at,a.status,a.triage_level,
                    a.reason_for_visit,a.pet_condition,a.notes,a.created_at,p.name AS pet_name,
                    p.species,s.service_name,s.category AS service_category,s.duration_minutes,
                    v.full_name AS veterinarian_name,rr.id AS reschedule_request_id,
                    rr.requested_at AS requested_reschedule_at,rr.status AS reschedule_status,rr.reason AS reschedule_reason
             FROM appointments a JOIN pets p ON p.id=a.pet_id
             LEFT JOIN services s ON s.id=a.service_id
             LEFT JOIN admin_users v ON v.id=a.veterinarian_id
             LEFT JOIN client_reschedule_requests rr ON rr.id=(
               SELECT r.id FROM client_reschedule_requests r
               WHERE r.appointment_id=a.id AND r.client_id=a.client_id
               ORDER BY r.id DESC LIMIT 1
             )
             WHERE a.client_id=? ORDER BY a.appointment_at DESC,a.id DESC LIMIT 300"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        respond(200, 'Appointments loaded.', ['appointments' => $statement->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'appointment-cancel') {
        client_check_csrf();
        $appointmentId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$appointmentId) {
            respond(422, 'Hindi valid ang appointment.');
        }
        $db->begin_transaction();
        $inTransaction = true;
        $statement = $db->prepare(
            'SELECT id,status,appointment_at FROM appointments WHERE id=? AND client_id=? FOR UPDATE'
        );
        $statement->bind_param('ii', $appointmentId, $clientId);
        $statement->execute();
        $appointment = $statement->get_result()->fetch_assoc();
        if (!$appointment) {
            $db->rollback();
            $inTransaction = false;
            respond(404, 'Hindi matagpuan ang appointment mo.');
        }
        if (!in_array($appointment['status'], ['pending','approved'], true) ||
            strtotime($appointment['appointment_at']) <= time()) {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'Hindi na maaaring kanselahin ang appointment na ito.');
        }
        $statement = $db->prepare(
            "UPDATE appointments SET status='cancelled' WHERE id=? AND client_id=?"
        );
        $statement->bind_param('ii', $appointmentId, $clientId);
        $statement->execute();
        $statement = $db->prepare(
            "UPDATE client_reschedule_requests SET status='cancelled'
             WHERE appointment_id=? AND client_id=? AND status='pending'"
        );
        $statement->bind_param('ii', $appointmentId, $clientId);
        $statement->execute();
        client_notify($db, $clientId, 'appointment', 'Appointment cancelled', "Appointment #{$appointmentId} was cancelled.");
        $db->commit();
        $inTransaction = false;
        respond(200, 'Appointment cancelled.');
    }

    if ($action === 'appointment-reschedule-request') {
        client_check_csrf();
        $appointmentId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $requestedAt = str_replace('T', ' ', trim((string)($input['requested_at'] ?? '')));
        if (strlen($requestedAt) === 16) {
            $requestedAt .= ':00';
        }
        $reason = trim((string)($input['reason'] ?? ''));
        if (!$appointmentId || !client_valid_datetime($requestedAt) || strlen($reason) > 1000) {
            respond(422, 'Suriin ang appointment, bagong schedule, at request note.');
        }
        $db->begin_transaction();
        $inTransaction = true;
        $statement = $db->prepare(
            'SELECT id,pet_id,service_id,veterinarian_id,status,appointment_at
             FROM appointments WHERE id=? AND client_id=? FOR UPDATE'
        );
        $statement->bind_param('ii', $appointmentId, $clientId);
        $statement->execute();
        $appointment = $statement->get_result()->fetch_assoc();
        if (!$appointment || !in_array($appointment['status'], ['pending','approved'], true) ||
            strtotime($appointment['appointment_at']) <= time()) {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'Hindi na maaaring humiling ng reschedule para sa appointment na ito.');
        }
        $pending = $db->prepare(
            "SELECT id FROM client_reschedule_requests
             WHERE appointment_id=? AND client_id=? AND status='pending' LIMIT 1"
        );
        $pending->bind_param('ii', $appointmentId, $clientId);
        $pending->execute();
        if ($pending->get_result()->fetch_assoc()) {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'May pending reschedule request na para sa appointment na ito.');
        }
        if ($appointment['service_id'] === null) {
            $db->rollback();
            $inTransaction = false;
            respond(422, 'Hindi na available ang service na naka-link sa appointment.');
        }
        $activeService = $db->prepare('SELECT id FROM services WHERE id=? AND is_available=1');
        $activeServiceId = (int)$appointment['service_id'];
        $activeService->bind_param('i', $activeServiceId);
        $activeService->execute();
        if (!$activeService->get_result()->fetch_assoc()) {
            $db->rollback();
            $inTransaction = false;
            respond(422, 'Hindi na available ang service na naka-link sa appointment.');
        }
        $vetId = $appointment['veterinarian_id'] === null ? null : (int)$appointment['veterinarian_id'];
        if ($vetId !== null) {
            $activeVet = $db->prepare(
                "SELECT id FROM admin_users WHERE id=? AND role='veterinarian' AND is_active=1"
            );
            $activeVet->bind_param('i', $vetId);
            $activeVet->execute();
            if (!$activeVet->get_result()->fetch_assoc()) {
                $db->rollback();
                $inTransaction = false;
                respond(422, 'Ang naka-assign na veterinarian ay hindi na active. Makipag-ugnayan sa clinic.');
            }
        }
        $slots = client_appointment_slots(
            $db,
            substr($requestedAt, 0, 10),
            (int)$appointment['service_id'],
            $vetId,
            false
        );
        if ($slots === null) {
            $db->rollback();
            $inTransaction = false;
            respond(422, 'Hindi na valid ang service, veterinarian, o requested date.');
        }
        if (!in_array(substr($requestedAt, 11, 5), $slots, true)) {
            $db->rollback();
            $inTransaction = false;
            respond(409, 'Hindi available ang hiniling na bagong schedule.');
        }
        $statement = $db->prepare(
            "INSERT INTO client_reschedule_requests
             (appointment_id,client_id,requested_at,reason,status) VALUES (?,?,?,?,'pending')"
        );
        $statement->bind_param('iiss', $appointmentId, $clientId, $requestedAt, $reason);
        $statement->execute();
        client_notify(
            $db,
            $clientId,
            'appointment',
            'Reschedule request submitted',
            "Your request to reschedule appointment #{$appointmentId} is waiting for staff review."
        );
        $db->commit();
        $inTransaction = false;
        respond(201, 'Reschedule request submitted for staff review.');
    }

    if ($action === 'services-list') {
        $services = $db->query(
            'SELECT id,service_name,category,description,price,duration_minutes
             FROM services WHERE is_available=1 ORDER BY category,service_name'
        )->fetch_all(MYSQLI_ASSOC);
        respond(200, 'Available services loaded.', ['services' => $services]);
    }

    if ($action === 'reservation-create') {
        client_check_csrf();
        $petId = filter_var($input['pet_id'] ?? null, FILTER_VALIDATE_INT);
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $date = str_replace('T', ' ', trim((string)($input['reservation_at'] ?? '')));
        if (strlen($date) === 16) {
            $date .= ':00';
        }
        $notes = trim((string)($input['notes'] ?? ''));
        if (!$petId || !$serviceId || !client_valid_datetime($date) || strlen($notes) > 1000) {
            respond(422, 'Suriin ang pet, service, reservation time, at instructions.');
        }
        $pet = $db->prepare('SELECT id FROM pets WHERE id=? AND owner_id=?');
        $pet->bind_param('ii', $petId, $clientId);
        $pet->execute();
        if (!$pet->get_result()->fetch_assoc()) {
            respond(404, 'Hindi matagpuan ang pet profile mo.');
        }
        $service = $db->prepare(
            'SELECT price,duration_minutes FROM services WHERE id=? AND is_available=1'
        );
        $service->bind_param('i', $serviceId);
        $service->execute();
        $serviceRow = $service->get_result()->fetch_assoc();
        if (!$serviceRow) {
            respond(422, 'Pumili ng available clinic service.');
        }
        $hours = client_booking_hours($db);
        $reservationDate = new DateTimeImmutable($date);
        $today = new DateTimeImmutable('today');
        if ($reservationDate <= new DateTimeImmutable() ||
            $reservationDate > $today->modify('+' . $hours['advance_days'] . ' days') ||
            !client_datetime_is_open($date, $hours) ||
            ((int)$reservationDate->format('H')) * 60 + (int)$reservationDate->format('i') +
                max(15, (int)$serviceRow['duration_minutes']) > $hours['close_minutes']) {
            respond(422, 'Pumili ng reservation time na pasok sa clinic hours at booking window.');
        }
        $price = (float)$serviceRow['price'];
        $statement = $db->prepare(
            "INSERT INTO reservations (client_id,pet_id,service_id,reservation_at,status,notes,service_price)
             VALUES (?,?,?,?,'pending',?,?)"
        );
        $statement->bind_param('iiissd', $clientId, $petId, $serviceId, $date, $notes, $price);
        $statement->execute();
        $reservationId = (int)$db->insert_id;
        client_notify(
            $db,
            $clientId,
            'reservation',
            'Reservation request received',
            "Your reservation #{$reservationId} has been submitted for staff review."
        );
        respond(201, 'Service reservation submitted. Staff will review and confirm it.', [
            'reservation_id' => $reservationId,
            'status' => 'pending',
            'service_price' => $price,
        ]);
    }

    if ($action === 'reservations-list') {
        $statement = $db->prepare(
            "SELECT r.id,r.pet_id,r.service_id,r.reservation_at,r.status,r.notes,
                    CASE WHEN r.service_price>0 THEN r.service_price ELSE s.price END AS service_price,
                    r.created_at,p.name AS pet_name,p.species,s.service_name,s.category,
                    s.description AS service_description,s.duration_minutes
             FROM reservations r JOIN pets p ON p.id=r.pet_id
             JOIN services s ON s.id=r.service_id
             WHERE r.client_id=? ORDER BY r.reservation_at DESC,r.id DESC LIMIT 300"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        respond(200, 'Reservations loaded.', ['reservations' => $statement->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'reservation-cancel') {
        client_check_csrf();
        $reservationId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$reservationId) {
            respond(422, 'Hindi valid ang reservation.');
        }
        $statement = $db->prepare(
            "SELECT id,status,reservation_at FROM reservations WHERE id=? AND client_id=?"
        );
        $statement->bind_param('ii', $reservationId, $clientId);
        $statement->execute();
        $reservation = $statement->get_result()->fetch_assoc();
        if (!$reservation) {
            respond(404, 'Hindi matagpuan ang reservation mo.');
        }
        if (!in_array($reservation['status'], ['pending','approved'], true) ||
            strtotime($reservation['reservation_at']) <= time()) {
            respond(409, 'Hindi na maaaring kanselahin ang reservation na ito.');
        }
        $statement = $db->prepare(
            "UPDATE reservations SET status='cancelled' WHERE id=? AND client_id=?"
        );
        $statement->bind_param('ii', $reservationId, $clientId);
        $statement->execute();
        client_notify($db, $clientId, 'reservation', 'Reservation cancelled', "Reservation #{$reservationId} was cancelled.");
        respond(200, 'Reservation cancelled.');
    }

    if ($action === 'payments-list') {
        $statement = $db->prepare(
            "SELECT pay.id,pay.pet_id,pay.service_id,pay.appointment_id,pay.reservation_id,
                    pay.service_price,pay.additional_charges,pay.amount,pay.payment_method,pay.status,
                    pay.reference_number,pay.paid_at,pay.created_at,pet.name AS pet_name,
                    s.service_name,a.appointment_at,r.reservation_at
             FROM payments pay LEFT JOIN pets pet ON pet.id=pay.pet_id
             LEFT JOIN services s ON s.id=pay.service_id
             LEFT JOIN appointments a ON a.id=pay.appointment_id
             LEFT JOIN reservations r ON r.id=pay.reservation_id
             WHERE pay.client_id=? ORDER BY pay.created_at DESC,pay.id DESC LIMIT 300"
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        respond(200, 'Payment history loaded.', ['payments' => $statement->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    if ($action === 'profile') {
        $statement = $db->prepare(
            'SELECT id,full_name,email,phone,address,profile_picture,is_active,created_at
             FROM clients WHERE id=? AND is_active=1 LIMIT 1'
        );
        $statement->bind_param('i', $clientId);
        $statement->execute();
        $profile = $statement->get_result()->fetch_assoc();
        if (!$profile) {
            respond(404, 'Hindi matagpuan ang Client profile.');
        }
        respond(200, 'Client profile loaded.', ['profile' => $profile]);
    }

    if ($action === 'profile-update') {
        client_check_csrf();
        $name = trim((string)($input['full_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $picture = trim((string)($input['profile_picture'] ?? ''));
        if ($name === '' || character_count($name) > 120 || $phone === '' ||
            character_count($phone) > 40 || $address === '' || character_count($address) > 250 ||
            !client_picture_url($picture)) {
            respond(422, 'Suriin ang pangalan, contact number, address, at profile picture URL.');
        }
        $statement = $db->prepare(
            'UPDATE clients SET full_name=?,phone=?,address=?,profile_picture=? WHERE id=? AND is_active=1'
        );
        $statement->bind_param('ssssi', $name, $phone, $address, $picture, $clientId);
        $statement->execute();
        $_SESSION['client_name'] = $name;
        client_notify($db, $clientId, 'profile', 'Profile updated', 'Your Client profile was updated.');
        respond(200, 'Na-update ang profile information.', [
            'name' => $name,
            'email' => (string)($_SESSION['client_email'] ?? ''),
        ]);
    }

    if ($action === 'password-change') {
        client_check_csrf();
        $currentPassword = (string)($input['current_password'] ?? '');
        $newPassword = (string)($input['new_password'] ?? '');
        if (character_count($newPassword) < 8 || strlen($newPassword) > 72) {
            respond(422, 'Ang bagong password ay dapat may 8 hanggang 72 character.');
        }
        $statement = $db->prepare('SELECT password_hash FROM clients WHERE id=? AND is_active=1');
        $statement->bind_param('i', $clientId);
        $statement->execute();
        $account = $statement->get_result()->fetch_assoc();
        if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
            respond(403, 'Hindi tama ang kasalukuyang password.');
        }
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $statement = $db->prepare('UPDATE clients SET password_hash=? WHERE id=?');
        $statement->bind_param('si', $hash, $clientId);
        $statement->execute();
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(200, 'Na-update ang password.', ['csrf' => $_SESSION['csrf_token']]);
    }

    if ($action === 'resend-verification') {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            respond(422, 'Ilagay ang valid na email address.');
        }

        $statement = $db->prepare(
            "SELECT id, full_name, account_type
             FROM access_requests
             WHERE email = ? AND status = 'pending' AND email_verified_at IS NULL
             LIMIT 1"
        );
        $statement->bind_param('s', $email);
        $statement->execute();
        $application = $statement->get_result()->fetch_assoc();

        if ($application) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $requestId = (int)$application['id'];
            $statement = $db->prepare(
                "UPDATE access_requests
                 SET email_verification_token_hash = ?,
                     email_verification_expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 DAY)
                 WHERE id = ? AND status = 'pending' AND email_verified_at IS NULL"
            );
            $statement->bind_param('si', $tokenHash, $requestId);
            $statement->execute();

            try {
                nvp_send_verification_email(
                    $email,
                    $application['full_name'],
                    $application['account_type'],
                    $token
                );
            } catch (RuntimeException $exception) {
                error_log('NVP verification email delivery failed: ' . $exception->getMessage());
                respond(503, 'Hindi naipadala ang verification email. Suriin ang Gmail/Sendmail setup at subukan muli.');
            }
        }

        respond(200, 'Kung may pending na registration para sa email na iyan, magpapadala kami ng panibagong verification link.');
    }

    if ($action === 'register') {
        $accountType = strtolower(trim((string)($input['account_type'] ?? 'client')));
        $fullName = trim((string)($input['full_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $passwordConfirm = (string)($input['password_confirm'] ?? '');

        if (
            !in_array($accountType, ['client', 'admin', 'staff', 'veterinarian'], true) ||
            $fullName === '' ||
            character_count($fullName) > 120 ||
            strlen($email) > 254 ||
            filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
            $phone === '' ||
            character_count($phone) > 40 ||
            $address === '' ||
            character_count($address) > 250 ||
            character_count($password) < 8 ||
            strlen($password) > 72 ||
            $password !== $passwordConfirm
        ) {
            respond(422, 'Suriin ang mga detalye at tiyaking magkatugma ang mga password.');
        }

        foreach (['clients', 'admin_users'] as $table) {
            $statement = $db->prepare("SELECT id FROM {$table} WHERE email = ? LIMIT 1");
            $statement->bind_param('s', $email);
            $statement->execute();
            if ($statement->get_result()->fetch_assoc()) {
                respond(409, 'May account na para sa email na ito.');
            }
        }

        $statement = $db->prepare(
            'SELECT id, status, email_verified_at
             FROM access_requests WHERE email = ? LIMIT 1'
        );
        $statement->bind_param('s', $email);
        $statement->execute();
        $existingRequest = $statement->get_result()->fetch_assoc();
        if ($existingRequest && $existingRequest['status'] !== 'rejected') {
            respond(409, $existingRequest['email_verified_at']
                ? 'May pending na registration na para sa email na ito.'
                : 'May pending na registration na. Gamitin ang Resend verification email sa login page.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        if ($existingRequest) {
            $requestId = (int)$existingRequest['id'];
            $statement = $db->prepare(
                "UPDATE access_requests
                 SET account_type = ?, full_name = ?, phone = ?, address = ?,
                     password_hash = ?, status = 'pending', reviewed_by = NULL,
                     reviewed_at = NULL, review_note = '', forwarded_by = NULL,
                     forwarded_at = NULL, created_at = CURRENT_TIMESTAMP,
                     email_verification_token_hash = ?,
                     email_verification_expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 DAY),
                     email_verified_at = NULL
                 WHERE id = ? AND status = 'rejected'"
            );
            $statement->bind_param(
                'ssssssi',
                $accountType,
                $fullName,
                $phone,
                $address,
                $passwordHash,
                $tokenHash,
                $requestId
            );
        } else {
            $statement = $db->prepare(
                "INSERT INTO access_requests
                 (account_type, full_name, email, phone, address, password_hash, status,
                  email_verification_token_hash, email_verification_expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?,
                         DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 DAY))"
            );
            $statement->bind_param(
                'sssssss',
                $accountType,
                $fullName,
                $email,
                $phone,
                $address,
                $passwordHash,
                $tokenHash
            );
        }
        $statement->execute();

        try {
            nvp_send_verification_email($email, $fullName, $accountType, $token);
        } catch (RuntimeException $exception) {
            error_log('NVP verification email delivery failed: ' . $exception->getMessage());
            respond(503, 'Nagawa ang registration request pero hindi naipadala ang verification email. Suriin ang Gmail/Sendmail setup at pindutin ang Resend verification email.');
        }

        respond(201, 'Naipadala ang Register now link sa iyong email. I-verify ito para makapag-login at isumite ang kailangang dokumento sa Admin para sa approval.');
    }

    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    if (
        strlen($email) > 254 ||
        filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
        $password === '' ||
        strlen($password) > 72
    ) {
        respond(422, 'Hindi tama ang email o password.');
    }

    $statement = $db->prepare(
        'SELECT id, full_name, email, password_hash, role
        FROM admin_users WHERE email = ? AND is_active = 1 LIMIT 1'
    );
    $statement->bind_param('s', $email);
    $statement->execute();
    $admin = $statement->get_result()->fetch_assoc();

    $accessRequest = null;
    if (!$admin) {
        $statement = $db->prepare(
            "SELECT id, account_type, full_name, password_hash, status,
                    email_verified_at, review_note
             FROM access_requests
             WHERE email = ? AND status IN ('pending','rejected')
             LIMIT 1"
        );
        $statement->bind_param('s', $email);
        $statement->execute();
        $accessRequest = $statement->get_result()->fetch_assoc();
    }

    if ($admin || $accessRequest) {
        $statement = $db->prepare('SELECT id FROM clients WHERE email = ? LIMIT 1');
        $statement->bind_param('s', $email);
        $statement->execute();
        if ($statement->get_result()->fetch_assoc()) {
            respond(409, 'Hindi matukoy ang account para sa email na ito. Makipag-ugnayan sa clinic.');
        }

        $now = time();
        $emailKey = hash('sha256', $email);
        $db->begin_transaction();
        $inTransaction = true;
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
            $inTransaction = false;
            respond(429, 'Pansamantalang naka-lock ang login. Subukan muli makalipas ang 15 minuto.');
        }

        if ($admin && password_verify($password, $admin['password_hash'])) {
            $statement = $db->prepare('DELETE FROM admin_login_attempts WHERE email_key = ?');
            $statement->bind_param('s', $emailKey);
            $statement->execute();
            $db->commit();
            $inTransaction = false;

            session_write_close();
            session_name('NVPADMINSESSID');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => rtrim($sessionPath, '/') . '/',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_id('');
            session_start();
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $audit = $db->prepare(
                'INSERT INTO admin_audit_logs (admin_id, action, request_id) VALUES (?, ?, NULL)'
            );
            $auditAction = 'admin_login';
            $adminId = (int)$admin['id'];
            $audit->bind_param('is', $adminId, $auditAction);
            $audit->execute();
            respond(200, 'Matagumpay ang pag-login.', [
                'csrf' => $_SESSION['csrf_token'],
                'admin' => [
                    'id' => $adminId,
                    'full_name' => $admin['full_name'],
                    'email' => $admin['email'],
                    'role' => $admin['role'],
                ],
            ]);
        }

        if (!$admin && $accessRequest && password_verify($password, $accessRequest['password_hash'])) {
            if (!$accessRequest['email_verified_at']) {
                $db->commit();
                $inTransaction = false;
                respond(403, 'I-verify muna ang email gamit ang Register now link bago mag-login.', [
                    'code' => 'email_not_verified',
                ]);
            }
            if ($accessRequest['status'] === 'rejected') {
                $db->commit();
                $inTransaction = false;
                respond(403, 'Hindi naaprubahan ang registration. Makipag-ugnayan sa clinic Admin.', [
                    'review_note' => $accessRequest['review_note'],
                ]);
            }

            $statement = $db->prepare('DELETE FROM admin_login_attempts WHERE email_key = ?');
            $statement->bind_param('s', $emailKey);
            $statement->execute();
            $db->commit();
            $inTransaction = false;

            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['pending_request_id'] = (int)$accessRequest['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            respond(200, 'Email verified. Naka-login ka sa restricted registration status page habang hinihintay ang document review at Admin approval.', [
                'pending_application' => true,
                'account_type' => $accessRequest['account_type'],
                'name' => $accessRequest['full_name'],
                'csrf' => $_SESSION['csrf_token'],
            ]);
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
        $inTransaction = false;
        if ($lockedUntil !== null) {
            respond(429, 'Masyadong maraming nabigong pagtatangka. Naka-lock ang login nang 15 minuto.');
        }
        respond(401, 'Hindi tama ang email o password.');
    }

    $now = time();
    $emailKey = hash('sha256', $email);
    $db->begin_transaction();
    $inTransaction = true;

    $statement = $db->prepare(
        'INSERT IGNORE INTO login_attempts (email_key, failed_attempts, window_started_at, locked_until) VALUES (?, 0, ?, NULL)'
    );
    $statement->bind_param('si', $emailKey, $now);
    $statement->execute();

    $statement = $db->prepare(
        'SELECT failed_attempts, window_started_at, locked_until FROM login_attempts WHERE email_key = ? FOR UPDATE'
    );
    $statement->bind_param('s', $emailKey);
    $statement->execute();
    $attempt = $statement->get_result()->fetch_assoc();

    if ($attempt['locked_until'] !== null && (int)$attempt['locked_until'] > $now) {
        $remainingMinutes = max(1, (int)ceil(((int)$attempt['locked_until'] - $now) / 60));
        $db->commit();
        $inTransaction = false;
        respond(429, "Pansamantalang naka-lock ang login. Subukan muli makalipas ang {$remainingMinutes} minuto.");
    }

    $failedAttempts = (int)$attempt['failed_attempts'];
    $windowStartedAt = (int)$attempt['window_started_at'];
    if ($windowStartedAt <= $now - 900 || $attempt['locked_until'] !== null) {
        $failedAttempts = 0;
        $windowStartedAt = $now;
    }

    $statement = $db->prepare('SELECT id, full_name, password_hash FROM clients WHERE email = ? AND is_active = 1 LIMIT 1');
    $statement->bind_param('s', $email);
    $statement->execute();
    $client = $statement->get_result()->fetch_assoc();

    if ($client && password_verify($password, $client['password_hash'])) {
        $statement = $db->prepare('DELETE FROM login_attempts WHERE email_key = ?');
        $statement->bind_param('s', $emailKey);
        $statement->execute();
        $db->commit();
        $inTransaction = false;

        session_regenerate_id(true);
        unset($_SESSION['admin_id']);
        $_SESSION['client_id'] = (int)$client['id'];
        $_SESSION['client_name'] = $client['full_name'];
        $_SESSION['client_email'] = $email;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        respond(200, 'Matagumpay ang pag-login.', [
            'name' => $client['full_name'],
            'csrf' => $_SESSION['csrf_token'],
        ]);
    }

    $failedAttempts++;
    $lockedUntil = $failedAttempts >= 3 ? $now + 900 : null;
    $statement = $db->prepare(
        'UPDATE login_attempts SET failed_attempts = ?, window_started_at = ?, locked_until = ? WHERE email_key = ?'
    );
    $statement->bind_param('iiis', $failedAttempts, $windowStartedAt, $lockedUntil, $emailKey);
    $statement->execute();
    $db->commit();
    $inTransaction = false;

    if ($lockedUntil !== null) {
        respond(429, 'Masyadong maraming nabigong pagtatangka. Subukan muli makalipas ang 15 minuto.');
    }

    $remainingAttempts = 3 - $failedAttempts;
    respond(401, "Hindi tama ang email o password. Natitira: {$remainingAttempts} pagtatangka.");
} catch (mysqli_sql_exception $exception) {
    if ($inTransaction && $db instanceof mysqli) {
        $db->rollback();
    }

    error_log('NVP clinic authentication database error: ' . $exception->getMessage());
    if (in_array((int)$exception->getCode(), [1054, 1146], true)) {
        respond(503, 'Hindi pa updated ang registration database. Ilapat ang registration changes mula sa api/admin_modules.sql.');
    }
    if ((int)$exception->getCode() === 1062) {
        respond(409, 'May account o registration request na para sa email na ito.');
    }
    respond(500, 'Hindi makumpleto ang request ngayon. Pakisubukan muli mamaya.');
}
