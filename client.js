let clientName = sessionStorage.getItem("nvp_client_name") || "Client";
let clientCsrf = sessionStorage.getItem("nvp_client_csrf") || "";
const clientUser = document.querySelector("#client-user");
const clientWelcome = document.querySelector("#client-welcome");
const menu = document.querySelector("#client-menu");
const pageTitle = document.querySelector("#client-page-title");
const pageContent = document.querySelector("#client-page-content");

const clientPages = [
  ["dashboard", "Dashboard", "Your pet care overview."],
  ["pet-profiles", "My Pet Profiles", "Manage your registered pets."],
  ["appointment-booking", "Appointment Booking", "Book a veterinary appointment."],
  ["appointments", "My Appointments", "Review upcoming and past appointments."],
  ["service-reservation", "Service Reservation", "Reserve an available clinic service."],
  ["reservations", "My Reservations", "Review your service reservations."],
  ["medical-records", "Pet Medical Records", "View your pets' medical history."],
  ["vaccinations", "Vaccination History", "Review vaccination records."],
  ["prescriptions", "Prescription Records", "View pet prescriptions."],
  ["payments", "Payment History", "Review payments and transactions."],
  ["notifications", "Notifications", "Review clinic updates and reminders."],
  ["profile", "My Profile", "View and update your account profile."],
];

clientUser.textContent = clientName;
clientWelcome.textContent = `Welcome, ${clientName}. Manage your pet care services from here.`;

function showClientPage(key) {
  const page = clientPages.find(([pageKey]) => pageKey === key) || clientPages[0];
  pageTitle.textContent = page[1];
  menu.querySelectorAll(".client-menu-item").forEach((item) => {
    const active = item.dataset.page === page[0];
    item.classList.toggle("is-active", active);
  });

  if (page[0] === "dashboard") {
    renderClientDashboard();
  } else if (page[0] === "pet-profiles") {
    renderClientPets();
  } else if (page[0] === "appointment-booking") {
    renderAppointmentBooking();
  } else if (page[0] === "appointments") {
    renderClientAppointments();
  } else if (page[0] === "service-reservation") {
    renderReservationBooking();
  } else if (page[0] === "reservations") {
    renderClientReservations();
  } else if (page[0] === "payments") {
    renderClientPayments();
  } else if (page[0] === "notifications") {
    loadClientNotifications();
  } else if (["medical-records","vaccinations","prescriptions"].includes(page[0])) {
    loadClientClinicalRecords(page[0]);
  } else if (page[0] === "profile") {
    renderClientProfile();
  } else {
    const empty = document.createElement("div");
    empty.className = "client-empty";
    empty.textContent = `${page[1]} is ready to use once clinic records are connected.`;
    pageContent.replaceChildren(empty);
  }
}

async function clientRequest(action, data = {}, needsCsrf = false) {
  const headers = { "Content-Type": "application/json" };
  if (needsCsrf) headers["X-CSRF-Token"] = clientCsrf;
  const response = await fetch("api/auth.php", {
    method: "POST",
    credentials: "same-origin",
    headers,
    body: JSON.stringify({ action, ...data }),
  });
  let result;
  try {
    result = await response.json();
  } catch {
    throw new Error(`Unexpected server response (HTTP ${response.status}).`);
  }
  if (!response.ok) throw new Error(result.message || "The request could not be completed.");
  if (result.csrf) {
    clientCsrf = result.csrf;
    sessionStorage.setItem("nvp_client_csrf", clientCsrf);
  }
  return result;
}

function clientElement(tag, className = "", text = "") {
  const element = document.createElement(tag);
  if (className) element.className = className;
  if (text) element.textContent = text;
  return element;
}

function clientInput(form, labelText, name, value = "", type = "text", required = false) {
  const label = clientElement("label", "client-field", labelText);
  const input = document.createElement("input");
  input.name = name;
  input.type = type;
  input.value = value ?? "";
  if (required) input.required = true;
  if (type === "url") input.maxLength = 500;
  label.append(input);
  form.append(label);
  return input;
}

function clientTextarea(form, labelText, name, value = "", required = false) {
  const label = clientElement("label", "client-field client-field-wide", labelText);
  const input = document.createElement("textarea");
  input.name = name;
  input.value = value ?? "";
  input.rows = 3;
  if (required) input.required = true;
  label.append(input);
  form.append(label);
  return input;
}

function clientSelect(form, labelText, name, options, required = false) {
  const label = clientElement("label", "client-field", labelText);
  const select = document.createElement("select");
  select.name = name;
  options.forEach(([value, text]) => select.append(new Option(text, value)));
  if (required) select.required = true;
  label.append(select);
  form.append(label);
  return select;
}

function clientForm(title, submitText, onSubmit) {
  const form = document.createElement("form");
  form.className = "client-form";
  form.append(clientElement("h2", "client-section-title", title));
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector("button[type='submit']");
    button.disabled = true;
    const formMessage = form.querySelector(".client-form-message");
    formMessage.textContent = "";
    formMessage.classList.remove("is-error","is-success");
    try {
      await onSubmit(Object.fromEntries(new FormData(form).entries()), form);
    } catch (error) {
      const message = form.querySelector(".client-form-message");
      message.textContent = error.message;
      message.classList.add("is-error");
    } finally {
      button.disabled = false;
    }
  });
  form.append(clientElement("p", "client-form-message"));
  const button = clientElement("button", "button button-primary", submitText);
  button.type = "submit";
  form.append(button);
  return form;
}

function finalizeClientForm(form) {
  const submitButton = form.querySelector("button[type='submit']");
  if (submitButton) form.append(submitButton);
  return form;
}

function clientFormMessage(form, text, isSuccess = true) {
  const message = form.querySelector(".client-form-message");
  message.textContent = text;
  message.classList.toggle("is-error", !isSuccess);
  message.classList.toggle("is-success", isSuccess);
}

function clientAction(label, action, className = "button button-secondary") {
  const button = clientElement("button", className, label);
  button.type = "button";
  button.addEventListener("click", action);
  return button;
}

