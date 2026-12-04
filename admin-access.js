const adminApi = "api/admin_access.php";
function redirectLocalPreviewToXampp() {
  const hostname = window.location.hostname.toLowerCase();
  const isLocalHost = ["localhost", "127.0.0.1", "::1"].includes(hostname);
  const isFilePreview = window.location.protocol === "file:";
  if (!isLocalHost && !isFilePreview) return false;

  const isProjectPath = /^\/nvp_clinic\/admin\.html$/i.test(window.location.pathname);
  const isApachePort = window.location.port === "" || window.location.port === "80";
  if (
    window.location.protocol === "http:" &&
    hostname === "localhost" &&
    isProjectPath &&
    isApachePort
  ) {
    return false;
  }

  const target = new URL("http://localhost/nvp_clinic/admin.html");
  target.search = window.location.search;
  window.location.replace(target.href);
  return true;
}

const isRedirectingToXampp = redirectLocalPreviewToXampp();
const adminPage = document.querySelector(".admin-page");
const workspace = document.querySelector("#admin-workspace");
const welcome = document.querySelector("#admin-welcome");
const adminMessage = document.querySelector("#admin-message");
const pageContent = document.querySelector("#admin-page-content");
const pageTitle = document.querySelector("#admin-page-title");
const sectionLabel = document.querySelector("#admin-section-label");
const adminUser = document.querySelector("#admin-user");
const adminRole = document.querySelector("#admin-role");
const menu = document.querySelector("#admin-menu");
const sidebar = document.querySelector("#admin-sidebar");
const accessLabel = document.querySelector("#admin-access-label");
let csrfToken = "";
let currentAdmin = null;
let petQrStream = null;
let sidebarAlertTimer = null;
let sidebarAlertRefreshInFlight = false;
const adminPages = [
  ["dashboard", "Dashboard", "Your clinic administration overview."],
  ["user-approval", "User Approval", "Review pending account access requests."],
  ["user-management", "User Management", "Manage approved clinic user accounts."],
  ["role-management", "Role Management", "Review roles and access permissions."],
  ["staff-management", "Staff Management", "Manage clinic staff."],
  ["pet-records", "Pet Records", "View and manage registered pet profiles."],
  ["pet-records-monitoring", "Pet Records Monitoring", "Monitor registered pet records and clinical history."],
  ["appointment-management", "Appointment Management", "Coordinate clinic appointments."],
  ["appointment-monitoring", "Appointment Monitoring", "Monitor clinic appointments."],
  ["reservation-management", "Reservation Management", "Manage service reservations."],
  ["reservation-monitoring", "Reservation Monitoring", "Monitor clinic reservations."],
  ["veterinarian-management", "Veterinarian Management", "Maintain veterinarian profiles and availability."],
  ["service-management", "Service Management", "Manage clinic services and details."],
  ["medical-records", "Medical Records", "Access pet consultations and medical history."],
  ["notifications", "Notifications", "Review clinic and account notifications."],
  ["reports-analytics", "Reports & Analytics", "Review clinic activity and performance."],
  ["financial-reports", "Financial Reports", "Review clinic financial activity."],
  ["audit-logs", "Audit Logs", "Review administrative activity."],
  ["system-settings", "System Settings", "Manage clinic system preferences."],
];
const staffPages = [
  ["dashboard", "Dashboard", "Your staff operations overview."],
  ["pet-owner-management", "Pet Owner Management", "Manage registered pet owners."],
  ["pet-records", "Pet Records", "View and manage pet records."],
  ["appointment-management", "Appointment Management", "Manage clinic appointments."],
  ["reservation-management", "Reservation Management", "Manage service reservations."],
  ["patient-check-in", "Patient Check-In", "Check in arriving patients."],
  ["veterinarian-schedule", "Veterinarian Schedule", "Review veterinarian schedules."],
  ["medical-records", "Medical Records", "Access pet consultations and medical history."],
  ["payment-management", "Payment Management", "Manage clinic payments."],
  ["notifications", "Notifications", "Review account and clinic notifications."],
  ["reports", "Reports", "Review clinic operational reports."],
  ["my-profile", "My Profile", "View and update your staff profile."],
];
const veterinarianPages = [
  ["dashboard", "Dashboard", "Your veterinarian workspace overview."],
  ["appointment-schedule", "Appointment Schedule", "Review your upcoming clinic appointments."],
  ["patient-management", "Patient Management", "Manage patients assigned to consultations."],
  ["pet-medical-records", "Pet Medical Records", "View pet medical history and records."],
  ["consultation-management", "Consultation Management", "Manage patient consultations."],
  ["diagnosis-management", "Diagnosis Management", "Record and review patient diagnoses."],
  ["treatment-management", "Treatment Management", "Manage treatments and care plans."],
  ["vaccination-records", "Vaccination Records", "Record and review pet vaccinations."],
  ["prescription-management", "Prescription Management", "Create and manage prescriptions."],
  ["medical-certificates", "Medical Certificates", "Prepare medical certificates."],
  ["follow-up-monitoring", "Follow-up Monitoring", "Monitor scheduled patient follow-ups."],
  ["my-profile", "My Profile", "View and update your veterinarian profile."],
];

function pagesForCurrentAdmin() {
  if (!currentAdmin) return adminPages;
  if (currentAdmin.role === "staff") return staffPages;
  if (currentAdmin.role === "veterinarian") return veterinarianPages;
  return adminPages;
}

function renderAdminMenu() {
  menu.replaceChildren();
  pagesForCurrentAdmin().forEach(([key, title]) => {
    const item = makeElement("button", "admin-menu-item", title);
    item.type = "button";
    item.dataset.page = key;
    item.setAttribute("aria-label", title);
    menu.append(item);
  });
}

function updateSidebarAlerts(counts) {
  const pending = (key) => Number(counts[key] || 0) > 0;
  const role = currentAdmin?.role;
  const alerts = {};

  if (role === "admin" || role === "super_admin") {
    alerts["user-approval"] = pending("pending_approvals");
  }
  if (["admin", "super_admin", "staff"].includes(role)) {
    const appointmentRequests =
      pending("pending_appointments") || pending("pending_reschedule_requests");
    alerts["appointment-management"] = appointmentRequests;
    alerts["appointment-monitoring"] = appointmentRequests;
    alerts["reservation-management"] = pending("pending_reservations");
    alerts["reservation-monitoring"] = pending("pending_reservations");
    alerts["patient-check-in"] = pending("waiting_patients");
  }
  if (role === "veterinarian") {
    alerts["appointment-schedule"] =
      pending("pending_appointments") || pending("emergency_triage_alerts");
    alerts["patient-management"] =
      pending("waiting_patients") || pending("emergency_triage_alerts");
    alerts["consultation-management"] = pending("pending_consultations");
    alerts["pet-medical-records"] = pending("pending_medical_records");
  }

  menu.querySelectorAll(".admin-menu-item").forEach((item) => {
    const hasAlert = Boolean(alerts[item.dataset.page]);
    item.classList.toggle("has-alert", hasAlert);
    item.setAttribute(
      "aria-label",
      hasAlert ? `${item.textContent.trim()}, pending items need review` : item.textContent.trim(),
    );
    if (hasAlert) item.title = "May mga nakabinbing item na kailangang suriin.";
    else item.removeAttribute("title");
  });
}

async function refreshSidebarAlerts() {
  if (!currentAdmin || sidebarAlertRefreshInFlight) return;
  sidebarAlertRefreshInFlight = true;
  try {
    const result = await adminRequest("dashboard");
    updateSidebarAlerts(result.counts || {});
  } catch (error) {
    console.error("Could not refresh sidebar alerts.", error);
  } finally {
    sidebarAlertRefreshInFlight = false;
  }
}

async function adminRequest(action, data = {}, needsCsrf = false) {
  let response;
  try {
    response = await fetch(adminApi, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        ...(needsCsrf && csrfToken ? { "X-CSRF-Token": csrfToken } : {}),
      },
      body: JSON.stringify({ action, ...data }),
    });
  } catch (error) {
    if (error instanceof TypeError) {
      throw new Error("Hindi maabot ang admin API. Tiyaking PHP hosting ang gamit at tumatakbo ang server at database.");
    }
    throw error;
  }

  const text = await response.text();
  let result;
  try {
    result = JSON.parse(text);
  } catch {
    throw new Error(`Hindi inaasahang sagot ng server (HTTP ${response.status}).`);
  }
  if (!response.ok) {
    throw new Error(result.message || "Hindi naproseso ang admin request.");
  }
  return result;
}

function makeElement(tag, className = "", text = "") {
  const element = document.createElement(tag);
  if (className) element.className = className;
  element.textContent = text;
  return element;
}

function formatCurrency(value) {
  return new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(Number(value || 0));
}

function renderRequests(requests) {
  pageContent.replaceChildren();
  const toolbar = makeElement("div", "request-actions");
  const refreshButton = makeElement("button", "button button-secondary", "Refresh requests");
  refreshButton.type = "button";
  refreshButton.addEventListener("click", loadRequests);
  toolbar.append(refreshButton);
  if (["admin", "super_admin"].includes(currentAdmin.role)) {
    const historyButton = makeElement("button", "button button-secondary", "View approval history");
    historyButton.type = "button";
    historyButton.addEventListener("click", loadApprovalHistory);
    toolbar.append(historyButton);
  }
  pageContent.append(toolbar);
  if (!requests.length) {
    pageContent.append(makeElement("div", "admin-empty", "Walang pending na access request sa ngayon."));
    return;
  }

  const list = makeElement("div", "request-list");
  requests.forEach((request) => {
    const card = makeElement("article", "request-card");
    const details = document.createElement("div");
    const requiredDocuments = {
      client: "Pet ownership or vaccination record",
      staff: "Valid ID or proof of employment",
      veterinarian: "Professional license",
      admin: "ID and proof of clinic system authorization",
    };
    details.append(
      makeElement("span", "request-role", `${request.account_type} / ${request.status}`),
      makeElement("h2", "", request.full_name),
      makeElement("p", "", request.email),
      makeElement("p", "", request.phone),
      makeElement("p", "", request.address),
      makeElement(
        "p",
        "",
        `Required document: ${requiredDocuments[request.account_type] || "Identity and role document"}. Verify receipt before approval.`,
      ),
      makeElement(
        "p",
        "",
        request.email_verified_at
          ? "Email verified"
          : "Email not verified. Admin may still approve after reviewing the required document.",
      ),
    );
    const actions = makeElement("div", "request-actions");
    const approve = makeElement("button", "button button-primary", "Approve");
    approve.type = "button";
    approve.addEventListener("click", () => reviewRequest(request.id, "approve"));
    const reject = makeElement("button", "button button-danger", "Reject");
    reject.type = "button";
    reject.addEventListener("click", () => reviewRequest(request.id, "reject"));
    actions.append(approve, reject);
    card.append(details, actions);
    list.append(card);
  });
  pageContent.append(list);
}

async function loadApprovalHistory() {
  pageContent.replaceChildren(makeElement("div", "admin-empty", "Loading approval history..."));
  try {
    const result = await adminRequest("approval-history");
    const rows = result.requests.map((request) => [
      request.id,
      request.full_name,
      request.email,
      request.account_type,
      request.status,
      request.reviewed_by_name || "—",
      request.review_note || "—",
      request.reviewed_at || "—",
    ]);
    pageContent.replaceChildren(
      makeElement("h2", "module-subheading", "Approval History"),
      dataTable(["ID", "Name", "Email", "Role", "Status", "Reviewed by", "Review note", "Reviewed at"], rows),
    );
  } catch (error) {
    pageContent.replaceChildren(makeElement("div", "admin-empty", error.message));
  }
}

async function loadRequests() {
  if (!currentAdmin) return;
  if (!["admin", "super_admin"].includes(currentAdmin.role)) {
    pageContent.replaceChildren(
      makeElement(
        "div",
        "admin-empty",
        `Approved ${currentAdmin.role} account. Access requests are handled by Admin.`,
      ),
    );
    return;
  }

  pageContent.replaceChildren(makeElement("div", "admin-empty", "Loading access requests..."));
  try {
    const result = await adminRequest("list");
    renderRequests(result.requests);
  } catch (error) {
    pageContent.replaceChildren(makeElement("div", "admin-empty", error.message));
  }
}

function renderDashboard() {
  pageContent.replaceChildren(makeElement("div", "admin-empty", "Loading system overview..."));
  adminRequest("dashboard").then((result) => {
    updateSidebarAlerts(result.counts || {});
    if (currentAdmin.role === "staff") {
      renderStaffDashboard(result);
      return;
    }
    if (currentAdmin.role === "veterinarian") {
      renderVeterinarianDashboard(result);
      return;
    }
    const counts = result.counts;
    const intro = makeElement("div", "dashboard-welcome");
    intro.append(
      makeElement("p", "dashboard-kicker", "NVP ANIMAL CLINIC · SYSTEM OVERVIEW"),
      makeElement("h2", "", `Welcome, ${currentAdmin.full_name}`),
    );
    const metrics = makeElement("div", "admin-metrics");
    [
      ["Registered Clients", counts.clients],
      ["Registered Pets", counts.pets],
      ["Veterinarians", counts.veterinarians],
      ["Clinic Staff", counts.staff],
      ["Pending Approvals", counts.pending_approvals],
      ["Pending Appointments", counts.pending_appointments],
      ["RED Emergency Alerts",counts.emergency_triage_alerts || 0],
      ["Today's Appointments", counts.today_appointments],
      ["Pending Reservations", counts.pending_reservations],
      ["Completed Reservations", counts.completed_reservations],
      ["Completed Consultations", counts.completed_consultations],
      ["Total Clinic Income", formatCurrency(counts.total_income)],
      ["Today's Income", formatCurrency(counts.today_income)],
      ["Monthly Income", formatCurrency(counts.monthly_income)],
    ].forEach(([label, count]) => {
      const card = makeElement("article", "admin-metric");
      card.append(makeElement("strong", "", String(count)), makeElement("span", "", label));
      metrics.append(card);
    });
    const activityHeading = makeElement("h2", "module-subheading", "Recent System Activities");
    const activityRows = result.activities.map((activity) => [
      activity.created_at,
      activity.full_name || "System",
      activity.role || "—",
      activity.action,
    ]);
    const scheduleHeading = makeElement("h2", "module-subheading", "Today's Appointment Schedule");
    const scheduleRows = result.appointments.map((appointment) => [
      appointment.appointment_at,
      appointment.client_name,
      appointment.pet_name,
      appointment.triage_level?.toUpperCase() || "GREEN",
      appointment.veterinarian_name || "Unassigned",
      appointment.status,
    ]);
    const emergencyRows = result.emergency_triage.map((item) => [
      item.created_at,item.pet_name,`${item.species} · ${item.client_name} · ${item.client_phone || "No phone on file"}`,
      item.symptoms,item.selected_flags,item.recommendation,
    ]);
    pageContent.replaceChildren(
      intro,
      metrics,
      makeElement("h2","module-subheading emergency-triage-heading",`RED Emergency Alerts · ${counts.emergency_triage_alerts || 0} awaiting veterinary review`),
      dataTable(["Reported","Patient","Owner / contact","Reported symptoms","Warning signs","Guidance"],emergencyRows),
      activityHeading,
      dataTable(["Date/time", "User", "Role", "Activity"], activityRows),
      scheduleHeading,
      dataTable(["Schedule", "Client", "Pet", "Priority", "Veterinarian", "Status"], scheduleRows),
      makeElement("h2", "module-subheading", "Monthly Clinic Performance"),
      dataTable(
        ["Month", "New clients", "Appointments", "Consultations", "Paid income"],
        result.monthly_performance.map((row) => [
          row.period,
          row.clients,
          row.appointments,
          row.consultations,
          formatCurrency(row.income),
        ]),
      ),
    );
  }).catch((error) => {
    pageContent.replaceChildren(makeElement("div", "admin-empty", error.message));
  });
}