function clientLoading(text) {
  pageContent.replaceChildren(clientElement("div", "client-empty", text));
}

function clientDateTimeLocal(value) {
  const date = value ? new Date(String(value).replace(" ", "T")) : new Date();
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
  return date.toISOString().slice(0, 16);
}

function clientToday() {
  const date = new Date();
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
  return date.toISOString().slice(0, 10);
}

function clientMetric(label, value, pageKey) {
  const card = clientElement("button", "client-metric");
  card.type = "button";
  card.append(clientElement("strong", "", String(value)), clientElement("span", "", label));
  if (pageKey) card.addEventListener("click", () => showClientPage(pageKey));
  else card.disabled = true;
  return card;
}

function clientPrintButton(label, title) {
  return clientAction(label, () => {
    const previousTitle = document.title;
    document.title = title;
    window.print();
    document.title = previousTitle;
  }, "button button-secondary");
}

function clientPrintReceiptButton(paymentId, target) {
  return clientAction(`Print / Save Receipt #${paymentId}`,() => {
    const receipts = [...document.querySelectorAll(".client-receipt")];
    receipts.forEach((receipt) => receipt.classList.toggle("is-print-active",receipt === target));
    const previousTitle = document.title;
    document.title = `NVP Receipt ${paymentId}`;
    window.print();
    document.title = previousTitle;
    receipts.forEach((receipt) => receipt.classList.remove("is-print-active"));
  },"button button-secondary");
}