function renderVeterinarianDashboard(result) {
  const counts = result.counts;
  const intro = makeElement("div", "dashboard-welcome");
  intro.append(
    makeElement("p", "dashboard-kicker", "NVP ANIMAL CLINIC · VETERINARIAN ACCESS"),
    makeElement("h2", "", `Welcome, ${currentAdmin.full_name}`),
    makeElement("p", "", "Daily clinical overview and assigned patient activity."),
  );
  const metrics = makeElement("div", "admin-metrics");
  [
    ["Today's Appointments", counts.today_appointments],
    ["RED Emergency Alerts",counts.emergency_triage_alerts || 0],
    ["Pending Consultations", counts.pending_consultations],
    ["Assigned Patients", counts.assigned_patients],
    ["Waiting Patients", counts.waiting_patients],
    ["Ongoing Consultations", counts.ongoing_consultations],
    ["Completed Consultations", counts.completed_consultations],
    ["Follow-up Appointments", counts.follow_up_appointments],
    ["Upcoming Vaccinations", counts.upcoming_vaccinations],
    ["Pending Medical Records", counts.pending_medical_records],
  ].forEach(([label, count]) => {
    const card = makeElement("article", "admin-metric");
    card.append(makeElement("strong", "", String(count ?? 0)), makeElement("span", "", label));
    metrics.append(card);
  });
  const queueRows = result.patient_queue.map((item) => [
    `Queue #${String(item.queue_number).padStart(3, "0")}`,
    item.triage_level?.toUpperCase() || "GREEN",
    item.service_name || "Consultation",
    item.client_name,
    item.pet_name,
    item.consultation_status.replaceAll("_", " "),
  ]);
  const activityRows = result.recent_patient_activities.map((item) => [
    item.activity_at,item.activity,item.pet_name,item.client_name,
  ]);
  const followUpRows = result.follow_ups.map((item) => [
    item.follow_up_date,item.pet_name,item.owner_name,item.follow_up_instructions,item.follow_up_status,
  ]);
  const vaccinationRows = result.upcoming_vaccinations.map((item) => [
    item.next_vaccination_date,item.pet_name,item.owner_name,item.vaccine_name,
  ]);
  const emergencyRows = result.emergency_triage.map((item) => [
    item.created_at,
    item.pet_name,
    `${item.species} · ${item.client_name} · ${item.client_phone || "No phone on file"}`,
    item.symptoms,
    item.selected_flags,
    item.recommendation,
  ]);
  const emergencyHeading = makeElement(
    "h2",
    "module-subheading emergency-triage-heading",
    `RED Emergency Alerts · ${counts.emergency_triage_alerts || 0} awaiting veterinary review`,
  );
  const emergencySection = makeElement("section","emergency-triage-section");
  emergencySection.append(
    emergencyHeading,
    dataTable(["Reported","Patient","Owner / contact","Reported symptoms","Warning signs","Guidance"],emergencyRows),
  );
  pageContent.replaceChildren(
    intro,
    metrics,
    emergencySection,
    makeElement("h2", "module-subheading", "Today's Consultation Queue"),
    dataTable(["Queue","Priority","Requested service","Pet owner","Patient","Status"], queueRows),
    makeElement("h2", "module-subheading", "Today's Assigned Appointments"),
    dataTable(["Priority","Time","Appointment","Client","Patient","Species / breed","Service","Status"], result.today_appointments.map((item) => [
      item.triage_level?.toUpperCase() || "GREEN",item.appointment_at,item.id,item.client_name,item.pet_name,
      `${item.species}${item.breed ? ` / ${item.breed}` : ""}`,item.service_name,item.status,
    ])),
    makeElement("h2", "module-subheading", "Today's Work Schedule"),
    makeElement("p", "admin-intro", `${result.work_schedule.specialization || "Veterinarian"} · ${result.work_schedule.availability_schedule || "No recurring schedule set"}`),
    makeElement("h2", "module-subheading", "Pending Follow-Ups"),
    dataTable(["Follow-up date","Patient","Owner","Instructions","Status"], followUpRows),
    makeElement("h2", "module-subheading", "Upcoming Vaccinations (30 days)"),
    dataTable(["Due date","Patient","Owner","Vaccine"], vaccinationRows),
    makeElement("h2", "module-subheading", "Recent Patient Activities"),
    dataTable(["Date/time","Activity","Patient","Owner"], activityRows),
  );
}

function renderStaffDashboard(result) {
  const counts = result.counts;
  const intro = makeElement("div", "dashboard-welcome");
  intro.append(
    makeElement("p", "dashboard-kicker", "NVP ANIMAL CLINIC · STAFF ACCESS"),
    makeElement("h2", "", `Welcome, ${currentAdmin.full_name}`),
  );
  const metrics = makeElement("div", "admin-metrics");
  [
    ["Today's Appointments", counts.today_appointments],
    ["RED Emergency Alerts",counts.emergency_triage_alerts || 0],
    ["Pending Appointments", counts.pending_appointments],
    ["Today's Reservations", counts.today_reservations],
    ["Pending Reservations", counts.pending_reservations],
    ["Registered Pets", counts.pets],
    ["Pet Owners", counts.clients],
    ["Checked-In Patients", counts.checked_in_patients],
    ["Waiting Patients", counts.waiting_patients],
    ["Completed Consultations Today", counts.today_consultations],
    ["Today's Payments", counts.today_payment_transactions],
  ].forEach(([label, count]) => {
    const card = makeElement("article", "admin-metric");
    card.append(makeElement("strong", "", String(count ?? 0)), makeElement("span", "", label));
    metrics.append(card);
  });
  const activityRows = result.activities.map((activity) => [
    activity.created_at,
    activity.full_name || "System",
    activity.role || "—",
    activity.action,
  ]);
  const appointmentRows = result.appointments.map((appointment) => [
    appointment.appointment_at,
    appointment.client_name,
    appointment.pet_name,
    appointment.veterinarian_name || "Unassigned",
    appointment.status,
  ]);
  const reservationRows = result.today_reservations.map((reservation) => [
    reservation.reservation_at,
    reservation.client_name,
    reservation.pet_name,
    reservation.service_name,
    reservation.status,
  ]);
  const queueRows = result.patient_queue.map((patient) => [
    `Queue #${String(patient.queue_number).padStart(3, "0")}`,
    patient.pet_name,
    patient.client_name,
    patient.service_name || "Consultation",
    patient.veterinarian_name || "Unassigned",
    patient.consultation_status,
  ]);
  const upcomingRows = result.upcoming_appointments.map((appointment) => [
    appointment.appointment_at,
    appointment.client_name,
    appointment.pet_name,
    appointment.triage_level?.toUpperCase() || "GREEN",
    appointment.service_name,
    appointment.veterinarian_name || "Unassigned",
    appointment.status,
  ]);
  const emergencyRows = result.emergency_triage.map((item) => [
    item.created_at,item.pet_name,`${item.species} · ${item.client_name} · ${item.client_phone || "No phone on file"}`,
    item.symptoms,item.selected_flags,item.recommendation,
  ]);
  pageContent.replaceChildren(
    intro,
    metrics,
    makeElement("h2","module-subheading emergency-triage-heading",`RED Emergency Alerts · ${counts.emergency_triage_alerts || 0} awaiting veterinary review`),
    dataTable(["Reported","Patient","Owner / contact","Reported symptoms","Warning signs","Guidance"],emergencyRows),
    makeElement("h2", "module-subheading", "Today's Patient Queue"),
    dataTable(["Queue", "Pet", "Owner", "Service", "Veterinarian", "Consultation status"], queueRows),
    makeElement("h2", "module-subheading", "Today's Appointments"),
    dataTable(["Schedule", "Client", "Pet", "Veterinarian", "Status"], appointmentRows),
    makeElement("h2", "module-subheading", "Today's Reservations"),
    dataTable(["Schedule", "Client", "Pet", "Service", "Status"], reservationRows),
    makeElement("h2", "module-subheading", "Upcoming Appointments"),
    dataTable(["Schedule", "Client", "Pet", "Priority", "Service", "Veterinarian", "Status"], upcomingRows),
    makeElement("h2", "module-subheading", "Recent Clinic Activities"),
    dataTable(["Date/time", "User", "Role", "Activity"], activityRows),
  );
}

function dataTable(headers, rows) {
  if (!rows.length) return makeElement("div", "admin-empty", "No records found.");
  const wrapper = makeElement("div", "admin-table-wrap");
  const table = makeElement("table", "admin-data-table");
  const head = document.createElement("thead");
  const headerRow = document.createElement("tr");
  headers.forEach((header) => headerRow.append(makeElement("th", "", header)));
  head.append(headerRow);
  const body = document.createElement("tbody");
  rows.forEach((row) => {
    const tr = document.createElement("tr");
    row.forEach((cell) => {
      const td = document.createElement("td");
      if (cell instanceof Node) td.append(cell);
      else td.textContent = cell === null || cell === undefined || cell === "" ? "—" : String(cell);
      tr.append(td);
    });
    body.append(tr);
  });
  table.append(head, body);
  wrapper.append(table);
  return wrapper;
}

function moduleField(form, labelText, name, value = "", type = "text", required = false) {
  const label = makeElement("label", "module-field", labelText);
  const input = document.createElement("input");
  input.name = name;
  input.type = type;
  input.value = value ?? "";
  if (required) input.required = true;
  if (type === "number") {
    input.min = "0";
    input.step = ["price", "amount", "proposed_price", "additional_charges", "weight_kg"].includes(name)
      ? "0.01"
      : ["age_years","body_temperature"].includes(name)
        ? "0.1"
        : "1";
  }
  label.append(input);
  form.append(label);
  return input;
}

function moduleTextarea(form, labelText, name, value = "", required = false) {
  const label = makeElement("label", "module-field", labelText);
  const input = document.createElement("textarea");
  input.name = name;
  input.value = value ?? "";
  input.rows = 3;
  if (required) input.required = true;
  label.append(input);
  form.append(label);
  return input;
}

function moduleSelect(form, labelText, name, options, selected = "") {
  const label = makeElement("label", "module-field", labelText);
  const select = document.createElement("select");
  select.name = name;
  options.forEach(([value, title]) => {
    const option = document.createElement("option");
    option.value = value;
    option.textContent = title;
    option.selected = value === String(selected);
    select.append(option);
  });
  label.append(select);
  form.append(label);
  return select;
}

function moduleForm(title, onSubmit) {
  const form = document.createElement("form");
  form.className = "admin-module-form";
  form.append(makeElement("h2", "module-subheading", title));
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      await onSubmit(Object.fromEntries(new FormData(form).entries()));
    } catch (error) {
      adminMessage.textContent = error.message;
      adminMessage.classList.remove("is-success");
    } finally {
      button.disabled = false;
    }
  });
  return form;
}

function moduleSubmit(form, label = "Save") {
  const button = makeElement("button", "button button-primary", label);
  button.type = "submit";
  form.append(button);
}

async function moduleSaved(message, pageKey) {
  adminMessage.textContent = message;
  adminMessage.classList.add("is-success");
  await loadAdminModule(pageKey);
  await refreshSidebarAlerts();
}

function currentRoleCanManage(moduleKey) {
  const role = currentAdmin?.role;
  if (role === "admin" || role === "super_admin") return true;
  if (role === "staff") return ["pet-records", "appointment-management", "reservation-management", "payment-management", "notifications"].includes(moduleKey);
  if (role === "veterinarian") return moduleKey === "medical-records";
  return false;
}

async function loadAdminModule(key) {
  if (key === "dashboard") return renderDashboard();
  pageContent.replaceChildren(makeElement("div", "admin-empty", "Loading records..."));
  try {
    if (key === "user-approval") return loadRequests();
    if (key === "user-management") return await renderUsers();
    if (key === "staff-management") return await renderStaffManagement();
    if (key === "pet-owner-management") return await renderPetOwners();
    if (key === "role-management") return await renderPermissions();
    if (key === "patient-management" && currentAdmin.role === "veterinarian") return await renderClinicalPatients();
    if (key === "pet-records-monitoring") return await renderPetRecordsMonitoring();
    if (key === "pet-records" || key === "pet-records-monitoring" || key === "patient-management") return await renderPets();
    if (key === "appointment-management" || key === "appointment-monitoring" || key === "appointment-schedule") return await renderAppointments();
    if (key === "reservation-management" || key === "reservation-monitoring") return await renderReservations();
    if (key === "veterinarian-management") return await renderVeterinarians();
    if (key === "veterinarian-schedule") return await renderVeterinarianSchedule();
    if (key === "patient-check-in") return await renderPatientCheckIn();
    if (key === "service-management") return await renderServices();
    if (key === "pet-medical-records" && currentAdmin.role === "veterinarian") return await renderVeterinarianRecords();
    if (key === "consultation-management") return await renderConsultations();
    if (key === "diagnosis-management") return await renderDiagnoses();
    if (key === "treatment-management") return await renderTreatments();
    if (key === "vaccination-records") return await renderVaccinations();
    if (key === "prescription-management") return await renderPrescriptions();
    if (key === "medical-certificates") return await renderMedicalCertificates();
    if (key === "follow-up-monitoring") return await renderFollowUps();
    if (key === "medical-records") return await renderMedicalRecords();
    if (key === "notifications") return await renderNotifications();
    if (key === "reports-analytics" || key === "reports") return await renderReports();
    if (key === "financial-reports") return await renderFinancialReports();
    if (key === "payment-management") return await renderPayments();
    if (key === "my-profile") return await renderMyProfile();
    if (key === "audit-logs") return await renderAuditLogs();
    if (key === "system-settings") return await renderSettings();
    pageContent.replaceChildren(makeElement("div", "admin-empty", "This module is not available."));
  } catch (error) {
    pageContent.replaceChildren(makeElement("div", "admin-empty", error.message));
  }
}