async function renderClientDashboard() {
  clientLoading("Loading your pet care overview...");
  try {
    const [dashboard, notifications] = await Promise.all([
      clientRequest("dashboard"),
      clientRequest("notifications"),
    ]);
    const counts = dashboard.counts;
    const welcome = clientElement("section", "client-welcome");
    welcome.append(
      clientElement("p", "dashboard-kicker", "NVP ANIMAL CLINIC · PET OWNER OVERVIEW"),
      clientElement("h2", "", `Welcome, ${clientName}`),
      clientElement("p", "", "Your pets, appointments, reservations, and clinic updates in one place."),
    );
    const metrics = clientElement("div", "client-metrics");
    [
      ["My Registered Pets",counts.pets,"pet-profiles"],
      ["Upcoming Appointments",counts.upcoming_appointments,"appointments"],
      ["Pending Appointments",counts.pending_appointments,"appointments"],
      ["Approved Appointments",counts.approved_appointments,"appointments"],
      ["Active Reservations",counts.active_reservations,"reservations"],
      ["Pending Reservations",counts.pending_reservations,"reservations"],
      ["Upcoming Vaccinations",counts.upcoming_vaccinations,"vaccinations"],
      ["Medical Records",counts.medical_records,"medical-records"],
      ["Unread Notifications",counts.unread_notifications,"notifications"],
    ].forEach(([label,value,key]) => metrics.append(clientMetric(label,value,key)));
    const quickActions = clientElement("section", "client-quick-actions");
    quickActions.append(clientElement("h2", "client-section-title", "Quick Actions"));
    const actions = clientElement("div", "client-action-row");
    [
      ["Register My Pet","pet-profiles"],
      ["Book Appointment","appointment-booking"],
      ["Reserve Service","service-reservation"],
      ["View Medical Records","medical-records"],
    ].forEach(([label,key]) => actions.append(clientAction(label,() => showClientPage(key),"button button-primary")));
    quickActions.append(actions);
    const recentMedical = clientRecordSection(
      "Recent Medical Records",
      ["Patient","Consultation date","Veterinarian","Chief complaint","Findings"],
      dashboard.recent_medical_records.map((item) => [
        item.pet_name,item.consultation_at,item.veterinarian_name,item.chief_complaint,item.examination_findings,
      ]),
    );
    const upcomingVaccines = clientRecordSection(
      "Upcoming Vaccinations",
      ["Patient","Vaccine","Next vaccination","Status"],
      dashboard.upcoming_vaccinations.map((item) => [
        item.pet_name,item.vaccine_name,item.next_vaccination_date,item.vaccination_status,
      ]),
    );
    const recentNotice = clientRecordSection(
      "Recent Notifications",
      ["Date","Update","Message","Read"],
      notifications.notifications.slice(0,4).map((item) => [
        item.created_at,item.title,item.message,Number(item.is_read) ? "Read" : "Unread",
      ]),
    );
    const recentActivities = clientRecordSection(
      "Recent Activities",
      ["Date","Activity","Details"],
      dashboard.recent_activities.map((item) => [item.created_at,item.activity,item.detail]),
    );
    pageContent.replaceChildren(welcome,metrics,quickActions,recentMedical,upcomingVaccines,recentNotice,recentActivities);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderClientPets(editPet = null, successMessage = "") {
  clientLoading("Loading your pet profiles...");
  try {
    const result = await clientRequest("pets-list");
    const form = clientForm(editPet ? `Edit ${editPet.name}'s Profile` : "Register My Pet", editPet ? "Save Changes" : "Register Pet", async (data) => {
      data.id = editPet ? editPet.id : 0;
      await clientRequest("pet-save",data,true);
      await renderClientPets(null,"Pet profile saved.");
    });
    clientInput(form,"Pet name","name",editPet?.name || "","text",true).maxLength = 120;
    clientInput(form,"Animal type (e.g. dog, cat)","species",editPet?.species || "","text",true).maxLength = 80;
    clientInput(form,"Breed","breed",editPet?.breed || "").maxLength = 120;
    clientInput(form,"Age in years","age_years",editPet?.age_years || "","number").step = "0.1";
    clientInput(form,"Birthday","birthday",editPet?.birthday || "","date");
    clientSelect(form,"Sex","sex",[
      ["unknown","Not specified"],["male","Male"],["female","Female"],
    ]);
    form.elements.sex.value = editPet?.sex || "unknown";
    clientInput(form,"Color","color",editPet?.color || "").maxLength = 80;
    clientInput(form,"Weight (kg)","weight_kg",editPet?.weight_kg || "","number").step = "0.01";
    clientInput(form,"Pet picture URL (HTTPS)","pet_picture_url",editPet?.pet_picture_url || "","url");
    clientTextarea(form,"Pet description","description",editPet?.description || "");
    if (editPet) {
      const cancel = clientAction("Stop Editing",() => renderClientPets(),"button button-secondary");
      form.append(cancel);
    }
    finalizeClientForm(form);
    if (successMessage) clientFormMessage(form,successMessage);
    const cards = clientElement("div","client-pet-grid");
    result.pets.forEach((pet) => {
      const card = clientElement("article","client-pet-card");
      if (pet.pet_picture_url) {
        const image = document.createElement("img");
        image.src = pet.pet_picture_url;
        image.alt = `${pet.name} profile`;
        image.loading = "lazy";
        card.append(image);
      }
      card.append(
        clientElement("h3","",pet.name),
        clientElement("p","","Pet ID: " + pet.id),
        clientElement("p","",`${pet.species}${pet.breed ? ` · ${pet.breed}` : ""}`),
        clientElement("p","",`Age: ${pet.age_years ?? "Not set"} · Sex: ${pet.sex}`),
        clientElement("p","",`Registered: ${pet.created_at}`),
      );
      const buttons = clientElement("div","client-action-row");
      buttons.append(
        clientAction("View Profile",() => showClientPetDetails(pet)),
        clientAction("Pet QR Code",() => showClientPetQr(pet)),
        clientAction("Edit",() => renderClientPets(pet)),
      );
      card.append(buttons);
      cards.append(card);
    });
    const history = clientRecordSection(
      "Pet Registration History",
      ["Pet ID","Pet","Animal type","Breed","Age","Birthday","Sex","Color","Weight","Registered"],
      result.pets.map((pet) => [
        pet.id,pet.name,pet.species,pet.breed,pet.age_years,pet.birthday,pet.sex,pet.color,
        pet.weight_kg ? `${pet.weight_kg} kg` : "",pet.created_at,
      ]),
    );
    pageContent.replaceChildren(form,clientElement("h2","client-section-title","My Pets"),cards,history);
    if (!result.pets.length) cards.append(clientElement("p","client-empty","No pets registered yet. Use the form above to add your first pet."));
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

function showClientPetDetails(pet) {
  const details = clientElement("section","client-pet-details");
  if (pet.pet_picture_url) {
    const image = document.createElement("img");
    image.src = pet.pet_picture_url;
    image.alt = `${pet.name} profile`;
    details.append(image);
  }
  details.append(
    clientElement("h2","",pet.name),
    clientElement("p","",`Pet ID: ${pet.id} · ${pet.species}${pet.breed ? ` · ${pet.breed}` : ""}`),
    clientElement("p","",`Birthday: ${pet.birthday || "Not set"} · Age: ${pet.age_years ?? "Not set"} · Sex: ${pet.sex}`),
    clientElement("p","",`Color: ${pet.color || "Not set"} · Weight: ${pet.weight_kg ? `${pet.weight_kg} kg` : "Not set"}`),
    clientElement("p","",`Description: ${pet.description || "No description provided."}`),
    clientElement("p","",`Registered: ${pet.created_at}`),
    clientAction("Close Profile",() => details.remove()),
  );
  pageContent.prepend(details);
}

function showClientPetQr(pet) {
  const panel = clientElement("section","client-pet-qr");
  panel.append(
    clientElement("h2","",`${pet.name} · Pet QR Code`),
    clientElement("p","", "Show this QR code to clinic staff. Only an authenticated veterinarian assigned to this patient can open the clinical record."),
  );
  const code = clientElement("div","client-qr-code");
  panel.append(code);
  if (!pet.qr_token || typeof window.QRCode !== "function") {
    code.append(clientElement("p","client-empty","QR code is unavailable. Refresh the page and try again."));
  } else {
    new window.QRCode(code,{
      text:`NVP-PET:${pet.qr_token}`,
      width:220,
      height:220,
      colorDark:"#10243a",
      colorLight:"#ffffff",
      correctLevel:window.QRCode.CorrectLevel.M,
    });
  }
  panel.append(
    clientElement("p","client-help","This code contains an opaque pet identifier only; it does not display medical details."),
    clientAction("Close QR Code",() => panel.remove()),
  );
  pageContent.prepend(panel);
}

function dateAfterDays(days) {
  const date = new Date();
  date.setDate(date.getDate() + Number(days));
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
  return date.toISOString().slice(0, 10);
}

function serviceOptions(services) {
  return [["","Choose a service"],...services.map((service) => [
    String(service.id),
    `${service.service_name} · ${service.category} · ₱${Number(service.price).toFixed(2)} · ${service.duration_minutes} min`,
  ])];
}

function petOptions(pets) {
  return [["","Choose a pet"],...pets.map((pet) => [String(pet.id),`${pet.name} · ${pet.species}`])];
}

function vetOptions(veterinarians, anyLabel = "Any available veterinarian") {
  return [["",anyLabel],...veterinarians.map((vet) => [
    String(vet.id),
    `${vet.full_name}${vet.specialization ? ` · ${vet.specialization}` : ""}`,
  ])];
}

async function updateAppointmentSlots(options, dateInput, serviceInput, vetInput, slotInput) {
  slotInput.replaceChildren(new Option("Choose a date and service first",""));
  slotInput.disabled = true;
  if (!dateInput.value || !serviceInput.value) return;
  const result = await clientRequest("appointment-slots",{
    date: dateInput.value,
    service_id: serviceInput.value,
    veterinarian_id: vetInput.value,
  });
  slotInput.replaceChildren(new Option(
    result.slots.length ? "Choose an available time" : "No available times for this date",
    "",
  ));
  result.slots.forEach((time) => slotInput.append(new Option(time,time)));
  slotInput.disabled = result.slots.length === 0;
}

async function renderAppointmentBooking() {
  clientLoading("Loading appointment booking options...");
  try {
    const options = await clientRequest("booking-options");
    let activeTriage = null;
    const triageForm = clientForm("Symptom Checker · Preliminary Screening","Assess Symptoms",async (data,currentForm) => {
      const selectedFlags = [...currentForm.querySelectorAll('input[name="triage_flags"]:checked')]
        .map((input) => input.value);
      const result = await clientRequest("triage-assess",{
        pet_id:data.pet_id,
        symptoms:data.symptoms,
        flags:selectedFlags,
      },true);
      activeTriage = {...result,pet_id:String(data.pet_id)};
      triageResult.replaceChildren(
        clientElement("strong",`client-triage-level client-triage-${result.classification}`,`${result.classification.toUpperCase()} · ${result.classification === "red" ? "EMERGENCY" : result.classification === "yellow" ? "URGENT" : "ROUTINE"}`),
        clientElement("p","",result.recommendation),
        clientElement("small","","Preliminary screening only. This is not a diagnosis and cannot rule out an emergency."),
      );
      bookingForm.hidden = result.classification === "red";
      emergencyInfo.hidden = result.classification !== "red";
      if (result.classification !== "red") {
        bookingForm.elements.pet_id.value = String(data.pet_id);
        clientFormMessage(bookingForm,result.classification === "yellow"
          ? "Urgent case: choose the earliest available time. Contact the clinic today if the pet worsens."
          : "Screening complete. You may continue with routine booking.");
      }
    });
    clientSelect(triageForm,"Pet","pet_id",petOptions(options.pets),true);
    triageForm.elements.pet_id.addEventListener("change",() => {
      activeTriage = null;
      bookingForm.hidden = true;
      emergencyInfo.hidden = true;
      triageResult.replaceChildren();
    });
    const redFlags = [
      ["breathing_difficulty","Difficulty breathing"],
      ["collapse_unresponsive","Collapse or unresponsive"],
      ["seizure","Seizure"],
      ["uncontrolled_bleeding","Uncontrolled bleeding"],
      ["suspected_poisoning","Possible poisoning"],
      ["major_trauma","Major injury / trauma"],
      ["unable_to_urinate","Unable to urinate"],
      ["pale_blue_gums","Pale or blue gums"],
    ];
    const urgentFlags = [
      ["repeated_vomiting","Repeated vomiting"],
      ["bloody_diarrhea","Blood in stool"],
      ["not_eating","Not eating"],
      ["significant_pain","Significant pain"],
      ["eye_injury","Eye injury"],
      ["unable_to_bear_weight","Unable to bear weight"],
      ["marked_lethargy","Marked lethargy"],
      ["rapid_worsening","Symptoms rapidly worsening"],
    ];
    const flagGroup = (title,items,className) => {
      const group = clientElement("fieldset",`client-triage-flags ${className}`);
      group.append(clientElement("legend","",title));
      items.forEach(([value,labelText]) => {
        const label = clientElement("label","client-triage-flag");
        const checkbox = document.createElement("input");
        checkbox.type = "checkbox";
        checkbox.name = "triage_flags";
        checkbox.value = value;
        checkbox.addEventListener("change",() => {
          activeTriage = null;
          bookingForm.hidden = true;
          emergencyInfo.hidden = true;
          triageResult.replaceChildren();
        });
        label.append(checkbox,document.createTextNode(labelText));
        group.append(label);
      });
      return group;
    };
    triageForm.append(
      clientElement("p","client-help","Select every warning sign that applies, then describe the symptoms. Severe signs route to emergency guidance instead of regular online booking."),
      flagGroup("Emergency warning signs",redFlags,"is-emergency"),
      flagGroup("Urgent warning signs",urgentFlags,"is-urgent"),
    );
    const symptomsInput = clientTextarea(triageForm,"Describe symptoms, when they started, and any changes","symptoms", "",true);
    symptomsInput.addEventListener("input",() => {
      activeTriage = null;
      bookingForm.hidden = true;
      emergencyInfo.hidden = true;
      triageResult.replaceChildren();
    });
    const triageDisclaimer = clientElement("p","client-triage-disclaimer","Rule-based preliminary screening only. It is not a veterinary diagnosis. If unsure, symptoms worsen, or your pet seems severely unwell, contact a veterinarian immediately.");
    triageForm.append(triageDisclaimer);
    finalizeClientForm(triageForm);
    const triageResult = clientElement("section","client-triage-result");
    const emergencyInfo = clientElement("div","client-emergency-info");
    emergencyInfo.append(
      clientElement("strong","","RED · POSSIBLE EMERGENCY"),
      clientElement("p","","Do not wait for a routine appointment or online reply. Call the clinic or go to the nearest emergency veterinarian now."),
    );
    const form = clientForm("Smart Appointment Scheduling","Submit Appointment Request",async (data,currentForm) => {
      if (!activeTriage || activeTriage.classification === "red" ||
          String(activeTriage.pet_id || data.pet_id) !== String(data.pet_id)) {
        throw new Error("Complete the symptom screening for this pet before booking.");
      }
      data.triage_id = activeTriage.assessment_id;
      data.appointment_at = `${data.date}T${data.time}`;
      delete data.date;
      delete data.time;
      const result = await clientRequest("appointment-create",data,true);
      clientFormMessage(currentForm,`${result.message} Request #${result.appointment_id}. Priority: ${result.triage_level.toUpperCase()}.`);
      currentForm.reset();
      activeTriage = null;
      triageResult.replaceChildren();
      bookingForm.hidden = true;
      currentForm.elements.date.min = clientToday();
      currentForm.elements.date.max = dateAfterDays(options.advance_days);
      currentForm.elements.time.replaceChildren(new Option("Choose a date and service first",""));
      currentForm.elements.time.disabled = true;
    });
    clientSelect(form,"Pet","pet_id",petOptions(options.pets),true);
    const service = clientSelect(form,"Veterinary service","service_id",serviceOptions(options.services),true);
    const vet = clientSelect(form,"Preferred veterinarian","veterinarian_id",vetOptions(options.veterinarians),false);
    const date = clientInput(form,"Appointment date","date","","date",true);
    date.min = clientToday();
    date.max = dateAfterDays(options.advance_days);
    const timeLabel = clientElement("label","client-field","Available appointment time");
    const time = document.createElement("select");
    time.name = "time";
    time.required = true;
    time.disabled = true;
    time.append(new Option("Choose a date and service first",""));
    timeLabel.append(time);
    form.append(timeLabel);
    clientTextarea(form,"Reason for visit","reason_for_visit");
    clientTextarea(form,"Current pet condition / symptoms","pet_condition");
    clientTextarea(form,"Additional notes for the clinic","notes");
    [date,service,vet].forEach((input) => input.addEventListener("change",async () => {
      try {
        await updateAppointmentSlots(options,date,service,vet,time);
      } catch (error) {
        clientFormMessage(form,error.message,false);
      }
    }));
    const policy = clientElement("p","client-help",`Clinic hours: ${options.operating_hours}. Book up to ${options.advance_days} days ahead. Requests remain pending until clinic staff reviews them.`);
    finalizeClientForm(form);
    const bookingForm = form;
    bookingForm.hidden = true;
    bookingForm.elements.pet_id.addEventListener("change",() => {
      if (activeTriage && String(activeTriage.pet_id) !== String(bookingForm.elements.pet_id.value)) {
        activeTriage = null;
        bookingForm.hidden = true;
        triageResult.replaceChildren();
        clientFormMessage(triageForm,"Run the symptom screening again for the selected pet.",false);
      }
    });
    const emptyNotice = options.pets.length ? null : clientElement("p","client-empty","Register a pet profile before booking an appointment.");
    pageContent.replaceChildren(
      ...(emptyNotice ? [emptyNotice] : []),
      triageForm,
      triageResult,
      emergencyInfo,
      bookingForm,
      policy,
    );
    emergencyInfo.hidden = true;
    if (!options.services.length) bookingForm.prepend(clientElement("p","client-empty","No clinic services are currently available for booking."));
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

function appointmentDetails(appointment) {
  const section = clientElement("section","client-detail-card");
  section.append(
    clientElement("h2","",`Appointment #${appointment.id}`),
    clientElement("p","",`Pet: ${appointment.pet_name} (${appointment.species})`),
    clientElement("p","",`Service: ${appointment.service_name || "Not specified"} · ${appointment.service_category || ""}`),
    clientElement("p","",`Veterinarian: ${appointment.veterinarian_name || "To be assigned"}`),
    clientElement("p","",`Date and time: ${appointment.appointment_at}`),
    clientElement("p","",`Status: ${appointment.status}`),
    clientElement("p","",`Reason for visit: ${appointment.reason_for_visit || "Not provided"}`),
    clientElement("p","",`Pet condition: ${appointment.pet_condition || "Not provided"}`),
    clientElement("p","",`Additional notes: ${appointment.notes || "None"}`),
  );
  if (appointment.reschedule_request_id) {
    section.append(clientElement("p","",`Reschedule request: ${appointment.reschedule_status} · ${appointment.requested_reschedule_at || ""} ${appointment.reschedule_reason || ""}`));
  }
  section.append(clientAction("Close Details",() => section.remove()));
  return section;
}

async function openRescheduleForm(appointment, target) {
  target.replaceChildren(clientElement("div","client-empty","Loading available dates..."));
  try {
    const options = await clientRequest("booking-options");
    const form = clientForm(`Request a New Time for Appointment #${appointment.id}`,"Submit Reschedule Request",async (data,currentForm) => {
      data.id = appointment.id;
      data.requested_at = `${data.date}T${data.time}`;
      delete data.date;
      delete data.time;
      const result = await clientRequest("appointment-reschedule-request",data,true);
      clientFormMessage(currentForm,result.message);
      await renderClientAppointments();
    });
    const service = clientSelect(form,"Service","service_id",[
      [String(appointment.service_id),appointment.service_name || "Current appointment service"],
    ],true);
    service.disabled = true;
    const vet = clientSelect(form,"Veterinarian","veterinarian_id",[
      [appointment.veterinarian_id ? String(appointment.veterinarian_id) : "",appointment.veterinarian_name || "Any available veterinarian"],
    ]);
    vet.disabled = true;
    const date = clientInput(form,"Requested date","date","","date",true);
    date.min = clientToday();
    date.max = dateAfterDays(options.advance_days);
    const timeLabel = clientElement("label","client-field","Available time");
    const time = document.createElement("select");
    time.name = "time";
    time.required = true;
    time.disabled = true;
    time.append(new Option("Choose a date first",""));
    timeLabel.append(time);
    clientTextarea(form,"Reason for rescheduling","reason");
    form.append(timeLabel);
    date.addEventListener("change",async () => {
      try {
        await updateAppointmentSlots(options,date,service,vet,time);
      } catch (error) {
        clientFormMessage(form,error.message,false);
      }
    });
    form.append(clientAction("Close",() => target.replaceChildren()));
    finalizeClientForm(form);
    target.replaceChildren(form);
  } catch (error) {
    target.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderClientAppointments() {
  clientLoading("Loading your appointments...");
  try {
    const result = await clientRequest("appointments-list");
    const summary = clientElement("div","client-metrics");
    summary.append(
      clientMetric("Total Appointments",result.appointments.length,null),
      clientMetric("Pending",result.appointments.filter((item) => item.status === "pending").length,null),
      clientMetric("Approved",result.appointments.filter((item) => item.status === "approved").length,null),
    );
    const detailTarget = clientElement("div","client-inline-panel");
    const actions = clientElement("section","client-record-section");
    actions.append(clientElement("h2","","Appointment Actions"));
    const rows = result.appointments.map((item) => {
      const row = clientElement("div","client-appointment-card");
      row.append(
        clientElement("div","client-appointment-main",`${item.pet_name} · ${item.service_name || "Appointment"}`),
        clientElement("p","",`${item.appointment_at} · ${item.veterinarian_name || "Veterinarian to be assigned"}`),
        clientElement("span",`client-status client-status-${item.status}`,item.status),
      );
      const controls = clientElement("div","client-action-row");
      controls.append(clientAction("View Details",() => detailTarget.replaceChildren(appointmentDetails(item))));
      if (["pending","approved"].includes(item.status) && new Date(String(item.appointment_at).replace(" ","T")) > new Date()) {
        controls.append(
          clientAction("Request Reschedule",() => openRescheduleForm(item,detailTarget)),
          clientAction("Cancel Appointment",async () => {
            if (!window.confirm(`Cancel appointment #${item.id}?`)) return;
            try {
              const cancelled = await clientRequest("appointment-cancel",{id:item.id},true);
              window.alert(cancelled.message);
              await renderClientAppointments();
            } catch (error) {
              window.alert(error.message);
            }
          },"button button-danger"),
        );
      }
      if (item.reschedule_status === "pending") {
        controls.append(clientElement("p","client-help",`Reschedule request pending: ${item.requested_reschedule_at}`));
      }
      row.append(controls);
      return row;
    });
    const list = clientElement("div","client-appointments");
    if (rows.length) rows.forEach((row) => list.append(row));
    else list.append(clientElement("p","client-empty","No appointments yet. Book an appointment to see it here."));
    actions.append(list);
    const history = clientRecordSection(
      "Appointment History",
      ["Appointment ID","Pet","Service","Veterinarian","Date and time","Status","Reason","Submitted"],
      result.appointments.map((item) => [
        item.id,item.pet_name,item.service_name,item.veterinarian_name,item.appointment_at,
        item.status,item.reason_for_visit,item.created_at,
      ]),
    );
    pageContent.replaceChildren(summary,detailTarget,actions,history);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderReservationBooking() {
  clientLoading("Loading available services...");
  try {
    const booking = await clientRequest("booking-options");
    const services = booking.services;
    const pets = booking.pets;
    const form = clientForm("Reserve a Clinic Service","Submit Reservation Request",async (data,currentForm) => {
      data.reservation_at = data.reservation_at.replace("T"," ");
      const result = await clientRequest("reservation-create",data,true);
      clientFormMessage(currentForm,`${result.message} Request #${result.reservation_id}. Estimated service price: ₱${Number(result.service_price).toFixed(2)}.`);
      currentForm.reset();
      currentForm.elements.reservation_at.min = clientDateTimeLocal();
    });
    clientSelect(form,"Pet","pet_id",petOptions(pets),true);
    clientSelect(form,"Service","service_id",serviceOptions(services),true);
    const when = clientInput(form,"Requested date and time","reservation_at","","datetime-local",true);
    when.min = clientDateTimeLocal();
    when.max = `${dateAfterDays(booking.advance_days)}T23:59`;
    clientTextarea(form,"Reservation notes","notes");
    const prices = clientRecordSection(
      "Available Services",
      ["Service","Category","Description","Price","Duration"],
      services.map((service) => [
        service.service_name,service.category,service.description,`₱${Number(service.price).toFixed(2)}`,`${service.duration_minutes} minutes`,
      ]),
    );
    const notice = clientElement("p","client-help",`Operating hours: ${booking.operating_hours}. Reservation requests are sent to clinic staff for confirmation.`);
    finalizeClientForm(form);
    pageContent.replaceChildren(form,notice,prices);
    if (!pets.length) pageContent.prepend(clientElement("p","client-empty","Register a pet profile before making a reservation."));
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderClientReservations() {
  clientLoading("Loading your reservations...");
  try {
    const result = await clientRequest("reservations-list");
    const list = clientElement("div","client-reservations");
    result.reservations.forEach((item) => {
      const card = clientElement("article","client-reservation-card");
      card.append(
        clientElement("h2","",`${item.service_name} · ${item.pet_name}`),
        clientElement("p","",`Reservation #${item.id} · ${item.reservation_at}`),
        clientElement("p","",`Estimated service price: ₱${Number(item.service_price).toFixed(2)}`),
        clientElement("p","",item.notes || "No additional notes."),
        clientElement("span",`client-status client-status-${item.status}`,item.status),
      );
      if (["pending","approved"].includes(item.status) && new Date(String(item.reservation_at).replace(" ","T")) > new Date()) {
        card.append(clientAction("Cancel Reservation",async () => {
          if (!window.confirm(`Cancel reservation #${item.id}?`)) return;
          try {
            const response = await clientRequest("reservation-cancel",{id:item.id},true);
            window.alert(response.message);
            await renderClientReservations();
          } catch (error) {
            window.alert(error.message);
          }
        },"button button-danger"));
      }
      list.append(card);
    });
    if (!result.reservations.length) list.append(clientElement("p","client-empty","No service reservations yet."));
    const history = clientRecordSection(
      "Reservation History",
      ["Reservation ID","Pet","Service","Date and time","Price","Status","Notes","Submitted"],
      result.reservations.map((item) => [
        item.id,item.pet_name,item.service_name,item.reservation_at,
        `₱${Number(item.service_price).toFixed(2)}`,item.status,item.notes,item.created_at,
      ]),
    );
    pageContent.replaceChildren(list,history);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderClientPayments() {
  clientLoading("Loading your payment history...");
  try {
    const result = await clientRequest("payments-list");
    const totalPaid = result.payments.filter((payment) => payment.status === "paid")
      .reduce((total,payment) => total + Number(payment.amount || 0),0);
    const summary = clientElement("div","client-metrics");
    summary.append(
      clientMetric("Payment Records",result.payments.length,null),
      clientMetric("Successful Payments",result.payments.filter((payment) => payment.status === "paid").length,null),
      clientMetric("Total Paid",`₱${totalPaid.toFixed(2)}`,null),
    );
    const history = clientRecordSection(
      "Payment History",
      ["Receipt","Pet","Service","Appointment","Reservation","Service price","Additional charges","Total","Method","Reference","Status","Paid at"],
      result.payments.map((payment) => [
        `#${payment.id}`,payment.pet_name,payment.service_name,payment.appointment_at,payment.reservation_at,
        `₱${Number(payment.service_price || 0).toFixed(2)}`,
        `₱${Number(payment.additional_charges || 0).toFixed(2)}`,
        `₱${Number(payment.amount || 0).toFixed(2)}`,payment.payment_method,
        payment.reference_number,payment.status,payment.paid_at,
      ]),
    );
    const receiptArea = clientElement("div","client-receipts");
    result.payments.forEach((payment) => {
      const receipt = clientElement("article","client-receipt");
      receipt.append(
        clientElement("h2","","NVP ANIMAL CLINIC · RECEIPT"),
        clientElement("p","",`Receipt #${payment.id} · ${payment.created_at}`),
        clientElement("p","",`Pet: ${payment.pet_name || "—"} · Service: ${payment.service_name || "Clinic service"}`),
        clientElement("p","",`Payment method: ${payment.payment_method} · Reference: ${payment.reference_number || "—"}`),
        clientElement("strong","",`Total: ₱${Number(payment.amount || 0).toFixed(2)} · ${payment.status}`),
      );
      receipt.append(clientPrintReceiptButton(payment.id,receipt));
      receiptArea.append(receipt);
    });
    if (!result.payments.length) receiptArea.append(clientElement("p","client-empty","No payments have been recorded for your account."));
    pageContent.replaceChildren(summary,history,receiptArea);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function renderClientProfile() {
  clientLoading("Loading your profile...");
  try {
    const result = await clientRequest("profile");
    const profile = result.profile;
    const profileForm = clientForm("Account Information","Save Profile",async (data,currentForm) => {
      const response = await clientRequest("profile-update",data,true);
      clientName = response.name;
      sessionStorage.setItem("nvp_client_name",response.name);
      clientUser.textContent = response.name;
      clientWelcome.textContent = `Welcome, ${response.name}. Manage your pet care services from here.`;
      clientFormMessage(currentForm,"Profile updated successfully.");
    });
    clientInput(profileForm,"Full name","full_name",profile.full_name,"text",true).maxLength = 120;
    const email = clientInput(profileForm,"Email address","email",profile.email,"email",true);
    email.readOnly = true;
    clientInput(profileForm,"Phone number","phone",profile.phone,"tel",true).maxLength = 40;
    clientTextarea(profileForm,"Address","address",profile.address,true);
    clientInput(profileForm,"Profile picture URL (HTTPS)","profile_picture",profile.profile_picture || "","url");
    profileForm.append(
      clientElement("p","client-help",`Account created: ${profile.created_at} · Status: ${Number(profile.is_active) ? "Active" : "Inactive"}`),
    );
    const passwordForm = clientForm("Change Password","Update Password",async (data,currentForm) => {
      if (data.new_password !== data.new_password_confirm) {
        throw new Error("The new password entries do not match.");
      }
      delete data.new_password_confirm;
      const response = await clientRequest("password-change",data,true);
      clientFormMessage(currentForm,response.message);
      currentForm.reset();
    });
    const currentPassword = clientInput(passwordForm,"Current password","current_password","","password",true);
    currentPassword.autocomplete = "current-password";
    currentPassword.maxLength = 72;
    const newPassword = clientInput(passwordForm,"New password (minimum 8 characters)","new_password","","password",true);
    newPassword.minLength = 8;
    newPassword.maxLength = 72;
    passwordForm.elements.new_password.autocomplete = "new-password";
    const confirmPassword = clientInput(passwordForm,"Confirm new password","new_password_confirm","","password",true);
    confirmPassword.minLength = 8;
    confirmPassword.maxLength = 72;
    confirmPassword.autocomplete = "new-password";
    finalizeClientForm(profileForm);
    finalizeClientForm(passwordForm);
    pageContent.replaceChildren(profileForm,passwordForm);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

async function loadClientClinicalRecords(pageKey) {
  const loading = document.createElement("div");
  loading.className = "client-empty";
  loading.textContent = "Loading clinical records...";
  pageContent.replaceChildren(loading);
  try {
    const result = await clientRequest("clinical-records");
    const records = result.clinical_records;
    const sections = [];
    if (pageKey === "medical-records") {
      sections.push(
        clientRecordSection("Consultation History", ["Patient","Date","Veterinarian","Complaint","Findings","Notes","Status"], records.consultations.map((item) => [
          item.pet_name,item.consultation_at,item.veterinarian_name,item.chief_complaint,
          item.examination_findings,item.consultation_notes,item.status,
        ])),
        clientRecordSection("Diagnosis History", ["Patient","Date","Veterinarian","Diagnosis","Category","Severity","Notes","Lab results"], records.diagnoses.map((item) => [
          item.pet_name,item.diagnosis_date,item.veterinarian_name,item.diagnosis_name,
          item.disease_category,item.severity,item.diagnostic_notes,item.laboratory_results,
        ])),
        clientRecordSection("Treatment History", ["Patient","Date","Veterinarian","Treatment","Procedures","Medication","Dosage","Instructions","Status","Next treatment"], records.treatments.map((item) => [
          item.pet_name,item.treatment_date,item.veterinarian_name,item.treatment_description,
          item.medical_procedures,item.medication_administered,item.dosage,
          item.treatment_instructions,item.treatment_status,item.next_treatment_at,
        ])),
        clientRecordSection("Medical Certificates", ["Patient","Type","Exam date","Findings","Diagnosis","Vaccination","Certificate date","Remarks","Status"], records.certificates.map((item) => [
          item.pet_name,item.certificate_type,item.examination_date,item.medical_findings,
          item.diagnosis,item.vaccination_status,item.certificate_date,item.certificate_remarks,item.certificate_status,
        ])),
        clientRecordSection("Follow-Up Monitoring", ["Patient","Follow-up date","Veterinarian","Previous diagnosis","Previous treatment","Instructions","Status","Progress"], records.follow_ups.map((item) => [
          item.pet_name,item.follow_up_date,item.veterinarian_name,item.previous_diagnosis,
          item.previous_treatment,item.follow_up_instructions,item.follow_up_status,item.patient_progress,
        ])),
        clientRecordSection("Previous Medical Records", ["Patient","Date","Veterinarian","Diagnosis","Treatment","Medication","Vaccination history"], records.legacy_records.map((item) => [
          item.pet_name,item.consultation_at,item.veterinarian_name,item.diagnosis,
          item.treatment,item.prescribed_medication,item.vaccination_history,
        ])),
      );
    } else if (pageKey === "vaccinations") {
      sections.push(clientRecordSection("Vaccination History", ["Patient","Vaccine","Type","Date","Dosage","Lot number","Administered by","Next vaccination","Status","Notes"], records.vaccinations.map((item) => [
        item.pet_name,item.vaccine_name,item.vaccine_type,item.vaccination_date,item.dosage,
        item.lot_number,item.administered_by,item.next_vaccination_date,item.vaccination_status,item.notes,
      ])));
    } else {
      sections.push(clientRecordSection("Prescription Records", ["Patient","Medication","Type","Dosage","Frequency","Duration","Quantity","Instructions","Date","Status"], records.prescriptions.map((item) => [
        item.pet_name,item.medication_name,item.medication_type,item.dosage,item.frequency,
        item.duration,item.quantity,item.administration_instructions,item.prescription_date,item.prescription_status,
      ])));
    }
    const toolbar = clientElement("div","client-action-row");
    toolbar.append(clientPrintButton("Print / Save Records as PDF",`NVP ${pageTitle.textContent}`));
    pageContent.replaceChildren(toolbar,...sections);
  } catch (error) {
    loading.textContent = error.message;
  }
}

function clientRecordSection(title, headers, rows) {
  const section = document.createElement("section");
  section.className = "client-record-section";
  const heading = document.createElement("h2");
  heading.textContent = title;
  section.append(heading);
  if (!rows.length) {
    const empty = document.createElement("p");
    empty.className = "client-empty";
    empty.textContent = "No records available.";
    section.append(empty);
    return section;
  }
  const scroll = document.createElement("div");
  scroll.className = "client-record-scroll";
  const table = document.createElement("table");
  table.className = "client-record-table";
  const thead = document.createElement("thead");
  const headerRow = document.createElement("tr");
  headers.forEach((value) => {
    const cell = document.createElement("th");
    cell.textContent = value;
    headerRow.append(cell);
  });
  thead.append(headerRow);
  const tbody = document.createElement("tbody");
  rows.forEach((row) => {
    const tableRow = document.createElement("tr");
    row.forEach((value) => {
      const cell = document.createElement("td");
      cell.textContent = value === null || value === "" ? "-" : String(value);
      tableRow.append(cell);
    });
    tbody.append(tableRow);
  });
  table.append(thead, tbody);
  scroll.append(table);
  section.append(scroll);
  return section;
}

async function loadClientNotifications() {
  clientLoading("Loading notifications...");
  try {
    const result = await clientRequest("notifications");
    if (!result.notifications.length) {
      pageContent.replaceChildren(clientElement("div","client-empty","No notifications yet."));
      return;
    }
    const list = document.createElement("div");
    list.className = "client-notifications";
    const unread = result.notifications.filter((item) => !Number(item.is_read)).length;
    list.append(clientElement("p","client-help",`${unread} unread notification${unread === 1 ? "" : "s"}.`));
    result.notifications.forEach((notification) => {
      const card = document.createElement("article");
      card.className = `client-notification${Number(notification.is_read) ? "" : " is-unread"}`;
      const title = document.createElement("h2");
      title.textContent = notification.title;
      const message = document.createElement("p");
      message.textContent = notification.message;
      const date = document.createElement("time");
      date.textContent = notification.created_at;
      const meta = clientElement("p","client-notification-meta",`${notification.category} · ${Number(notification.is_read) ? "Read" : "Unread"}`);
      card.append(title, message, date,meta);
      if (!Number(notification.is_read)) {
        card.append(clientAction("Mark as Read",async () => {
          try {
            await clientRequest("notification-read",{
              id:notification.id,
              source:notification.source,
            },true);
            await loadClientNotifications();
          } catch (error) {
            window.alert(error.message);
          }
        }));
      }
      list.append(card);
    });
    pageContent.replaceChildren(list);
  } catch (error) {
    pageContent.replaceChildren(clientElement("div","client-empty",error.message));
  }
}

function escapeHtml(value) {
  const element = document.createElement("span");
  element.textContent = value;
  return element.innerHTML;
}

menu.addEventListener("click", (event) => {
  const item = event.target.closest(".client-menu-item");
  if (item) showClientPage(item.dataset.page);
});

document.querySelector("#client-logout").addEventListener("click", async () => {
  try {
    const response = await fetch("api/auth.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": clientCsrf },
      body: JSON.stringify({ action: "logout" }),
    });
    if (!response.ok) {
      const result = await response.json();
      throw new Error(result.message || "Could not log out.");
    }
    sessionStorage.removeItem("nvp_client_name");
    sessionStorage.removeItem("nvp_client_csrf");
    window.location.href = "index.html#login";
  } catch (error) {
    clientWelcome.textContent = error.message;
  }
});

async function restoreClientSession() {
  try {
    const response = await fetch("api/auth.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "me" }),
    });
    if (!response.ok) throw new Error("Client session is not active.");
    const result = await response.json();
    clientCsrf = result.csrf;
    sessionStorage.setItem("nvp_client_csrf", clientCsrf);
    sessionStorage.setItem("nvp_client_name", result.client.full_name);
    clientUser.textContent = result.client.full_name;
    clientWelcome.textContent = `Welcome, ${result.client.full_name}. Manage your pet care services from here.`;
    showClientPage("dashboard");
  } catch {
    window.location.replace("index.html#login");
  }
}

restoreClientSession();