async function renderUsers() {
  const result = await adminRequest("users-list");
  const canManage = currentRoleCanManage("user-management");
  const search = document.createElement("input");
  search.type = "search";
  search.placeholder = "Search name, email, role, or phone";
  search.className = "module-search";
  const tableSlot = document.createElement("div");
  function draw(query = "") {
    const term = query.toLowerCase();
    const rows = result.users.filter((user) =>
      [user.full_name, user.email, user.role, user.phone].some((value) => String(value || "").toLowerCase().includes(term)),
    ).map((user) => {
      const actions = makeElement("div", "module-actions");
      const edit = makeElement("button", "button button-secondary", "Edit");
      edit.type = "button";
      edit.addEventListener("click", async () => {
        const name = window.prompt("Full name", user.full_name);
        if (name === null) return;
        const email = window.prompt("Email address", user.email);
        if (email === null) return;
        let role = user.role;
        if (user.user_type === "staff") {
          role = window.prompt("Role (admin, staff, veterinarian)", user.role);
          if (role === null) return;
        }
        try {
          await adminRequest("user-update", {
            id: user.id, user_type: user.user_type, full_name: name, email, phone: user.phone || "", role,
          }, true);
          await moduleSaved("User updated.", "user-management");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      const status = makeElement("button", "button button-secondary", Number(user.is_active) ? "Deactivate" : "Activate");
      status.type = "button";
      status.addEventListener("click", async () => {
        try {
          const value = Number(user.is_active) ? 0 : 1;
          await adminRequest("user-status", { id: user.id, user_type: user.user_type, is_active: value }, true);
          await moduleSaved("User status updated.", "user-management");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      const reset = makeElement("button", "button button-secondary", "Reset password");
      reset.type = "button";
      reset.addEventListener("click", async () => {
        const password = window.prompt("New password (at least 8 characters)");
        if (password === null) return;
        try {
          await adminRequest("user-reset-password", { id: user.id, user_type: user.user_type, password }, true);
          adminMessage.textContent = "Password reset successfully.";
          adminMessage.classList.add("is-success");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      if (canManage) actions.append(edit, status, reset);
      return [user.id, user.full_name, user.email, user.phone, user.role, Number(user.is_active) ? "Active" : "Inactive", canManage ? actions : "Read only"];
    });
    tableSlot.replaceChildren(dataTable(["ID", "Full name", "Email", "Contact", "Role", "Status", "Actions"], rows));
  }
  search.addEventListener("input", () => draw(search.value));
  draw();
  pageContent.replaceChildren(search, tableSlot);
}

async function renderPetOwners() {
  const result = await adminRequest("pet-owners-list");
  const search = document.createElement("input");
  search.type = "search";
  search.placeholder = "Search pet owner name, contact, or email";
  search.className = "module-search";
  const tableSlot = document.createElement("div");
  const historySlot = document.createElement("div");
  function draw(query = "") {
    const term = query.toLowerCase();
    const rows = result.clients.filter((client) =>
      [client.full_name, client.phone, client.email, client.address]
        .some((value) => String(value || "").toLowerCase().includes(term)),
    ).map((client) => {
      const actions = makeElement("div", "module-actions");
      const edit = makeElement("button", "button button-secondary", "Edit information");
      edit.type = "button";
      edit.addEventListener("click", async () => {
        const fullName = window.prompt("Full name", client.full_name);
        if (fullName === null) return;
        const phone = window.prompt("Contact number", client.phone);
        if (phone === null) return;
        const email = window.prompt("Email address", client.email);
        if (email === null) return;
        const address = window.prompt("Home address", client.address);
        if (address === null) return;
        try {
          await adminRequest("pet-owner-update", { id: client.id, full_name: fullName, phone, email, address }, true);
          await moduleSaved("Pet owner information updated.", "pet-owner-management");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      const history = makeElement("button", "button button-secondary", "View profile / history");
      history.type = "button";
      history.addEventListener("click", async () => {
        historySlot.replaceChildren(makeElement("div", "admin-empty", "Loading client history..."));
        try {
          const historyResult = await adminRequest("pet-owner-history", { id: client.id });
          historySlot.replaceChildren(
            makeElement("h2", "module-subheading", `${client.full_name} — Client Profile`),
            makeElement("p", "admin-intro", `ID ${client.id} · ${client.email} · ${client.phone} · ${client.address}`),
            makeElement("h3", "module-subheading", "Appointment History"),
            dataTable(["Appointment", "Date/time", "Pet", "Service", "Veterinarian", "Status"], historyResult.appointments.map((item) => [
              item.id,item.appointment_at,item.pet_name,item.service_name,item.veterinarian_name,item.status,
            ])),
            makeElement("h3", "module-subheading", "Reservation History"),
            dataTable(["Reservation", "Date/time", "Pet", "Service", "Status"], historyResult.reservations.map((item) => [
              item.id,item.reservation_at,item.pet_name,item.service_name,item.status,
            ])),
          );
        } catch (error) {
          historySlot.replaceChildren(makeElement("div", "admin-empty", error.message));
        }
      });
      actions.append(history, edit);
      return [
        client.id,client.full_name,client.phone,client.email,client.address,
        client.registered_pets,client.created_at,actions,
      ];
    });
    tableSlot.replaceChildren(dataTable(
      ["Client ID","Full name","Contact number","Email address","Home address","Registered pets","Registration date","Actions"],
      rows,
    ));
  }
  search.addEventListener("input", () => draw(search.value));
  draw();
  pageContent.replaceChildren(
    makeElement("p", "admin-intro", "View and update basic pet-owner information and review each client's appointment and reservation history."),
    search,
    tableSlot,
    historySlot,
  );
}

async function renderStaffManagement() {
  const result = await adminRequest("staff-list");
  const search = document.createElement("input");
  search.type = "search";
  search.placeholder = "Search staff name, employee code, position, or department";
  search.className = "module-search";
  const tableSlot = document.createElement("div");
  function draw(query = "") {
    const term = query.toLowerCase();
    const rows = result.staff.filter((staff) =>
      [staff.full_name, staff.employee_code, staff.position, staff.department, staff.email]
        .some((value) => String(value || "").toLowerCase().includes(term)),
    ).map((staff) => {
      const actions = makeElement("div", "module-actions");
      const edit = makeElement("button", "button button-secondary", "Edit profile");
      edit.type = "button";
      edit.addEventListener("click", async () => {
        const values = {};
        const fields = [
          ["employee_code", "Employee code", staff.employee_code],
          ["position", "Position", staff.position],
          ["department", "Department", staff.department],
          ["contact_number", "Contact number", staff.contact_number],
          ["responsibilities", "Responsibilities", staff.responsibilities],
          ["work_schedule", "Work schedule", staff.work_schedule],
          ["attendance_summary", "Attendance summary", staff.attendance_summary],
        ];
        for (const [key, label, initial] of fields) {
          values[key] = window.prompt(label, initial);
          if (values[key] === null) return;
        }
        try {
          await adminRequest("staff-save", { id: staff.id, ...values }, true);
          await moduleSaved("Staff profile saved.", "staff-management");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      const status = makeElement("button", "button button-secondary", Number(staff.is_active) ? "Deactivate" : "Activate");
      status.type = "button";
      status.addEventListener("click", async () => {
        try {
          await adminRequest("staff-toggle", {
            id: staff.id,
            is_active: Number(staff.is_active) ? 0 : 1,
          }, true);
          await moduleSaved("Staff account status updated.", "staff-management");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      actions.append(edit, status);
      return [
        staff.id,
        staff.full_name,
        staff.email,
        staff.employee_code || "Not set",
        staff.position || "Not set",
        staff.department || "Not set",
        staff.work_schedule || "Not set",
        staff.attendance_summary || "Not set",
        staff.audited_actions_30d,
        Number(staff.is_active) ? "Active" : "Inactive",
        actions,
      ];
    });
    tableSlot.replaceChildren(dataTable(
      ["ID", "Staff member", "Email", "Employee code", "Position", "Department", "Work schedule", "Attendance summary", "Audited actions (30 days)", "Account", "Actions"],
      rows,
    ));
  }
  search.addEventListener("input", () => draw(search.value));
  draw();
  pageContent.replaceChildren(
    makeElement("p", "admin-intro", "Maintain staff profiles, work details, attendance notes, and recent audited activity."),
    search,
    tableSlot,
  );
}

async function renderPermissions() {
  const result = await adminRequest("permissions-list");
  const heading = makeElement("p", "admin-intro", "Role assignment is managed from User Management. Update view/manage permissions below.");
  const rows = result.permissions.map((permission) => {
    const view = document.createElement("input");
    view.type = "checkbox";
    view.checked = Number(permission.can_view) === 1;
    const manage = document.createElement("input");
    manage.type = "checkbox";
    manage.checked = Number(permission.can_manage) === 1;
    const save = makeElement("button", "button button-secondary", "Save");
    save.type = "button";
    save.addEventListener("click", async () => {
      try {
        await adminRequest("permission-save", {
          role_name: permission.role_name,
          module_key: permission.module_key,
          can_view: Number(view.checked),
          can_manage: Number(manage.checked),
        }, true);
        adminMessage.textContent = "Permission updated.";
        adminMessage.classList.add("is-success");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    return [permission.role_name, permission.module_key, view, manage, save];
  });
  pageContent.replaceChildren(heading, dataTable(["Role", "Module", "Can view", "Can manage", "Action"], rows));
}

async function renderPets() {
  const canManage = currentRoleCanManage("pet-records");
  const [petResult, ownerResult] = await Promise.all([
    adminRequest("pets-list"),
    canManage
      ? adminRequest(currentAdmin.role === "staff" ? "pet-owners-list" : "users-list")
      : Promise.resolve(null),
  ]);
  const owners = currentAdmin.role === "staff"
    ? (ownerResult?.clients || []).map((client) => [String(client.id), `${client.full_name} (${client.email})`])
    : (ownerResult?.users || [])
      .filter((user) => user.user_type === "client")
      .map((user) => [String(user.id), `${user.full_name} (${user.email})`]);
  let form = null;
  if (canManage) {
    form = moduleForm("Register a Pet", async (data) => {
      data.id = form.dataset.petId || 0;
      await adminRequest("pet-save", data, true);
      form.reset();
      delete form.dataset.petId;
      await moduleSaved("Pet profile saved.", "pet-records");
    });
    moduleSelect(form, "Pet owner", "owner_id", owners);
    moduleField(form, "Pet name", "name", "", "text", true);
    moduleField(form, "Type/species", "species", "", "text", true);
    moduleField(form, "Breed", "breed");
    moduleField(form, "Age in years", "age_years", "", "number");
    moduleField(form, "Birthday", "birthday", "", "date");
    moduleField(form, "Weight (kg)", "weight_kg", "", "number");
    moduleField(form, "Color", "color");
    moduleSelect(form, "Sex", "sex", [["unknown", "Unknown"], ["male", "Male"], ["female", "Female"]]);
    moduleSubmit(form, "Save Pet");
  }
  const rows = petResult.pets.map((pet) => {
    const edit = makeElement("button", "button button-secondary", "Edit");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.petId = pet.id;
      form.elements.owner_id.value = pet.owner_id;
      form.elements.name.value = pet.name;
      form.elements.species.value = pet.species;
      form.elements.breed.value = pet.breed;
      form.elements.age_years.value = pet.age_years ?? "";
      form.elements.birthday.value = pet.birthday ?? "";
      form.elements.weight_kg.value = pet.weight_kg ?? "";
      form.elements.color.value = pet.color ?? "";
      form.elements.sex.value = pet.sex;
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    return [
      pet.id,
      pet.name,
      `${pet.species}${pet.breed ? ` / ${pet.breed}` : ""}`,
      pet.age_years ?? "—",
      pet.birthday || "—",
      pet.weight_kg ? `${pet.weight_kg} kg` : "—",
      pet.color || "—",
      pet.sex,
      pet.owner_name,
      pet.owner_email,
      pet.medical_record_count,
      pet.vaccination_record_count,
      pet.created_at,
      canManage ? edit : "Read only",
    ];
  });
  pageContent.replaceChildren(
    ...(form ? [form] : []),
    makeElement("h2", "module-subheading", "Pet Registration History"),
    dataTable(["Pet ID","Pet","Type / Breed","Age","Birthday","Weight","Color","Sex","Owner","Owner email","Medical records","Vaccination entries","Registered","Action"], rows),
  );
}

async function renderPetRecordsMonitoring() {
  await renderPets();
  const records = await adminRequest("medical-records-list");
  pageContent.append(
    makeElement("h2", "module-subheading", "Clinical Record Monitoring"),
    ...clinicalHistorySections(records),
  );
}

async function renderPatientCheckIn() {
  const [appointmentResult, checkinResult] = await Promise.all([
    adminRequest("appointments-list"),
    adminRequest("checkins-list"),
  ]);
  const today = new Date();
  const todayKey = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
  const checkinsByAppointment = new Map(
    checkinResult.checkins.map((checkin) => [String(checkin.appointment_id), checkin]),
  );
  const isVeterinarian = currentAdmin.role === "veterinarian";
  const todaysAppointments = isVeterinarian ? [] : appointmentResult.appointments.filter((item) =>
    String(item.appointment_at).slice(0, 10) === todayKey,
  );
  const appointmentRows = todaysAppointments.map((appointment) => {
    const checkin = checkinsByAppointment.get(String(appointment.id));
    let action = "Approve appointment before check-in";
    if (checkin) {
      action = `Queue #${String(checkin.queue_number).padStart(3, "0")} · ${checkin.consultation_status}`;
    } else if (appointment.status === "approved" && !isVeterinarian) {
      const button = makeElement("button", "button button-primary", "Check In");
      button.type = "button";
      button.addEventListener("click", async () => {
        try {
          const result = await adminRequest("checkin-create", { appointment_id: appointment.id }, true);
          adminMessage.textContent = `${result.message} Queue #${String(result.queue_number).padStart(3, "0")}.`;
          adminMessage.classList.add("is-success");
          await loadAdminModule("patient-check-in");
        } catch (error) {
          adminMessage.textContent = error.message;
          adminMessage.classList.remove("is-success");
        }
      });
      action = button;
    }
    return [
      appointment.id,
      appointment.client_name,
      appointment.client_email,
      `${appointment.pet_name} (${appointment.species})`,
      appointment.service_name,
      appointment.appointment_at,
      appointment.veterinarian_name || "Unassigned",
      appointment.status,
      action,
    ];
  });
  const queueRows = checkinResult.checkins.filter((item) => item.queue_date === todayKey).map((checkin) => {
    const status = document.createElement("select");
    ["waiting","in_consultation","completed"].forEach((value) => {
      const option = document.createElement("option");
      option.value = value;
      option.textContent = value.replaceAll("_", " ");
      option.selected = value === checkin.consultation_status;
      status.append(option);
    });
    const actions = makeElement("div", "module-actions");
    const save = makeElement("button", "button button-secondary", "Update status");
    save.type = "button";
    save.addEventListener("click", async () => {
      try {
        await adminRequest("checkin-update", {
          id: checkin.id,
          consultation_status: status.value,
          checked_out: 0,
          notes: checkin.notes || "",
        }, true);
        await moduleSaved("Patient queue updated.", "patient-check-in");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    actions.append(save);
    if (checkin.consultation_status === "completed" && !checkin.checked_out_at) {
      const checkout = makeElement("button", "button button-primary", "Check Out");
      checkout.type = "button";
      checkout.addEventListener("click", async () => {
        try {
          await adminRequest("checkin-update", {
            id: checkin.id,
            consultation_status: "completed",
            checked_out: 1,
            notes: checkin.notes || "",
          }, true);
          await moduleSaved("Patient checked out.", "patient-check-in");
        } catch (error) {
          adminMessage.textContent = error.message;
        }
      });
      actions.append(checkout);
    }
    return [
      `Queue #${String(checkin.queue_number).padStart(3, "0")}`,
      checkin.appointment_id,
      checkin.client_name,
      `${checkin.pet_name} (${checkin.species})`,
      checkin.service_name,
      checkin.checked_in_at,
      checkin.veterinarian_name || "Unassigned",
      status,
      checkin.checked_out_at ? `Checked out ${checkin.checked_out_at}` : "Not checked out",
      actions,
    ];
  });
  const contents = [];
  if (!isVeterinarian) {
    contents.push(
      makeElement("h2", "module-subheading", "Today's Appointment List"),
      dataTable(["Appointment ID","Client","Contact","Pet","Service","Schedule","Veterinarian","Appointment status","Check-in"], appointmentRows),
    );
  }
  contents.push(
    makeElement("h2", "module-subheading", "Today's Patient Queue"),
    dataTable(["Queue","Appointment","Client","Pet","Service","Arrival time","Veterinarian","Consultation status","Check-out","Actions"], queueRows),
    makeElement("h2", "module-subheading", "Check-In History (Last 7 Days)"),
    dataTable(["Queue","Appointment","Client","Pet","Service","Arrival time","Consultation","Check-out"], checkinResult.checkins.map((item) => [
      `#${String(item.queue_number).padStart(3, "0")} · ${item.queue_date}`,
      item.appointment_id,
      item.client_name,
      `${item.pet_name} (${item.species})`,
      item.service_name,
      item.checked_in_at,
      item.consultation_status.replaceAll("_", " "),
      item.checked_out_at || "Not checked out",
    ])),
  );
  pageContent.replaceChildren(...contents);
}

async function renderVeterinarianSchedule() {
  const controls = document.createElement("div");
  controls.className = "schedule-controls";
  const range = moduleSelect(controls, "Schedule view", "range", [["day","Daily"],["week","Weekly"]], "week");
  const date = moduleField(controls, "Start date", "start_date", "", "date", true);
  const now = new Date();
  date.value = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
  const results = document.createElement("div");
  const loadSchedule = async () => {
    results.replaceChildren(makeElement("div", "admin-empty", "Loading veterinarian schedule..."));
    try {
      const result = await adminRequest("veterinarian-schedule", {
        range: range.value,
        start_date: date.value,
      });
      results.replaceChildren(
        makeElement("h2", "module-subheading", `Veterinarian Availability (${result.start_date} to ${result.end_date})`),
        dataTable(["Veterinarian","Specialization","Available days / hours"], result.veterinarians.map((vet) => [
          vet.full_name,vet.specialization,vet.availability_schedule,
        ])),
        makeElement("h2", "module-subheading", "Assigned Appointments"),
        dataTable(["Schedule","Veterinarian","Client","Pet","Service","Status"], result.appointments.map((item) => [
          item.appointment_at,item.veterinarian_name || "Unassigned",item.client_name,
          item.pet_name,item.service_name,item.status,
        ])),
        makeElement("h2", "module-subheading", "Unavailable Schedules"),
        dataTable(["Veterinarian","Unavailable from","Unavailable until","Reason"], result.unavailability.map((item) => [
          item.veterinarian_name,item.starts_at,item.ends_at,item.reason,
        ])),
      );
    } catch (error) {
      results.replaceChildren(makeElement("div", "admin-empty", error.message));
    }
  };
  range.addEventListener("change", loadSchedule);
  date.addEventListener("change", loadSchedule);
  pageContent.replaceChildren(controls, results);
  await loadSchedule();
}

function clinicalHistorySections(records) {
  const sections = [
    ["Consultations", ["ID","Date","Patient","Owner","Chief complaint","Findings","Notes","Status"], records.consultations.map((item) => [
      item.id,item.consultation_at,item.pet_name,item.owner_name,item.chief_complaint,
      item.examination_findings,item.consultation_notes,item.status,
    ])],
    ["Diagnoses", ["ID","Consultation","Date","Patient","Diagnosis","Category","Severity","Lab results"], records.diagnoses.map((item) => [
      item.id,item.consultation_reference,item.diagnosis_date,item.pet_name,item.diagnosis_name,
      item.disease_category,item.severity,item.laboratory_results,
    ])],
    ["Treatments", ["ID","Consultation","Date","Patient","Treatment","Medication","Dosage","Status"], records.treatments.map((item) => [
      item.id,item.consultation_reference,item.treatment_date,item.pet_name,item.treatment_description,
      item.medication_administered,item.dosage,item.treatment_status,
    ])],
    ["Vaccination History", ["ID","Patient","Vaccine","Type","Given","Next dose","Lot","Status"], records.vaccinations.map((item) => [
      item.id,item.pet_name,item.vaccine_name,item.vaccine_type,item.vaccination_date,
      item.next_vaccination_date,item.lot_number,item.vaccination_status,
    ])],
    ["Prescription History", ["ID","Patient","Medication","Dosage","Frequency","Duration","Quantity","Status"], records.prescriptions.map((item) => [
      item.id,item.pet_name,item.medication_name,item.dosage,item.frequency,item.duration,item.quantity,item.prescription_status,
    ])],
    ["Medical Certificates", ["ID","Patient","Type","Examination","Issued","Diagnosis","Status"], records.certificates.map((item) => [
      item.id,item.pet_name,item.certificate_type,item.examination_date,item.certificate_date,item.diagnosis,item.certificate_status,
    ])],
    ["Follow-Up History", ["ID","Patient","Date","Instructions","Progress","Status"], records.follow_ups.map((item) => [
      item.id,item.pet_name,item.follow_up_date,item.follow_up_instructions,item.patient_progress,item.follow_up_status,
    ])],
    ["Earlier Medical Records", ["ID","Patient","Consultation","Diagnosis","Treatment","Medication","Vaccination notes"], records.legacy_records.map((item) => [
      item.id,item.pet_name,item.consultation_at,item.diagnosis,item.treatment,item.prescribed_medication,item.vaccination_history,
    ])],
  ];
  return sections.flatMap(([title, headers, rows]) => [
    makeElement("h2", "module-subheading", title),
    dataTable(headers, rows),
  ]);
}

async function renderClinicalPatients() {
  const result = await adminRequest("clinical-patients-list");
  const search = document.createElement("input");
  search.type = "search";
  search.className = "module-search";
  search.placeholder = "Search patient, owner, species, or breed";
  const tableSlot = document.createElement("div");
  const profileSlot = document.createElement("div");
  const draw = (query = "") => {
    const normalized = query.trim().toLowerCase();
    const rows = result.patients
      .filter((patient) => [
        patient.name,patient.owner_name,patient.species,patient.breed,patient.owner_phone,
      ].some((value) => String(value || "").toLowerCase().includes(normalized)))
      .map((patient) => {
        const actions = makeElement("div", "module-actions");
        const view = makeElement("button", "button button-secondary", "View Profile");
        view.type = "button";
        view.addEventListener("click", () => {
          const form = moduleForm(`Clinical Notes — ${patient.name}`, async (data) => {
            data.pet_id = patient.id;
            await adminRequest("clinical-patient-update", data, true);
            await moduleSaved("Patient clinical notes updated.", "patient-management");
          });
          moduleTextarea(form, "Known allergies", "allergies", patient.allergies);
          moduleTextarea(form, "Existing medical conditions", "existing_conditions", patient.existing_conditions);
          moduleSubmit(form, "Save Clinical Notes");
          profileSlot.replaceChildren(
            makeElement("h2", "module-subheading", `${patient.name} · Patient #${patient.id}`),
            dataTable(["Owner","Contact","Email","Species","Breed","Age","Sex","Birthday","Weight","Registered","Current status"], [[
              patient.owner_name,patient.owner_phone,patient.owner_email,
              patient.species,patient.breed,patient.age_years,patient.sex,patient.birthday,
              patient.weight_kg ? `${patient.weight_kg} kg` : "—",
              patient.created_at,patient.current_patient_status,
            ]]),
            form,
            makeElement("h2", "module-subheading", "Patient Consultation History"),
            makeElement("div", "admin-empty", "Select View History to load this patient's clinical records."),
          );
        });
        const history = makeElement("button", "button button-secondary", "View History");
        history.type = "button";
        history.addEventListener("click", async () => {
          try {
            const records = await adminRequest("clinical-records-list", { pet_id: patient.id });
            const form = moduleForm(`Clinical Notes — ${patient.name}`, async (data) => {
              data.pet_id = patient.id;
              await adminRequest("clinical-patient-update", data, true);
              await moduleSaved("Patient clinical notes updated.", "patient-management");
            });
            moduleTextarea(form, "Known allergies", "allergies", patient.allergies);
            moduleTextarea(form, "Existing medical conditions", "existing_conditions", patient.existing_conditions);
            moduleSubmit(form, "Save Clinical Notes");
            profileSlot.replaceChildren(
              makeElement("h2", "module-subheading", `${patient.name} · Patient #${patient.id}`),
              dataTable(["Owner","Contact","Email","Species","Breed","Age","Sex","Birthday","Weight","Registered","Current status"], [[
                patient.owner_name,patient.owner_phone,patient.owner_email,
                patient.species,patient.breed,patient.age_years,patient.sex,patient.birthday,
                patient.weight_kg ? `${patient.weight_kg} kg` : "—",
                patient.created_at,patient.current_patient_status,
              ]]),
              form,
              ...clinicalHistorySections(records),
            );
          } catch (error) {
            profileSlot.replaceChildren(makeElement("div", "admin-empty", error.message));
          }
        });
        actions.append(view, history);
        return [
          patient.id,patient.name,`${patient.species}${patient.breed ? ` / ${patient.breed}` : ""}`,
          patient.age_years,patient.sex,patient.owner_name,patient.owner_phone,
          patient.latest_appointment_at,patient.current_patient_status,actions,
        ];
      });
    tableSlot.replaceChildren(dataTable(
      ["Patient ID","Pet","Animal type / breed","Age","Sex","Owner","Contact","Last appointment","Current status","Profile / history"],
      rows,
    ));
  };
  search.addEventListener("input", () => draw(search.value));
  draw();
  pageContent.replaceChildren(
    makeElement("p", "admin-intro", "Assigned patients are based on your appointments and clinical records."),
    search,
    tableSlot,
    profileSlot,
  );
}

function currentLocalDateTime() {
  const date = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
  return date.toISOString().slice(0, 16);
}

function currentLocalDate() {
  return currentLocalDateTime().slice(0, 10);
}

function clinicalPatientOptions(patients) {
  return [["", "Select a patient"], ...patients.map((patient) => [
    String(patient.id), `${patient.name} — ${patient.owner_name}`,
  ])];
}

function clinicalConsultationOptions(consultations) {
  return [["", "Select a consultation"], ...consultations.map((item) => [
    String(item.id), `#${item.id} · ${item.pet_name} · ${item.consultation_at}`,
  ])];
}

async function renderConsultations() {
  const [patientResult, appointmentResult, checkinResult, records, triageResult] = await Promise.all([
    adminRequest("clinical-patients-list"),
    adminRequest("appointments-list"),
    adminRequest("checkins-list"),
    adminRequest("clinical-records-list"),
    adminRequest("clinical-triage-results-list"),
  ]);
  const form = moduleForm("Consultation Examination", async (data) => {
    data.id = form.dataset.consultationId || 0;
    await adminRequest("clinical-consultation-save", data, true);
    await moduleSaved("Consultation record saved.", "consultation-management");
  });
  const patient = moduleSelect(form, "Patient", "pet_id", clinicalPatientOptions(patientResult.patients));
  patient.required = true;
  const appointment = moduleSelect(form, "Assigned appointment (optional)", "appointment_id", [
    ["", "Not linked"],
    ...appointmentResult.appointments
      .filter((item) => !["cancelled","rejected"].includes(item.status))
      .map((item) => [String(item.id), `#${item.id} · ${item.pet_name} · ${item.appointment_at}`]),
  ]);
  const checkin = moduleSelect(form, "Patient queue item (optional)", "checkin_id", [
    ["", "Not linked"],
    ...checkinResult.checkins
      .filter((item) => !item.checked_out_at &&
        !records.consultations.some((record) => String(record.checkin_id) === String(item.id)))
      .map((item) => [String(item.id), `Queue #${String(item.queue_number).padStart(3, "0")} · ${item.pet_name} · ${item.consultation_status}`]),
  ]);
  const date = moduleField(form, "Consultation date/time", "consultation_at", currentLocalDateTime(), "datetime-local", true);
  moduleField(form, "Chief complaint", "chief_complaint", "", "text", true);
  moduleTextarea(form, "Presenting symptoms", "presenting_symptoms");
  moduleTextarea(form, "Physical examination", "physical_examination");
  moduleField(form, "Body temperature (°C)", "body_temperature", "", "number");
  moduleField(form, "Weight (kg)", "weight_kg", "", "number");
  moduleField(form, "Heart rate (bpm)", "heart_rate", "", "number");
  moduleField(form, "Respiratory rate (breaths/min)", "respiratory_rate", "", "number");
  moduleTextarea(form, "Examination findings", "examination_findings");
  moduleTextarea(form, "Consultation notes", "consultation_notes");
  moduleSelect(form, "Consultation status", "status", [
    ["pending","Pending"],["in_progress","In progress"],["completed","Completed"],["cancelled","Cancelled"],
  ], "in_progress");
  appointment.addEventListener("change", () => {
    const assigned = appointmentResult.appointments.find((item) => String(item.id) === appointment.value);
    if (assigned) patient.value = String(assigned.pet_id);
  });
  checkin.addEventListener("change", () => {
    const queued = checkinResult.checkins.find((item) => String(item.id) === checkin.value);
    if (queued) {
      patient.value = String(queued.pet_id);
      appointment.value = String(queued.appointment_id);
    }
  });
  moduleSubmit(form, "Save Consultation");
  const rows = records.consultations.map((item) => {
    const edit = makeElement("button", "button button-secondary", "Update Consultation");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.consultationId = item.id;
      form.elements.pet_id.value = item.pet_id;
      form.elements.appointment_id.value = item.appointment_id || "";
      if (item.checkin_id && !Array.from(checkin.options).some((option) => option.value === String(item.checkin_id))) {
        checkin.add(new Option(`Existing queue item #${item.checkin_id}`, String(item.checkin_id)));
      }
      form.elements.checkin_id.value = item.checkin_id || "";
      form.elements.consultation_at.value = String(item.consultation_at).replace(" ", "T").slice(0, 16);
      [
        "chief_complaint","presenting_symptoms","physical_examination","body_temperature",
        "weight_kg","heart_rate","respiratory_rate","examination_findings","consultation_notes","status",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    return [
      item.id,item.consultation_at,item.pet_name,item.owner_name,item.chief_complaint,
      item.examination_findings,item.status,edit,
    ];
  });
  const triageRows = triageResult.triage_results.map((item) => {
    const review = makeElement(
      "span",
      `triage-review-status ${item.reviewed_at ? "is-reviewed" : "is-pending"}`,
      item.reviewed_at ? `Reviewed ${item.reviewed_at}` : "Awaiting review",
    );
    if (!item.reviewed_at) {
      const button = makeElement("button","button button-secondary","Acknowledge Review");
      button.type = "button";
      button.addEventListener("click",async () => {
        try {
          await adminRequest("clinical-triage-review",{id:item.id},true);
          await moduleSaved("Preliminary triage result reviewed.","consultation-management");
        } catch (error) {
          adminMessage.textContent = error.message;
          adminMessage.classList.remove("is-success");
        }
      });
      review.append(document.createElement("br"),button);
    }
    return [
      item.classification.toUpperCase(),
      item.created_at,
      `${item.pet_name} · ${item.species}`,
      `${item.owner_name} · ${item.owner_phone || "No phone on file"}`,
      item.symptoms,
      item.selected_flags,
      item.recommendation,
      review,
    ];
  });
  pageContent.replaceChildren(
    makeElement("h2","module-subheading","AI Triage Results · Preliminary Screening"),
    makeElement("p","triage-disclaimer","Rule-based preliminary screening only; not a diagnosis. RED cases require immediate contact with the clinic or an emergency veterinarian."),
    dataTable(["Level","Submitted","Patient","Owner / contact","Symptoms","Warning signs","Guidance","Review"],triageRows),
    form,
    makeElement("h2", "module-subheading", "Consultation History"),
    dataTable(["Consultation ID","Date","Patient","Owner","Chief complaint","Findings","Status","Action"], rows),
  );
}

async function renderDiagnoses() {
  const records = await adminRequest("clinical-records-list");
  const form = moduleForm("Diagnosis Entry", async (data) => {
    data.id = form.dataset.diagnosisId || 0;
    await adminRequest("clinical-diagnosis-save", data, true);
    await moduleSaved("Diagnosis saved.", "diagnosis-management");
  });
  const consultation = moduleSelect(form, "Consultation", "consultation_id", clinicalConsultationOptions(records.consultations));
  consultation.required = true;
  moduleField(form, "Diagnosis date/time", "diagnosis_date", currentLocalDateTime(), "datetime-local", true);
  moduleField(form, "Chief complaint", "chief_complaint");
  moduleTextarea(form, "Clinical findings", "clinical_findings");
  moduleField(form, "Diagnosis name", "diagnosis_name", "", "text", true);
  moduleTextarea(form, "Diagnosis description", "diagnosis_description");
  moduleField(form, "Disease category", "disease_category");
  moduleSelect(form, "Severity", "severity", [
    ["unspecified","Unspecified"],["mild","Mild"],["moderate","Moderate"],["severe","Severe"],["critical","Critical"],
  ]);
  moduleTextarea(form, "Diagnostic notes", "diagnostic_notes");
  moduleTextarea(form, "Laboratory test results", "laboratory_results");
  moduleSubmit(form, "Save Diagnosis");
  const rows = records.diagnoses.map((item) => {
    const edit = makeElement("button", "button button-secondary", "Update");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.diagnosisId = item.id;
      [
        "consultation_id","diagnosis_date","chief_complaint","clinical_findings","diagnosis_name",
        "diagnosis_description","disease_category","severity","diagnostic_notes","laboratory_results",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.elements.diagnosis_date.value = String(item.diagnosis_date).replace(" ", "T").slice(0, 16);
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    return [
      item.id,item.consultation_reference,item.pet_name,item.owner_name,item.diagnosis_date,
      item.diagnosis_name,item.disease_category,item.severity,item.laboratory_results,edit,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Diagnosis History"),
    dataTable(["Diagnosis ID","Consultation","Patient","Owner","Date","Diagnosis","Category","Severity","Lab results","Action"], rows),
  );
}

async function renderTreatments() {
  const records = await adminRequest("clinical-records-list");
  const form = moduleForm("Treatment Plan / Procedure", async (data) => {
    data.id = form.dataset.treatmentId || 0;
    await adminRequest("clinical-treatment-save", data, true);
    await moduleSaved("Treatment record saved.", "treatment-management");
  });
  const consultation = moduleSelect(form, "Consultation", "consultation_id", clinicalConsultationOptions(records.consultations));
  consultation.required = true;
  moduleSelect(form, "Diagnosis reference (optional)", "diagnosis_id", [
    ["", "Not linked"],
    ...records.diagnoses.map((item) => [String(item.id), `#${item.id} · ${item.pet_name} · ${item.diagnosis_name}`]),
  ]);
  moduleField(form, "Treatment date/time", "treatment_date", currentLocalDateTime(), "datetime-local", true);
  moduleField(form, "Treatment type", "treatment_type", "", "text", true);
  moduleTextarea(form, "Treatment description", "treatment_description", "", true);
  moduleTextarea(form, "Medical procedures", "medical_procedures");
  moduleField(form, "Medication administered", "medication_administered");
  moduleField(form, "Dosage", "dosage");
  moduleTextarea(form, "Treatment instructions", "treatment_instructions");
  moduleTextarea(form, "Treatment progress", "treatment_progress");
  moduleSelect(form, "Treatment status", "treatment_status", [
    ["planned","Planned"],["in_progress","In progress"],["completed","Completed"],["cancelled","Cancelled"],
  ]);
  moduleField(form, "Next treatment schedule (optional)", "next_treatment_at", "", "datetime-local");
  moduleSubmit(form, "Save Treatment");
  const rows = records.treatments.map((item) => {
    const edit = makeElement("button", "button button-secondary", "Update");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.treatmentId = item.id;
      [
        "consultation_id","diagnosis_id","treatment_date","treatment_type","treatment_description",
        "medical_procedures","medication_administered","dosage","treatment_instructions",
        "treatment_progress","treatment_status","next_treatment_at",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.elements.treatment_date.value = String(item.treatment_date).replace(" ", "T").slice(0, 16);
      form.elements.next_treatment_at.value = item.next_treatment_at
        ? String(item.next_treatment_at).replace(" ", "T").slice(0, 16)
        : "";
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    return [
      item.id,item.treatment_date,item.pet_name,item.diagnosis_name,item.treatment_type,
      item.treatment_description,item.medication_administered,item.dosage,
      item.next_treatment_at,item.treatment_status,edit,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Treatment History"),
    dataTable(["Treatment ID","Date","Patient","Diagnosis","Type","Description","Medication","Dosage","Next schedule","Status","Action"], rows),
  );
}

async function renderVaccinations() {
  const [patientResult, records] = await Promise.all([
    adminRequest("clinical-patients-list"),
    adminRequest("clinical-records-list"),
  ]);
  const form = moduleForm("Vaccination Record", async (data) => {
    data.id = form.dataset.vaccinationId || 0;
    await adminRequest("vaccination-record-save", data, true);
    await moduleSaved("Vaccination record saved.", "vaccination-records");
  });
  const patient = moduleSelect(form, "Patient", "pet_id", clinicalPatientOptions(patientResult.patients));
  patient.required = true;
  moduleSelect(form, "Consultation (optional)", "consultation_id", [
    ["", "Not linked"], ...clinicalConsultationOptions(records.consultations).slice(1),
  ]);
  moduleField(form, "Vaccine name", "vaccine_name", "", "text", true);
  moduleField(form, "Vaccine type", "vaccine_type");
  moduleField(form, "Vaccination date", "vaccination_date", currentLocalDate(), "date", true);
  moduleField(form, "Dosage", "dosage");
  moduleField(form, "Batch / lot number", "lot_number");
  moduleField(form, "Administered by", "administered_by", currentAdmin.full_name);
  moduleField(form, "Next vaccination date", "next_vaccination_date", "", "date");
  moduleSelect(form, "Vaccination status", "vaccination_status", [
    ["scheduled","Scheduled"],["administered","Administered"],["cancelled","Cancelled"],
  ]);
  moduleTextarea(form, "Notes", "notes");
  moduleSubmit(form, "Save Vaccination");
  const rows = records.vaccinations.map((item) => {
    const edit = makeElement("button", "button button-secondary", "Update");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.vaccinationId = item.id;
      [
        "pet_id","consultation_id","vaccine_name","vaccine_type","vaccination_date","dosage",
        "lot_number","administered_by","next_vaccination_date","vaccination_status","notes",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    return [
      item.id,item.pet_name,item.owner_name,item.vaccine_name,item.vaccine_type,
      item.vaccination_date,item.dosage,item.lot_number,item.administered_by,
      item.next_vaccination_date,item.vaccination_status,edit,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Vaccination History"),
    dataTable(["Vaccination ID","Patient","Owner","Vaccine","Type","Date","Dosage","Batch / lot","Administered by","Next vaccination","Status","Action"], rows),
  );
}

function openClinicalPrintout(title, entries) {
  const printWindow = window.open("", "_blank");
  if (!printWindow) {
    adminMessage.textContent = "Payagan ang pop-up para makapag-print o mag-download ng dokumento.";
    adminMessage.classList.remove("is-success");
    return;
  }
  printWindow.opener = null;
  const doc = printWindow.document;
  doc.title = title;
  const style = doc.createElement("style");
  style.textContent = "body{font:16px Arial,sans-serif;max-width:760px;margin:36px auto;padding:24px;color:#1f2937}h1{text-align:center}table{width:100%;border-collapse:collapse;margin:24px 0}td{padding:10px;border-bottom:1px solid #ddd;vertical-align:top}td:first-child{font-weight:bold;width:32%}@media print{button{display:none}}";
  doc.head.append(style);
  const heading = doc.createElement("h1");
  heading.textContent = "NVP ANIMAL CLINIC";
  const subtitle = doc.createElement("p");
  subtitle.textContent = title;
  const table = doc.createElement("table");
  entries.forEach(([label, value]) => {
    const row = doc.createElement("tr");
    const keyCell = doc.createElement("td");
    keyCell.textContent = label;
    const valueCell = doc.createElement("td");
    valueCell.textContent = String(value ?? "—");
    row.append(keyCell, valueCell);
    table.append(row);
  });
  const print = doc.createElement("button");
  print.type = "button";
  print.textContent = "Print / Save as PDF";
  print.addEventListener("click", () => printWindow.print());
  doc.body.append(heading, subtitle, table, print);
}

async function renderPrescriptions() {
  const [patientResult, records] = await Promise.all([
    adminRequest("clinical-patients-list"),
    adminRequest("clinical-records-list"),
  ]);
  const form = moduleForm("Medication Prescription", async (data) => {
    data.id = form.dataset.prescriptionId || 0;
    await adminRequest("prescription-save", data, true);
    await moduleSaved("Prescription saved.", "prescription-management");
  });
  const patient = moduleSelect(form, "Patient", "pet_id", clinicalPatientOptions(patientResult.patients));
  patient.required = true;
  moduleSelect(form, "Consultation (optional)", "consultation_id", [
    ["", "Not linked"], ...clinicalConsultationOptions(records.consultations).slice(1),
  ]);
  moduleField(form, "Medication name", "medication_name", "", "text", true);
  moduleField(form, "Medication type", "medication_type");
  moduleField(form, "Dosage", "dosage", "", "text", true);
  moduleField(form, "Frequency", "frequency", "", "text", true);
  moduleField(form, "Duration", "duration", "", "text", true);
  moduleField(form, "Quantity", "quantity");
  moduleTextarea(form, "Administration instructions", "administration_instructions");
  moduleField(form, "Prescription date", "prescription_date", currentLocalDate(), "date", true);
  moduleSelect(form, "Prescription status", "prescription_status", [
    ["issued","Issued"],["completed","Completed"],["cancelled","Cancelled"],
  ]);
  moduleSubmit(form, "Issue Prescription");
  const rows = records.prescriptions.map((item) => {
    const actions = makeElement("div", "module-actions");
    const edit = makeElement("button", "button button-secondary", "Update");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.prescriptionId = item.id;
      [
        "pet_id","consultation_id","medication_name","medication_type","dosage","frequency",
        "duration","quantity","administration_instructions","prescription_date","prescription_status",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    const print = makeElement("button", "button button-secondary", "Print Prescription");
    print.type = "button";
    print.addEventListener("click", () => openClinicalPrintout(`Prescription #${item.id}`, [
      ["Patient", item.pet_name],
      ["Owner", item.owner_name],
      ["Medication", item.medication_name],
      ["Medication type", item.medication_type],
      ["Dosage", item.dosage],
      ["Frequency", item.frequency],
      ["Duration", item.duration],
      ["Quantity", item.quantity],
      ["Instructions", item.administration_instructions],
      ["Date", item.prescription_date],
      ["Status", item.prescription_status],
      ["Veterinarian", currentAdmin.full_name],
    ]));
    actions.append(edit, print);
    return [
      item.id,item.pet_name,item.owner_name,item.medication_name,item.medication_type,
      item.dosage,item.frequency,item.duration,item.quantity,item.prescription_date,
      item.prescription_status,actions,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Prescription History"),
    dataTable(["Prescription ID","Patient","Owner","Medication","Type","Dosage","Frequency","Duration","Quantity","Date","Status","Actions"], rows),
  );
}

async function renderMedicalCertificates() {
  const [patientResult, records] = await Promise.all([
    adminRequest("clinical-patients-list"),
    adminRequest("clinical-records-list"),
  ]);
  const form = moduleForm("Medical Certificate", async (data) => {
    data.id = form.dataset.certificateId || 0;
    await adminRequest("medical-certificate-save", data, true);
    await moduleSaved("Medical certificate saved.", "medical-certificates");
  });
  const patient = moduleSelect(form, "Patient", "pet_id", clinicalPatientOptions(patientResult.patients));
  patient.required = true;
  moduleSelect(form, "Consultation (optional)", "consultation_id", [
    ["", "Not linked"], ...clinicalConsultationOptions(records.consultations).slice(1),
  ]);
  moduleField(form, "Certificate type", "certificate_type", "", "text", true);
  moduleField(form, "Examination date", "examination_date", currentLocalDate(), "date", true);
  moduleTextarea(form, "Medical findings", "medical_findings", "", true);
  moduleTextarea(form, "Diagnosis", "diagnosis");
  moduleField(form, "Vaccination status", "vaccination_status");
  moduleField(form, "Certificate date", "certificate_date", currentLocalDate(), "date", true);
  moduleTextarea(form, "Certificate remarks", "certificate_remarks");
  moduleSelect(form, "Certificate status", "certificate_status", [["issued","Issued"],["revoked","Revoked"]]);
  moduleSubmit(form, "Generate Certificate");
  const rows = records.certificates.map((item) => {
    const actions = makeElement("div", "module-actions");
    const edit = makeElement("button", "button button-secondary", "Update");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.certificateId = item.id;
      [
        "pet_id","consultation_id","certificate_type","examination_date","medical_findings",
        "diagnosis","vaccination_status","certificate_date","certificate_remarks","certificate_status",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    const print = makeElement("button", "button button-secondary", "Print / Download");
    print.type = "button";
    print.addEventListener("click", () => openClinicalPrintout(`Medical Certificate #${item.id}`, [
      ["Patient", item.pet_name],
      ["Species", item.species],
      ["Owner", item.owner_name],
      ["Certificate type", item.certificate_type],
      ["Examination date", item.examination_date],
      ["Medical findings", item.medical_findings],
      ["Diagnosis", item.diagnosis],
      ["Vaccination status", item.vaccination_status],
      ["Certificate date", item.certificate_date],
      ["Remarks", item.certificate_remarks],
      ["Veterinarian", currentAdmin.full_name],
      ["License number", item.license_number],
      ["Certificate status", item.certificate_status],
    ]));
    actions.append(edit, print);
    return [
      item.id,item.pet_name,item.owner_name,item.certificate_type,item.examination_date,
      item.diagnosis,item.vaccination_status,item.certificate_date,item.certificate_status,actions,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Certificate History"),
    dataTable(["Certificate ID","Patient","Owner","Type","Examination","Diagnosis","Vaccination","Issued","Status","Actions"], rows),
  );
}

async function renderFollowUps() {
  const [patientResult, records] = await Promise.all([
    adminRequest("clinical-patients-list"),
    adminRequest("clinical-records-list"),
  ]);
  const form = moduleForm("Schedule Follow-Up", async (data) => {
    data.id = form.dataset.followUpId || 0;
    await adminRequest("follow-up-save", data, true);
    await moduleSaved("Follow-up record saved.", "follow-up-monitoring");
  });
  const patient = moduleSelect(form, "Patient", "pet_id", clinicalPatientOptions(patientResult.patients));
  patient.required = true;
  moduleSelect(form, "Previous consultation (optional)", "consultation_id", [
    ["", "Not linked"], ...clinicalConsultationOptions(records.consultations).slice(1),
  ]);
  moduleTextarea(form, "Previous diagnosis", "previous_diagnosis");
  moduleTextarea(form, "Previous treatment", "previous_treatment");
  moduleField(form, "Follow-up date/time", "follow_up_date", currentLocalDateTime(), "datetime-local", true);
  moduleTextarea(form, "Follow-up instructions", "follow_up_instructions", "", true);
  moduleSelect(form, "Follow-up status", "follow_up_status", [
    ["pending","Pending"],["completed","Completed"],["cancelled","Cancelled"],
  ]);
  moduleTextarea(form, "Patient progress", "patient_progress");
  moduleSubmit(form, "Save Follow-Up");
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const pending = records.follow_ups.filter((item) => item.follow_up_status === "pending");
  const completed = records.follow_ups.filter((item) => item.follow_up_status === "completed");
  const overdue = pending.filter((item) => new Date(item.follow_up_date.replace(" ", "T")) < today);
  const metrics = makeElement("div", "admin-metrics");
  [["Pending",pending.length],["Completed",completed.length],["Overdue",overdue.length]].forEach(([label,count]) => {
    const card = makeElement("article", "admin-metric");
    card.append(makeElement("strong", "", String(count)),makeElement("span", "", label));
    metrics.append(card);
  });
  const rows = records.follow_ups.map((item) => {
    const edit = makeElement("button", "button button-secondary", "Update Progress");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.followUpId = item.id;
      [
        "pet_id","consultation_id","previous_diagnosis","previous_treatment",
        "follow_up_instructions","follow_up_status","patient_progress",
      ].forEach((name) => {
        form.elements[name].value = item[name] ?? "";
      });
      form.elements.follow_up_date.value = String(item.follow_up_date).replace(" ", "T").slice(0, 16);
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    const isOverdue = item.follow_up_status === "pending" &&
      new Date(item.follow_up_date.replace(" ", "T")) < today;
    return [
      item.id,item.pet_name,item.owner_name,item.follow_up_date,item.previous_diagnosis,
      item.previous_treatment,item.follow_up_instructions,item.patient_progress,
      isOverdue ? "Overdue" : item.follow_up_status,edit,
    ];
  });
  pageContent.replaceChildren(
    metrics,
    form,
    makeElement("h2", "module-subheading", "Follow-Up History"),
    dataTable(["Follow-Up ID","Patient","Owner","Follow-up date","Previous diagnosis","Previous treatment","Instructions","Progress","Status","Action"], rows),
  );
}

async function renderVeterinarianRecords() {
  const records = await adminRequest("clinical-records-list");
  const addRecord = makeElement("button", "button button-primary", "Add New Medical Record");
  addRecord.type = "button";
  addRecord.addEventListener("click", () => showAdminPage("consultation-management"));
  const qrWorkspace = createPetQrScanner();
  pageContent.replaceChildren(
    makeElement("p", "admin-intro", "Review consultation, diagnosis, treatment, vaccination, prescription, certificate, and follow-up history for your assigned patients."),
    qrWorkspace,
    addRecord,
    ...clinicalHistorySections(records),
  );
}

function stopPetQrScanner() {
  if (petQrStream) {
    petQrStream.getTracks().forEach((track) => track.stop());
    petQrStream = null;
  }
}

async function showQrPatient(token, resultPanel) {
  try {
    const response = await adminRequest("pet-qr-lookup",{token});
    const patient = response.patient;
    const history = await adminRequest("clinical-records-list",{pet_id:patient.id});
    const summary = dataTable(
      ["Pet ID","Patient","Species / breed","Owner","Contact","Birthday","Weight","Allergies","Existing conditions"],
      [[patient.id,patient.name,`${patient.species}${patient.breed ? ` / ${patient.breed}` : ""}`,
        patient.owner_name,patient.owner_phone,patient.birthday,patient.weight_kg,patient.allergies,patient.existing_conditions]],
    );
    resultPanel.replaceChildren(
      makeElement("h3","module-subheading",`Pet QR Match · ${patient.name}`),
      summary,
      ...clinicalHistorySections(history),
    );
  } catch (error) {
    resultPanel.replaceChildren(makeElement("p","admin-empty",error.message));
  }
}

function createPetQrScanner() {
  const section = makeElement("section","pet-qr-scanner");
  const video = document.createElement("video");
  video.className = "pet-qr-video";
  video.autoplay = true;
  video.playsInline = true;
  video.setAttribute("aria-label","Pet QR code camera preview");
  const status = makeElement("p","admin-intro","Scan a Client pet QR code to open records for patients assigned to you.");
  const resultPanel = makeElement("div","pet-qr-result");
  const start = makeElement("button","button button-secondary","Start QR Scanner");
  start.type = "button";
  start.addEventListener("click",async () => {
    if (!("BarcodeDetector" in window)) {
      status.textContent = "This browser does not support camera QR scanning. Use the manual QR text field below.";
      return;
    }
    if (!navigator.mediaDevices?.getUserMedia) {
      status.textContent = "Camera access is not available in this browser. Use the manual QR text field below.";
      return;
    }
    try {
      stopPetQrScanner();
      petQrStream = await navigator.mediaDevices.getUserMedia({video:{facingMode:"environment"}});
      video.srcObject = petQrStream;
      const detector = new window.BarcodeDetector({formats:["qr_code"]});
      status.textContent = "Camera is active. Point it at the pet QR code.";
      const scan = async () => {
        if (!petQrStream || !video.isConnected) return;
        try {
          const codes = await detector.detect(video);
          if (codes.length) {
            stopPetQrScanner();
            status.textContent = "QR code scanned. Loading assigned patient records...";
            await showQrPatient(codes[0].rawValue,resultPanel);
            return;
          }
        } catch (error) {
          stopPetQrScanner();
          status.textContent = `QR scan failed: ${error.message}`;
          return;
        }
        window.requestAnimationFrame(scan);
      };
      video.onloadedmetadata = () => window.requestAnimationFrame(scan);
    } catch (error) {
      status.textContent = `Could not start camera: ${error.message}. You can use the manual QR text field.`;
    }
  });
  const manualForm = moduleForm("Manual Pet QR Lookup",async (data) => {
    status.textContent = "Looking up assigned pet...";
    await showQrPatient(data.token,resultPanel);
    status.textContent = "Manual QR lookup complete.";
  });
  const token = moduleField(manualForm,"QR text / token","token","", "text",true);
  token.maxLength = 72;
  moduleSubmit(manualForm,"Look Up Pet");
  section.append(
    makeElement("h2","module-subheading","Pet QR Scanner"),
    status,
    video,
    start,
    manualForm,
    resultPanel,
  );
  return section;
}

async function renderMyProfile() {
  const result = await adminRequest("my-profile");
  const profile = result.profile;
  const form = moduleForm("Update Profile Information", async (data) => {
    const updated = await adminRequest("my-profile-update", data, true);
    currentAdmin.full_name = updated.full_name;
    currentAdmin.email = updated.email;
    adminUser.textContent = updated.full_name;
    await moduleSaved(updated.message, "my-profile");
  });
  moduleField(form, currentAdmin.role === "veterinarian" ? "Veterinarian ID" : "Staff ID", "id", profile.id, "text");
  form.elements.id.readOnly = true;
  moduleField(form, "Full name", "full_name", profile.full_name, "text", true);
  moduleField(form, "Email / username", "email", profile.email, "email", true);
  moduleField(form, "Contact number", "contact_number", profile.contact_number);
  moduleField(form, "Profile picture URL (optional)", "profile_picture", profile.profile_picture);
  if (currentAdmin.role === "veterinarian") {
    moduleField(form, "Professional license number", "license_number", profile.license_number);
  } else {
    moduleField(form, "Home address", "address", profile.address);
  }
  moduleField(form, "Assigned position", "position", profile.position);
  form.elements.position.readOnly = true;
  moduleSubmit(form, "Save Profile");
  const identifier = currentAdmin.role === "veterinarian" ? "License" : "Employee code";
  const status = makeElement("p", "admin-intro", `Account status: ${Number(profile.is_active) ? "Active" : "Inactive"} · ${identifier}: ${profile.employee_code || "Not assigned"}`);
  const passwordForm = moduleForm("Change Password", async (data) => {
    const changed = await adminRequest("my-password-change", data, true);
    csrfToken = changed.csrf;
    passwordForm.reset();
    adminMessage.textContent = changed.message;
    adminMessage.classList.add("is-success");
  });
  moduleField(passwordForm, "Current password", "current_password", "", "password", true);
  moduleField(passwordForm, "New password (8-72 characters)", "new_password", "", "password", true);
  moduleSubmit(passwordForm, "Change Password");
  pageContent.replaceChildren(status, form, passwordForm);
}

async function renderAppointments() {
  const isVeterinarian = currentAdmin.role === "veterinarian";
  const canManage = currentRoleCanManage("appointment-management");
  const [result, vets, pets, services, checkins, rescheduleRequests] = await Promise.all([
    adminRequest("appointments-list"),
    isVeterinarian ? Promise.resolve({ veterinarians: [] }) : adminRequest("veterinarians-list"),
    isVeterinarian ? Promise.resolve({ pets: [] }) : adminRequest("pets-list"),
    isVeterinarian ? Promise.resolve({ services: [] }) : adminRequest("services-list"),
    isVeterinarian ? adminRequest("checkins-list") : Promise.resolve({ checkins: [] }),
    canManage ? adminRequest("reschedule-requests-list") : Promise.resolve({ requests: [] }),
  ]);
  const clients = [...new Map(pets.pets.map((pet) => [pet.owner_id, [String(pet.owner_id), `${pet.owner_name} (${pet.owner_email})`]])).values()];
  let form = null;
  if (canManage) {
    form = moduleForm("Create an Appointment Request", async (data) => {
      await adminRequest("appointment-create", data, true);
      await moduleSaved("Appointment request created.", "appointment-management");
    });
    moduleSelect(form, "Client", "client_id", clients);
    moduleSelect(form, "Pet", "pet_id", pets.pets.map((pet) => [String(pet.id), `${pet.name} — ${pet.owner_name}`]));
    moduleSelect(form, "Service", "service_id", services.services.filter((service) => Number(service.is_available)).map((service) => [String(service.id), service.service_name]));
    moduleSelect(form, "Veterinarian", "veterinarian_id", [["", "Unassigned"], ...vets.veterinarians.filter((vet) => Number(vet.is_active)).map((vet) => [String(vet.id), vet.full_name])]);
    moduleField(form, "Appointment date/time", "appointment_at", "", "datetime-local", true);
    moduleField(form, "Notes", "notes");
    moduleSubmit(form, "Create Appointment");
  }
  const rows = result.appointments.map((appointment) => {
    if (!canManage) {
      return [
        appointment.id,appointment.triage_level?.toUpperCase() || "GREEN",appointment.appointment_at,appointment.client_name,appointment.client_phone,
        appointment.pet_name,
        `${appointment.species}${appointment.breed ? ` / ${appointment.breed}` : ""}${appointment.age_years ? ` · ${appointment.age_years} yrs` : ""}`,
        appointment.service_name,appointment.status,appointment.veterinarian_name || "Unassigned",
      ];
    }
    const appointmentDate = document.createElement("input");
    appointmentDate.type = "datetime-local";
    appointmentDate.value = String(appointment.appointment_at || "").replace(" ", "T").slice(0, 16);
    const status = document.createElement("select");
    ["pending","approved","rejected","completed","cancelled"].forEach((value) => {
      const option = document.createElement("option");
      option.value = value;
      option.textContent = value;
      option.selected = value === appointment.status;
      status.append(option);
    });
    const vet = document.createElement("select");
    const empty = document.createElement("option");
    empty.value = "";
    empty.textContent = "Unassigned";
    vet.append(empty);
    vets.veterinarians.forEach((doctor) => {
      const option = document.createElement("option");
      option.value = doctor.id;
      option.textContent = doctor.full_name;
      option.selected = Number(appointment.veterinarian_id) === Number(doctor.id);
      vet.append(option);
    });
    const save = makeElement("button", "button button-secondary", "Update");
    save.type = "button";
    save.addEventListener("click", async () => {
      try {
        await adminRequest("appointment-update", {
          id: appointment.id,
          status: status.value,
          veterinarian_id: vet.value,
          appointment_at: appointmentDate.value,
        }, true);
        await moduleSaved("Appointment updated.", "appointment-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    return [appointment.id,appointment.triage_level?.toUpperCase() || "GREEN",appointmentDate,appointment.client_name,`${appointment.pet_name} (${appointment.species})`,appointment.service_name,status,vet,save];
  });
  const headers = canManage
    ? ["ID","Priority","Reschedule","Client","Pet","Service","Status","Assigned veterinarian","Action"]
    : ["ID","Priority","Date/time","Client","Contact","Pet","Type / breed / age","Service","Status","Assigned veterinarian"];
  const contents = [...(form ? [form] : []), dataTable(headers, rows)];
  if (canManage) {
    const requestRows = rescheduleRequests.requests.map((request) => {
      const note = document.createElement("input");
      note.type = "text";
      note.maxLength = 500;
      note.placeholder = "Optional review note";
      const actions = makeElement("div","module-actions");
      [["Approve","approved"],["Decline","rejected"]].forEach(([label,decision]) => {
        const button = makeElement("button",decision === "approved" ? "button button-primary" : "button button-secondary",label);
        button.type = "button";
        button.addEventListener("click",async () => {
          try {
            await adminRequest("reschedule-request-review",{
              id:request.id,
              decision,
              review_note:note.value,
            },true);
            await moduleSaved(
              decision === "approved" ? "Reschedule request approved." : "Reschedule request declined.",
              "appointment-management",
            );
          } catch (error) {
            adminMessage.textContent = error.message;
            adminMessage.classList.remove("is-success");
          }
        });
        actions.append(button);
      });
      return [
        request.id,request.appointment_id,request.client_name,request.pet_name,
        request.current_appointment_at,request.requested_at,request.reason || "—",note,actions,
      ];
    });
    contents.push(
      makeElement("h2","module-subheading","Client Reschedule Requests"),
      dataTable(
        ["Request #","Appointment #","Client","Pet","Current schedule","Requested schedule","Client reason","Review note","Decision"],
        requestRows,
      ),
    );
  }
  if (isVeterinarian) {
    const today = new Date();
    const todayKey = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
    const queueRows = checkins.checkins
      .filter((checkin) => checkin.queue_date === todayKey)
      .map((checkin) => {
        const status = document.createElement("select");
        ["waiting","in_consultation","completed"].forEach((value) => {
          const option = document.createElement("option");
          option.value = value;
          option.textContent = value.replaceAll("_", " ");
          option.selected = value === checkin.consultation_status;
          status.append(option);
        });
        const actions = makeElement("div", "module-actions");
        if (checkin.checked_out_at) {
          status.disabled = true;
          actions.textContent = "Checked out";
        } else {
          const update = makeElement("button", "button button-secondary", "Update status");
          update.type = "button";
          update.addEventListener("click", async () => {
            try {
              await adminRequest("checkin-update", {
                id: checkin.id,
                consultation_status: status.value,
                checked_out: 0,
                notes: checkin.notes || "",
              }, true);
              await moduleSaved("Patient queue updated.", "appointment-schedule");
            } catch (error) {
              adminMessage.textContent = error.message;
            }
          });
          actions.append(update);
          if (checkin.consultation_status === "completed") {
            const checkout = makeElement("button", "button button-primary", "Check Out");
            checkout.type = "button";
            checkout.addEventListener("click", async () => {
              try {
                await adminRequest("checkin-update", {
                  id: checkin.id,
                  consultation_status: "completed",
                  checked_out: 1,
                  notes: checkin.notes || "",
                }, true);
                await moduleSaved("Patient checked out.", "appointment-schedule");
              } catch (error) {
                adminMessage.textContent = error.message;
              }
            });
            actions.append(checkout);
          }
        }
        return [
          `Queue #${String(checkin.queue_number).padStart(3, "0")}`,
          checkin.appointment_id,
          checkin.client_name,
          `${checkin.pet_name} (${checkin.species})`,
          checkin.service_name,
          checkin.checked_in_at,
          status,
          actions,
        ];
      });
    contents.push(
      makeElement("h2", "module-subheading", "Today's Assigned Patient Check-In Queue"),
      dataTable(["Queue","Appointment","Client","Pet","Service","Arrival time","Consultation status","Actions"], queueRows),
    );
  }
  pageContent.replaceChildren(...contents);
}

async function renderReservations() {
  const [result, pets, services] = await Promise.all([
    adminRequest("reservations-list"),
    adminRequest("pets-list"),
    adminRequest("services-list"),
  ]);
  const clients = [...new Map(pets.pets.map((pet) => [pet.owner_id, [String(pet.owner_id), `${pet.owner_name} (${pet.owner_email})`]])).values()];
  const canManage = currentRoleCanManage("reservation-management");
  let form = null;
  if (canManage) {
    form = moduleForm("Create a Service Reservation", async (data) => {
      await adminRequest("reservation-create", data, true);
      await moduleSaved("Service reservation created.", "reservation-management");
    });
    moduleSelect(form, "Client", "client_id", clients);
    moduleSelect(form, "Pet", "pet_id", pets.pets.map((pet) => [String(pet.id), `${pet.name} — ${pet.owner_name}`]));
    moduleSelect(form, "Service", "service_id", services.services.filter((service) => Number(service.is_available)).map((service) => [String(service.id), service.service_name]));
    moduleField(form, "Reservation date/time", "reservation_at", "", "datetime-local", true);
    moduleField(form, "Notes", "notes");
    moduleSubmit(form, "Create Reservation");
  }
  const rows = result.reservations.map((reservation) => {
    if (!canManage) {
      return [reservation.id, reservation.reservation_at, reservation.client_name, reservation.pet_name, reservation.service_name, reservation.status, "Read only"];
    }
    const status = document.createElement("select");
    ["pending","approved","rejected","completed","cancelled"].forEach((value) => {
      const option = document.createElement("option");
      option.value = value;
      option.textContent = value;
      option.selected = value === reservation.status;
      status.append(option);
    });
    const save = makeElement("button", "button button-secondary", "Update");
    save.type = "button";
    save.addEventListener("click", async () => {
      try {
        await adminRequest("reservation-update", { id: reservation.id, status: status.value }, true);
        await moduleSaved("Reservation updated.", "reservation-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    return [reservation.id, reservation.reservation_at, reservation.client_name, reservation.pet_name, reservation.service_name, status, save];
  });
  pageContent.replaceChildren(...(form ? [form] : []), dataTable(["Reservation #", "Date/time", "Client", "Pet", "Service", "Status", "Action"], rows));
}

async function renderVeterinarians() {
  const result = await adminRequest("veterinarians-list");
  const canManage = currentRoleCanManage("veterinarian-management");
  const rows = result.veterinarians.map((vet) => {
    const edit = makeElement("button", "button button-secondary", "Edit Profile");
    edit.type = "button";
    edit.addEventListener("click", async () => {
      const specialization = window.prompt("Specialization", vet.specialization);
      if (specialization === null) return;
      const contact = window.prompt("Contact number", vet.contact_number);
      if (contact === null) return;
      const schedule = window.prompt("Availability schedule", vet.availability_schedule);
      if (schedule === null) return;
      try {
        await adminRequest("veterinarian-save", {
          id: vet.id, specialization, contact_number: contact, availability_schedule: schedule,
        }, true);
        await moduleSaved("Veterinarian profile saved.", "veterinarian-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    const status = makeElement("button", "button button-secondary", Number(vet.is_active) ? "Deactivate" : "Activate");
    status.type = "button";
    status.addEventListener("click", async () => {
      try {
        await adminRequest("user-status", {
          id: vet.id, user_type: "staff", is_active: Number(vet.is_active) ? 0 : 1,
        }, true);
        await moduleSaved("Veterinarian status updated.", "veterinarian-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    return [vet.id, vet.full_name, vet.specialization, vet.contact_number, vet.email, vet.availability_schedule, vet.assigned_appointments, vet.assigned_patients, vet.completed_consultations, Number(vet.is_active) ? "Active" : "Inactive", canManage ? edit : "Read only", canManage ? status : "—"];
  });
  const contents = [];
  if (["admin", "super_admin"].includes(currentAdmin.role)) {
    const unavailableForm = moduleForm("Record Veterinarian Unavailability", async (data) => {
      await adminRequest("veterinarian-unavailability-save", data, true);
      adminMessage.textContent = "Unavailable period saved.";
      adminMessage.classList.add("is-success");
      await renderVeterinarians();
    });
    moduleSelect(unavailableForm, "Veterinarian", "veterinarian_id", result.veterinarians
      .filter((vet) => Number(vet.is_active))
      .map((vet) => [String(vet.id), vet.full_name]));
    moduleField(unavailableForm, "Unavailable from", "starts_at", "", "datetime-local", true);
    moduleField(unavailableForm, "Unavailable until", "ends_at", "", "datetime-local", true);
    moduleField(unavailableForm, "Reason", "reason");
    moduleSubmit(unavailableForm, "Save Unavailable Period");
    contents.push(unavailableForm);
  }
  contents.push(dataTable(["Vet ID", "Name", "Specialization", "Contact", "Email", "Schedule", "Appointments", "Assigned patients", "Completed consultations", "Status", "Profile", "Employment"], rows));
  pageContent.replaceChildren(...contents);
}

async function renderServices() {
  const [result, proposals] = await Promise.all([
    adminRequest("services-list"),
    adminRequest("service-proposals-list"),
  ]);
  const canManage = currentRoleCanManage("service-management");
  let form = null;
  if (canManage) {
    form = moduleForm("Update Existing Service Details (price changes require approval)", async (data) => {
      data.id = form.dataset.serviceId || 0;
      await adminRequest("service-save", data, true);
      form.reset();
      delete form.dataset.serviceId;
      await moduleSaved("Service saved.", "service-management");
    });
    form.hidden = true;
    moduleField(form, "Service name", "service_name", "", "text", true);
    moduleField(form, "Category", "category");
    moduleField(form, "Description", "description");
    moduleField(form, "Price", "price", "", "number", true);
    moduleField(form, "Duration (minutes)", "duration_minutes", "30", "number", true);
    moduleSubmit(form, "Save Service");
    const cancelEdit = makeElement("button", "button button-secondary", "Cancel");
    cancelEdit.type = "button";
    cancelEdit.addEventListener("click", () => {
      form.reset();
      delete form.dataset.serviceId;
      form.hidden = true;
    });
    form.append(cancelEdit);
  }
  let proposalForm = null;
  if (["admin", "super_admin"].includes(currentAdmin.role)) {
    proposalForm = moduleForm("Submit a Service Proposal for Admin Review", async (data) => {
      await adminRequest("service-proposal-submit", data, true);
      await moduleSaved("Service proposal submitted.", "service-management");
    });
    const type = moduleSelect(proposalForm, "Proposal type", "proposal_type", [
      ["new_service", "Add a new service"],
      ["price_change", "Change an existing service price"],
    ]);
    const service = moduleSelect(proposalForm, "Existing service", "service_id", [
      ["", "Select a service"],
      ...result.services.map((item) => [String(item.id), item.service_name]),
    ]);
    const name = moduleField(proposalForm, "New service name", "service_name", "", "text");
    const category = moduleField(proposalForm, "Category", "category");
    const description = moduleField(proposalForm, "Description", "description");
    moduleField(proposalForm, "Proposed price", "proposed_price", "", "number", true);
    moduleField(proposalForm, "Duration (minutes)", "duration_minutes", "30", "number", true);
    const updateProposalFields = () => {
      const isNew = type.value === "new_service";
      service.parentElement.hidden = isNew;
      service.required = !isNew;
      [name, category, description].forEach((input) => {
        input.parentElement.hidden = !isNew;
      });
      name.required = isNew;
    };
    type.addEventListener("change", updateProposalFields);
    updateProposalFields();
    moduleSubmit(proposalForm, "Submit Proposal");
  }
  const proposalRows = proposals.proposals.map((proposal) => {
    const reviewActions = makeElement("div", "module-actions");
    if (["admin", "super_admin"].includes(currentAdmin.role)) {
      const approve = makeElement("button", "button button-primary", "Approve");
      approve.type = "button";
      approve.addEventListener("click", () => reviewServiceProposal(proposal.id, "approve"));
      const reject = makeElement("button", "button button-danger", "Reject");
      reject.type = "button";
      reject.addEventListener("click", () => reviewServiceProposal(proposal.id, "reject"));
      reviewActions.append(approve, reject);
    } else {
      reviewActions.textContent = "Pending Admin review";
    }
    return [
      proposal.id,
      proposal.proposal_type === "new_service" ? "New service" : "Price change",
      proposal.current_service_name,
      proposal.proposed_by_name,
      formatCurrency(proposal.current_price),
      formatCurrency(proposal.proposed_price),
      proposal.category,
      proposal.description,
      proposal.created_at,
      reviewActions,
    ];
  });
  const rows = result.services.map((service) => {
    const edit = makeElement("button", "button button-secondary", "Edit");
    edit.type = "button";
    edit.addEventListener("click", () => {
      form.dataset.serviceId = service.id;
      form.hidden = false;
      form.elements.service_name.value = service.service_name;
      form.elements.category.value = service.category;
      form.elements.description.value = service.description;
      form.elements.price.value = service.price;
      form.elements.duration_minutes.value = service.duration_minutes;
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    const toggle = makeElement("button", "button button-secondary", Number(service.is_available) ? "Deactivate" : "Activate");
    toggle.type = "button";
    toggle.addEventListener("click", async () => {
      try {
        await adminRequest("service-toggle", { id: service.id, is_available: Number(service.is_available) ? 0 : 1 }, true);
        await moduleSaved("Service availability updated.", "service-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    return [service.id, service.service_name, service.category, service.description, formatCurrency(service.price), `${service.duration_minutes} min`, service.reservations_count, service.appointments_count, Number(service.is_available) ? "Available" : "Unavailable", canManage ? edit : "Read only", canManage ? toggle : "—"];
  });
  const proposalContents = [
    makeElement("h2", "module-subheading", "Pending Service Proposals"),
    dataTable(["ID", "Proposal", "Service", "Submitted by", "Current price", "Proposed price", "Category", "Description", "Submitted", "Review"], proposalRows),
  ];
  pageContent.replaceChildren(
    ...(form ? [form] : []),
    ...(proposalForm ? [proposalForm] : []),
    ...proposalContents,
    makeElement("h2", "module-subheading", "Clinic Services"),
    dataTable(["ID", "Service", "Category", "Description", "Price", "Duration", "Reservations", "Appointments", "Availability", "Edit", "Status"], rows),
  );
}

async function reviewServiceProposal(id, decision) {
  const reason = decision === "reject"
    ? window.prompt("Reason for rejecting this service proposal")
    : "";
  if (reason === null) return;
  if (decision === "approve" && !window.confirm("Approve and apply this service proposal?")) return;
  try {
    const result = await adminRequest("service-proposal-review", { id, decision, reason }, true);
    adminMessage.textContent = action === "approve"
      ? "Naaprubahan ang account. Maaari nang mag-login ang user gamit ang kanyang registered email at password."
      : result.message;
    adminMessage.classList.add("is-success");
    await loadAdminModule("service-management");
  } catch (error) {
    adminMessage.textContent = error.message;
    adminMessage.classList.remove("is-success");
  }
}

async function renderMedicalRecords() {
  const [result, pets] = await Promise.all([
    adminRequest("medical-records-list"),
    adminRequest("pets-list"),
  ]);
  const recordAccessMessage = currentAdmin.role === "staff"
    ? "Staff access is read-only for clinical diagnoses and treatments; veterinarians own clinical record updates."
    : "Admin access is read-only for clinical diagnoses and treatments; veterinarians own clinical record updates.";
  const contents = [
    makeElement("p", "admin-intro", recordAccessMessage),
  ];
  let recordForm = null;
  if (currentAdmin.role === "veterinarian") {
    recordForm = moduleForm("Create or Update Clinical Record", async (data) => {
      data.id = recordForm.dataset.recordId || 0;
      await adminRequest("medical-record-save", data, true);
      recordForm.reset();
      delete recordForm.dataset.recordId;
      await moduleSaved("Medical record saved.", "medical-records");
    });
    moduleSelect(recordForm, "Patient", "pet_id", pets.pets.map((pet) => [String(pet.id), `${pet.name} — owner ${pet.owner_name}`]));
    moduleField(recordForm, "Consultation date/time", "consultation_at", "", "datetime-local", true);
    moduleField(recordForm, "Diagnosis", "diagnosis", "", "text", true);
    moduleField(recordForm, "Treatment given", "treatment", "", "text", true);
    moduleField(recordForm, "Prescribed medication", "prescribed_medication");
    moduleField(recordForm, "Vaccination history", "vaccination_history");
    moduleSubmit(recordForm, "Save Medical Record");
    contents.unshift(recordForm);
    contents[1] = makeElement("p", "admin-intro", "Clinical records are entered and maintained by the attending veterinarian.");
  }
  const recordRows = result.records.map((record) => {
    const row = [record.id, record.consultation_at, record.pet_name, record.owner_name, record.veterinarian_name, record.diagnosis, record.treatment, record.prescribed_medication, record.vaccination_history];
    if (recordForm && Number(record.veterinarian_id) === Number(currentAdmin.id)) {
      const edit = makeElement("button", "button button-secondary", "Edit");
      edit.type = "button";
      edit.addEventListener("click", () => {
        recordForm.dataset.recordId = record.id;
        recordForm.elements.pet_id.value = record.pet_id;
        recordForm.elements.consultation_at.value = String(record.consultation_at).replace(" ", "T").slice(0, 16);
        recordForm.elements.diagnosis.value = record.diagnosis;
        recordForm.elements.treatment.value = record.treatment;
        recordForm.elements.prescribed_medication.value = record.prescribed_medication;
        recordForm.elements.vaccination_history.value = record.vaccination_history;
        recordForm.scrollIntoView({ behavior: "smooth", block: "start" });
      });
      row.push(edit);
    } else if (recordForm) {
      row.push("Read only");
    }
    return row;
  });
  contents.push(
    (() => {
      const print = makeElement("button", "button button-secondary", "Print Medical Records");
      print.type = "button";
      print.addEventListener("click", () => window.print());
      return print;
    })(),
    dataTable(recordForm
      ? ["Record ID", "Consultation", "Pet", "Owner", "Veterinarian", "Diagnosis", "Treatment", "Medication", "Vaccination history", "Action"]
      : ["Record ID", "Consultation", "Pet", "Owner", "Veterinarian", "Diagnosis", "Treatment", "Medication", "Vaccination history"], recordRows),
  );
  contents.push(
    makeElement("h2", "module-subheading", "Consultation History"),
    dataTable(["ID","Date","Patient","Owner","Veterinarian","Chief complaint","Findings","Status"], result.consultations.map((item) => [
      item.id,item.consultation_at,item.pet_name,item.owner_name,item.veterinarian_name,
      item.chief_complaint,item.examination_findings,item.status,
    ])),
    makeElement("h2", "module-subheading", "Diagnosis History"),
    dataTable(["ID","Consultation","Date","Patient","Owner","Veterinarian","Diagnosis","Severity","Lab results"], result.diagnoses.map((item) => [
      item.id,item.consultation_id,item.diagnosis_date,item.pet_name,item.owner_name,
      item.veterinarian_name,item.diagnosis_name,item.severity,item.laboratory_results,
    ])),
    makeElement("h2", "module-subheading", "Treatment History"),
    dataTable(["ID","Consultation","Date","Patient","Owner","Veterinarian","Treatment","Medication","Dosage","Status"], result.treatments.map((item) => [
      item.id,item.consultation_id,item.treatment_date,item.pet_name,item.owner_name,
      item.veterinarian_name,item.treatment_description,item.medication_administered,item.dosage,item.treatment_status,
    ])),
    makeElement("h2", "module-subheading", "Vaccination History"),
    dataTable(["ID","Patient","Owner","Veterinarian","Vaccine","Date","Next date","Lot","Status"], result.vaccinations.map((item) => [
      item.id,item.pet_name,item.owner_name,item.veterinarian_name,item.vaccine_name,
      item.vaccination_date,item.next_vaccination_date,item.lot_number,item.vaccination_status,
    ])),
    makeElement("h2", "module-subheading", "Prescription History"),
    dataTable(["ID","Patient","Owner","Veterinarian","Medication","Dosage","Frequency","Duration","Date","Status"], result.prescriptions.map((item) => [
      item.id,item.pet_name,item.owner_name,item.veterinarian_name,item.medication_name,
      item.dosage,item.frequency,item.duration,item.prescription_date,item.prescription_status,
    ])),
    makeElement("h2", "module-subheading", "Medical Certificates"),
    dataTable(["ID","Patient","Owner","Veterinarian","Type","Exam date","Diagnosis","Certificate date","Status"], result.certificates.map((item) => [
      item.id,item.pet_name,item.owner_name,item.veterinarian_name,item.certificate_type,
      item.examination_date,item.diagnosis,item.certificate_date,item.certificate_status,
    ])),
    makeElement("h2", "module-subheading", "Follow-Up Monitoring"),
    dataTable(["ID","Patient","Owner","Veterinarian","Follow-up date","Previous diagnosis","Instructions","Status","Progress"], result.follow_ups.map((item) => [
      item.id,item.pet_name,item.owner_name,item.veterinarian_name,item.follow_up_date,
      item.previous_diagnosis,item.follow_up_instructions,item.follow_up_status,item.patient_progress,
    ])),
  );
  pageContent.replaceChildren(...contents);
}

async function renderNotifications() {
  const [result, clients] = await Promise.all([
    adminRequest("notifications-list"),
    currentAdmin.role === "staff" ? adminRequest("clients-list") : Promise.resolve({ clients: [] }),
  ]);
  const contents = [];
  if (currentRoleCanManage("notifications")) {
    const form = moduleForm("Send System Announcement", async (data) => {
      await adminRequest("notification-send", data, true);
      await moduleSaved("Announcement sent.", "notifications");
    });
    moduleField(form, "Title", "title", "", "text", true);
    moduleField(form, "Message", "message", "", "text", true);
    if (currentAdmin.role === "staff") {
      const audience = document.createElement("input");
      audience.type = "hidden";
      audience.name = "audience_role";
      audience.value = "client";
      form.append(audience);
      moduleSelect(form, "Send to client", "recipient_client_id", clients.clients.map((client) => [
        String(client.id), `${client.full_name} (${client.email})`,
      ]));
    } else {
      moduleSelect(form, "Audience", "audience_role", [
        ["all","All roles"],["client","Clients"],["admin","Admins"],["staff","Staff"],["veterinarian","Veterinarians"],
      ]);
    }
    moduleSubmit(form, "Send Announcement");
    contents.push(form);
  }
  contents.push(makeElement("h2", "module-subheading", "Notification History"),
    dataTable(["Date","Audience","Recipient","Title","Message","Sent by"], result.notifications.map((item) => [
      item.created_at,item.audience_role,item.recipient_name || "All in audience",
      item.title,item.message,item.created_by_name,
    ])));
  pageContent.replaceChildren(...contents);
}

async function renderFinancialReports() {
  const result = await adminRequest("financial-reports");
  const summary = result.summary;
  const metrics = makeElement("div", "admin-metrics");
  [
    ["Total Clinic Income", summary.total_income],
    ["Today's Income", summary.daily_income],
    ["This Week", summary.weekly_income],
    ["This Month", summary.monthly_income],
    ["This Year", summary.annual_income],
    ["Paid Transactions", summary.paid_transactions],
    ["Unpaid Transactions", summary.unpaid_transactions],
  ].forEach(([label, amount]) => {
    const card = makeElement("article", "admin-metric");
    const value = label.includes("Transactions") ? String(amount || 0) : formatCurrency(amount);
    card.append(makeElement("strong", "", value), makeElement("span", "", label));
    metrics.append(card);
  });
  pageContent.replaceChildren(
    metrics,
    makeElement("h2", "module-subheading", "Income by Payment Method"),
    dataTable(["Method", "Transactions", "Paid income"], result.methods.map((item) => [
      item.payment_method, item.transactions, formatCurrency(item.income),
    ])),
    makeElement("h2", "module-subheading", "Income by Service"),
    dataTable(["Service", "Transactions", "Income"], result.service_revenue.map((item) => [
      item.service_name, item.transactions, formatCurrency(item.income),
    ])),
    makeElement("h2", "module-subheading", "Payment History"),
    dataTable(["Date", "Client", "Amount", "Method", "Status", "Appointment", "Reservation"], result.payments.map((item) => [
      item.paid_at || item.created_at,
      item.client_name,
      formatCurrency(item.amount),
      item.payment_method,
      item.status,
      item.appointment_id || "—",
      item.reservation_id || "—",
    ])),
  );
}

async function renderPayments() {
  const [paymentResult, clients, appointments, reservations, pets, services] = await Promise.all([
    adminRequest("payments-list"),
    adminRequest("clients-list"),
    adminRequest("appointments-list"),
    adminRequest("reservations-list"),
    adminRequest("pets-list"),
    adminRequest("services-list"),
  ]);
  const form = moduleForm("Record a Payment", async (data) => {
    data.client_id = clientField.value;
    data.pet_id = petField.value || null;
    data.service_id = serviceField.value || null;
    data.appointment_id = data.appointment_id || null;
    data.reservation_id = data.reservation_id || null;
    await adminRequest("payment-create", data, true);
    await moduleSaved("Payment recorded.", "payment-management");
  });
  const clientField = moduleSelect(form, "Client", "client_id", clients.clients
    .map((client) => [String(client.id), `${client.full_name} (${client.email})`]));
  clientField.required = true;
  const petField = moduleSelect(form, "Pet", "pet_id", [
    ["", "Select a pet"],
    ...pets.pets.map((pet) => [String(pet.id), `${pet.name} — ${pet.owner_name}`]),
  ]);
  petField.required = true;
  const serviceField = moduleSelect(form, "Service availed", "service_id", [
    ["", "Select a service"],
    ...services.services.map((service) => [String(service.id), `${service.service_name} — ${formatCurrency(service.price)}`]),
  ]);
  serviceField.required = true;
  const chargeField = moduleField(form, "Additional charges", "additional_charges", "0", "number", true);
  const totalPreview = makeElement("p", "admin-intro", "Estimated total: ₱0.00");
  form.append(totalPreview);
  moduleSelect(form, "Payment method", "payment_method", [
    ["cash", "Cash"], ["gcash", "GCash"], ["bank_transfer", "Bank transfer"], ["card", "Card"], ["other", "Other"],
  ]);
  moduleField(form, "Payment reference / receipt number", "reference_number", "", "text");
  form.elements.reference_number.maxLength = 120;
  moduleSelect(form, "Initial status", "status", [["unpaid", "Unpaid"], ["paid", "Paid"]]);
  const eligibleAppointments = appointments.appointments.filter((item) => ["approved","completed"].includes(item.status));
  const eligibleReservations = reservations.reservations.filter((item) => ["approved","completed"].includes(item.status));
  const appointmentField = moduleSelect(form, "Linked appointment (optional)", "appointment_id", [
    ["", "None"],
    ...eligibleAppointments.map((item) => [String(item.id), `#${item.id} — ${item.client_name}, ${item.pet_name}`]),
  ]);
  const reservationField = moduleSelect(form, "Linked reservation (optional)", "reservation_id", [
    ["", "None"],
    ...eligibleReservations.map((item) => [String(item.id), `#${item.id} — ${item.client_name}, ${item.pet_name}`]),
  ]);
  const updateTotal = () => {
    const service = services.services.find((item) => String(item.id) === serviceField.value);
    const charges = Number(chargeField.value || 0);
    totalPreview.textContent = `Estimated total: ${formatCurrency(Number(service?.price || 0) + charges)}`;
  };
  const updatePets = (clientId) => {
    const availablePets = pets.pets.filter((pet) => String(pet.owner_id) === clientId);
    petField.replaceChildren(new Option("Select a pet", ""));
    availablePets.forEach((pet) => petField.append(new Option(`${pet.name} — ${pet.species}`, String(pet.id))));
  };
  clientField.addEventListener("change", () => updatePets(clientField.value));
  updatePets(clientField.value);
  const selectedAppointment = () => eligibleAppointments.find((item) => String(item.id) === appointmentField.value);
  const selectedReservation = () => eligibleReservations.find((item) => String(item.id) === reservationField.value);
  const syncBooking = () => {
    const booking = selectedAppointment() || selectedReservation();
    appointmentField.disabled = Boolean(selectedReservation());
    reservationField.disabled = Boolean(selectedAppointment());
    clientField.disabled = Boolean(booking);
    petField.disabled = Boolean(booking);
    serviceField.disabled = Boolean(booking?.service_id);
    if (booking) {
      clientField.value = String(booking.client_id);
      updatePets(clientField.value);
      petField.value = String(booking.pet_id);
      if (booking.service_id) serviceField.value = String(booking.service_id);
    }
    updateTotal();
  };
  appointmentField.addEventListener("change", () => {
    if (appointmentField.value) {
      reservationField.value = "";
      syncBooking();
    } else {
      reservationField.disabled = false;
      clientField.disabled = false;
      petField.disabled = false;
      serviceField.disabled = false;
    }
  });
  reservationField.addEventListener("change", () => {
    if (reservationField.value) {
      appointmentField.value = "";
      syncBooking();
    } else {
      appointmentField.disabled = false;
      clientField.disabled = false;
      petField.disabled = false;
      serviceField.disabled = false;
    }
  });
  serviceField.addEventListener("change", updateTotal);
  chargeField.addEventListener("input", updateTotal);
  updateTotal();
  moduleSubmit(form, "Save Payment");
  const rows = paymentResult.payments.map((payment) => {
    const actions = makeElement("div", "module-actions");
    const receipt = makeElement("button", "button button-secondary", "Generate Receipt");
    receipt.type = "button";
    receipt.addEventListener("click", () => openPaymentReceipt(payment));
    const toggle = makeElement("button", "button button-secondary", payment.status === "paid" ? "Mark unpaid" : "Mark paid");
    toggle.type = "button";
    toggle.addEventListener("click", async () => {
      try {
        await adminRequest("payment-status", {
          id: payment.id,
          status: payment.status === "paid" ? "unpaid" : "paid",
        }, true);
        await moduleSaved("Payment status updated.", "payment-management");
      } catch (error) {
        adminMessage.textContent = error.message;
      }
    });
    actions.append(receipt, toggle);
    return [
      payment.id,
      payment.client_name,
      payment.pet_name,
      payment.service_name,
      formatCurrency(payment.service_price),
      formatCurrency(payment.additional_charges),
      formatCurrency(payment.amount),
      payment.payment_method,
      payment.reference_number || "—",
      payment.status,
      payment.paid_at || payment.created_at,
      payment.appointment_id || "—",
      payment.reservation_id || "—",
      actions,
    ];
  });
  pageContent.replaceChildren(
    form,
    makeElement("h2", "module-subheading", "Payment History"),
    dataTable(["Transaction","Client","Pet","Service","Service price","Additional charges","Total amount","Method","Reference","Status","Date","Appointment","Reservation","Receipt / status"], rows),
  );
}

function openPaymentReceipt(payment) {
  const receiptWindow = window.open("", "_blank");
  if (!receiptWindow) {
    adminMessage.textContent = "Payagan ang pop-up para makagawa ng receipt.";
    adminMessage.classList.remove("is-success");
    return;
  }
  receiptWindow.opener = null;
  const doc = receiptWindow.document;
  doc.title = `NVP Animal Clinic Receipt #${payment.id}`;
  const style = doc.createElement("style");
  style.textContent = "body{font:16px Arial,sans-serif;max-width:680px;margin:40px auto;padding:24px;color:#1f2937}h1{text-align:center}table{width:100%;border-collapse:collapse;margin:24px 0}td{padding:10px;border-bottom:1px solid #ddd}td:last-child{text-align:right}.total{font-weight:bold;font-size:1.2em}@media print{button{display:none}}";
  doc.head.append(style);
  const heading = doc.createElement("h1");
  heading.textContent = "NVP ANIMAL CLINIC";
  const subtitle = doc.createElement("p");
  subtitle.textContent = `Official payment receipt #${payment.id}`;
  const table = doc.createElement("table");
  [
    ["Date", payment.paid_at || payment.created_at],
    ["Client", payment.client_name],
    ["Pet", payment.pet_name || "—"],
    ["Service", payment.service_name || "—"],
    ["Service price", formatCurrency(payment.service_price)],
    ["Additional charges", formatCurrency(payment.additional_charges)],
    ["Payment method", payment.payment_method],
    ["Reference number", payment.reference_number || "—"],
    ["Status", payment.status],
    ["TOTAL", formatCurrency(payment.amount)],
  ].forEach(([label, value]) => {
    const row = doc.createElement("tr");
    const labelCell = doc.createElement("td");
    labelCell.textContent = label;
    const valueCell = doc.createElement("td");
    valueCell.textContent = String(value ?? "—");
    if (label === "TOTAL") row.className = "total";
    row.append(labelCell, valueCell);
    table.append(row);
  });
  const print = doc.createElement("button");
  print.type = "button";
  print.textContent = "Print receipt";
  print.addEventListener("click", () => receiptWindow.print());
  doc.body.append(heading, subtitle, table, print);
}

async function renderReports() {
  const result = await adminRequest("reports");
  const sections = [
    {
      title: "Client Registrations",
      headers: ["Month", "New clients"],
      rows: result.client_registrations.map((row) => [row.period, row.total]),
    },
    {
      title: "Pet Registrations",
      headers: ["Month", "New pets"],
      rows: result.pet_registrations.map((row) => [row.period, row.total]),
    },
    {
      title: "Appointments by Status",
      headers: ["Status", "Appointments"],
      rows: result.appointments.map((row) => [row.status, row.total]),
    },
    {
      title: "Reservations by Status",
      headers: ["Status", "Reservations"],
      rows: result.reservations.map((row) => [row.status, row.total]),
    },
    {
      title: "Completed Consultations",
      headers: ["Month", "Consultations"],
      rows: result.consultations.map((row) => [row.period, row.total]),
    },
    {
      title: "Daily Appointments",
      headers: ["Appointment", "Schedule", "Client", "Pet", "Service", "Veterinarian", "Status"],
      rows: result.daily_appointments.map((row) => [
        row.id, row.appointment_at, row.client_name, row.pet_name, row.service_name,
        row.veterinarian_name || "Unassigned", row.status,
      ]),
    },
    {
      title: "This Week's Appointments",
      headers: ["Date", "Status", "Appointments"],
      rows: result.weekly_appointments.map((row) => [row.period, row.status, row.total]),
    },
    {
      title: "Daily Reservations",
      headers: ["Reservation", "Schedule", "Client", "Pet", "Service", "Status"],
      rows: result.daily_reservations.map((row) => [
        row.id, row.reservation_at, row.client_name, row.pet_name, row.service_name, row.status,
      ]),
    },
    {
      title: "Patient Check-Ins (Last 7 Days)",
      headers: ["Queue", "Appointment", "Client", "Pet", "Checked in", "Consultation", "Checked out"],
      rows: result.checkins.map((row) => [
        `#${String(row.queue_number).padStart(3, "0")}`, row.appointment_id, row.client_name,
        row.pet_name, row.checked_in_at, row.consultation_status, row.checked_out_at || "Not checked out",
      ]),
    },
    {
      title: "Payments (Last 7 Days)",
      headers: ["Date", "Method", "Status", "Transactions", "Amount"],
      rows: result.payments.map((row) => [
        row.period, row.payment_method, row.status, row.transactions, formatCurrency(row.total_amount),
      ]),
    },
    {
      title: "Veterinarian Schedule (This Week)",
      headers: ["Date", "Veterinarian", "Assigned appointments"],
      rows: result.veterinarian_schedule.map((row) => [row.period, row.veterinarian_name, row.assigned_appointments]),
    },
  ];
  const exportButton = makeElement("button", "button button-primary", "Export CSV");
  exportButton.type = "button";
  exportButton.addEventListener("click", () => {
    const lines = [];
    sections.forEach((section) => {
      lines.push([section.title]);
      lines.push(section.headers);
      section.rows.forEach((row) => lines.push(row));
    });
    const csv = lines.map((row) => row.map((value) => {
      const text = String(value ?? "");
      const safeText = /^[\s]*[=+\-@]/.test(text) ? `'${text}` : text;
      return `"${safeText.replaceAll('"', '""')}"`;
    }).join(",")).join("\r\n");
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
    link.download = "nvp-clinic-reports.csv";
    link.click();
    URL.revokeObjectURL(link.href);
  });
  const printButton = makeElement("button", "button button-secondary", "Print / Save as PDF");
  printButton.type = "button";
  printButton.addEventListener("click", () => window.print());
  const contents = [exportButton, printButton];
  sections.forEach((section) => {
    contents.push(makeElement("h2", "module-subheading", section.title));
    contents.push(dataTable(section.headers, section.rows));
  });
  pageContent.replaceChildren(...contents);
}

async function renderAuditLogs() {
  const result = await adminRequest("audit-list");
  pageContent.replaceChildren(dataTable(["Date/time", "User", "Email", "Role", "Activity", "Request ID"],
    result.logs.map((log) => [log.created_at, log.full_name || "Unknown", log.email, log.role, log.action, log.request_id])));
}

async function renderSettings() {
  const result = await adminRequest("settings-list");
  if (!currentRoleCanManage("system-settings")) {
    pageContent.replaceChildren(dataTable(["Setting", "Value", "Updated"], result.settings.map((setting) => [setting.setting_key, setting.setting_value, setting.updated_at])));
    return;
  }
  const form = moduleForm("Clinic Information and Operating Hours", async (data) => {
    await adminRequest("settings-save", { settings: data }, true);
    await moduleSaved("System settings saved.", "system-settings");
  });
  const current = Object.fromEntries(result.settings.map((setting) => [setting.setting_key, setting.setting_value]));
  moduleField(form, "Clinic name", "clinic_name", current.clinic_name || "", "text", true);
  moduleField(form, "Clinic address", "clinic_address", current.clinic_address || "", "text", true);
  moduleField(form, "Contact information", "clinic_contact", current.clinic_contact || "");
  moduleField(form, "Operating hours", "operating_hours", current.operating_hours || "");
  moduleField(form, "Appointment booking window (days)", "appointment_advance_days", current.appointment_advance_days || "30", "number");
  moduleField(form, "Reservation settings", "reservation_settings", current.reservation_settings || "");
  moduleField(form, "Notification settings", "notification_settings", current.notification_settings || "");
  moduleField(form, "Password and security settings", "password_security_settings", current.password_security_settings || "");
  moduleSelect(form, "System maintenance mode", "maintenance_mode", [["off", "Off"], ["on", "On"]], current.maintenance_mode || "off");
  moduleSubmit(form, "Save Settings");
  pageContent.replaceChildren(form);
}

function showAdminPage(key) {
  stopPetQrScanner();
  const pages = pagesForCurrentAdmin();
  const page = pages.find(([pageKey]) => pageKey === key) || pages[0];
  pageTitle.textContent = page[1];
  sectionLabel.textContent =
    currentAdmin.role === "staff"
      ? "STAFF ACCESS"
      : currentAdmin.role === "veterinarian"
        ? "VETERINARIAN ACCESS"
        : "ADMINISTRATION";
  menu.querySelectorAll(".admin-menu-item").forEach((item) => {
    const active = item.dataset.page === page[0];
    item.classList.toggle("is-active", active);
    if (active) item.setAttribute("aria-current", "page");
    else item.removeAttribute("aria-current");
  });
  adminMessage.textContent = "";
  adminMessage.classList.remove("is-success");

  loadAdminModule(page[0]);
}

async function showWorkspace(admin, csrf) {
  currentAdmin = admin;
  csrfToken = csrf;
  adminPage.classList.add("is-admin-authenticated");
  workspace.hidden = false;
  const isStaff = admin.role === "staff";
  const isVeterinarian = admin.role === "veterinarian";
  const accessText = isStaff
    ? "STAFF ACCESS"
    : isVeterinarian
      ? "VETERINARIAN ACCESS"
      : "ADMINISTRATION";
  welcome.textContent = isStaff
    ? "Manage daily clinic operations from your Staff dashboard."
    : isVeterinarian
      ? "Review appointments and manage patient care."
      : "Manage clinic operations from your administration dashboard.";
  adminUser.textContent = admin.full_name;
  adminRole.textContent = admin.role.replaceAll("_", " ");
  accessLabel.textContent = accessText;
  sidebar.setAttribute("aria-label", accessText);
  menu.setAttribute("aria-label", `${accessText} menu`);
  renderAdminMenu();
  showAdminPage("dashboard");
  if (sidebarAlertTimer !== null) window.clearInterval(sidebarAlertTimer);
  sidebarAlertTimer = window.setInterval(refreshSidebarAlerts, 30000);
}

async function reviewRequest(id, action) {
  const reason = action === "reject"
    ? window.prompt("Ilagay ang dahilan ng pagtanggi")
    : "";
  if (reason === null) return;
  const verb = action === "approve"
    ? "aprubahan"
    : "tanggihan";
  if (!window.confirm(`Sigurado ka bang gusto mong ${verb} ang access request na ito?`)) return;
  adminMessage.textContent = "";
  try {
    const result = await adminRequest(action, { id, reason }, true);
    adminMessage.textContent = result.message;
    adminMessage.classList.add("is-success");
    await loadRequests();
    await refreshSidebarAlerts();
  } catch (error) {
    adminMessage.textContent = error.message;
    adminMessage.classList.remove("is-success");
  }
}

document.querySelector("#admin-logout").addEventListener("click", async () => {
  try {
    await adminRequest("logout", {}, true);
    window.location.replace("index.html#login/team");
  } catch (error) {
    adminMessage.textContent = error.message;
  }
});

menu.addEventListener("click", (event) => {
  const item = event.target.closest(".admin-menu-item");
  if (item) showAdminPage(item.dataset.page);
});

async function restoreSession() {
  try {
    const result = await adminRequest("me");
    await showWorkspace(result.admin, result.csrf);
  } catch {
    window.location.replace("index.html#login/team");
  }
}

if (!isRedirectingToXampp) restoreSession();
