const views = document.querySelectorAll("[data-view]");
const registerAccountType = document.querySelector("#register-account-type");
const registerRoleField = document.querySelector("#register-role-field");
const registerRoleOptions = [...document.querySelectorAll('input[name="team_role"]')];
const resendVerificationButton = document.querySelector("#resend-verification");
const onboardingTitle = document.querySelector("#onboarding-title");
const onboardingMessage = document.querySelector("#onboarding-message");
const onboardingDocument = document.querySelector("#onboarding-document");
const onboardingLogoutButton = document.querySelector("#onboarding-logout");

function redirectLocalPreviewToXampp() {
  const hostname = window.location.hostname.toLowerCase();
  const isLocalHost = ["localhost", "127.0.0.1", "::1"].includes(hostname);
  const isProjectPath = /^\/nvp_clinic(?:\/|$)/i.test(window.location.pathname);
  const isApachePort = window.location.port === "" || window.location.port === "80";

  if (isLocalHost && (!isProjectPath || !isApachePort)) {
    const target = new URL("http://localhost/nvp_clinic/");
    target.hash = window.location.hash;
    window.location.replace(target.href);
    return true;
  }
  return false;
}

function getAuthApiUrl() {
  if (!["http:", "https:"].includes(window.location.protocol)) {
    throw new Error("Buksan ang site sa XAMPP o sa PHP hosting URL para gumana ang login.");
  }
  return new URL("api/auth.php", document.baseURI).href;
}

redirectLocalPreviewToXampp();

function showView() {
  const [requestedView, requestedType] = window.location.hash.slice(1).split("/");
  const activeView = ["home", "login", "register", "account-type", "team-type", "onboarding"].includes(requestedView)
    ? requestedView === "team-type" ? "register" : requestedView
    : "home";
  const isTeamRegistration = requestedView === "team-type" || requestedType === "team";

  views.forEach((view) => {
    view.hidden = view.dataset.view !== activeView;
  });

  if (activeView === "register") {
    const selectedRole = ["admin", "staff", "veterinarian"].includes(requestedType)
      ? requestedType
      : "";
    const isTeamFlow = isTeamRegistration || selectedRole !== "";
    const accountType = isTeamFlow ? selectedRole : "client";
    registerRoleField.hidden = !isTeamFlow;
    registerRoleField.disabled = !isTeamFlow;
    registerRoleOptions.forEach((option) => {
      option.checked = isTeamFlow && option.value === accountType;
      option.required = isTeamFlow;
      option.closest(".role-choice-option").classList.toggle("is-selected", option.checked);
    });
    registerAccountType.value = accountType;
    updateRegistrationCopy(accountType);
  }

  if (activeView === "onboarding") {
    loadPendingApplication();
  }
}

function updateRegistrationCopy(accountType) {
  const typeLabel = accountType
    ? accountType.charAt(0).toUpperCase() + accountType.slice(1)
    : "Clinic Team";
  document.querySelector("#register-eyebrow").textContent = accountType === "client"
    ? "CLIENT PORTAL"
    : `${typeLabel} ACCESS REQUEST`;
  document.querySelector("#register-title").textContent = accountType === "client"
    ? "Create your account"
    : accountType
      ? `Register as ${typeLabel}`
      : "Register for clinic team access";
  document.querySelector("#register-intro").textContent = accountType === "client"
    ? "Enter your information, verify your email, and submit the requested document for Admin approval."
    : accountType
      ? "I-verify ang email at isumite ang kailangang dokumento. Restricted muna ang account hanggang aprubahan ng Admin."
      : "Piliin ang role. I-verify ang email at isumite ang kailangang dokumento para ma-review ng Admin.";
  document.querySelector("#register-login-copy").textContent = accountType === "client"
    ? "Already have an account?"
    : "May approved account ka na?";
  const loginLink = document.querySelector("#register-login-link");
  loginLink.href = "#login";
  loginLink.textContent = "Log in";
  document.querySelector("#register-form button[type='submit']").textContent = accountType === "client"
    ? "Register"
    : "Submit access request";
}

registerRoleOptions.forEach((option) => {
  option.addEventListener("change", () => {
    registerRoleOptions.forEach((roleOption) => {
      roleOption.closest(".role-choice-option").classList.toggle("is-selected", roleOption.checked);
    });
    registerAccountType.value = option.value;
    updateRegistrationCopy(option.value);
  });
});

window.addEventListener("hashchange", showView);

async function submitForm(
  form,
  messageElement,
  action,
  apiUrl = getAuthApiUrl(),
  payloadOverride = null,
  buttonOverride = null,
) {
  const submitButton = buttonOverride || form.querySelector('button[type="submit"]');
  const originalButtonLabel = submitButton.textContent;
  const formData = new FormData(form);
  const payload = payloadOverride || Object.fromEntries(formData.entries());

  messageElement.textContent = "";
  messageElement.classList.remove("is-success");
  submitButton.disabled = true;
  submitButton.setAttribute("aria-busy", "true");
  if (action === "register") {
    submitButton.textContent = "Registering...";
  } else if (action === "login") {
    submitButton.textContent = "Logging in...";
  } else if (action === "resend-verification") {
    submitButton.textContent = "Sending...";
  }

  try {
    let response;
    try {
      response = await fetch(apiUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action, ...payload }),
      });
    } catch (error) {
      if (error instanceof TypeError) {
        throw new Error(
          "Hindi maabot ang API ng site. Tiyaking naka-host ito sa PHP server at tumatakbo ang Apache at MySQL."
        );
      }
      throw error;
    }

    const responseText = await response.text();
    if (response.status === 405) {
      throw new Error("HTTP 405: Hindi PHP API ang sumagot. I-host ang site sa server na nagpapatakbo ng PHP, hindi sa GitHub Pages.");
    }
    let result;

    try {
      result = JSON.parse(responseText);
    } catch {
      if (/method not allowed/i.test(responseText)) {
        throw new Error(
          "Hindi tumatakbo ang PHP API. Tiyaking PHP hosting ang gamit, hindi GitHub Pages."
        );
      }

      throw new Error(
        `Hindi inaasahang sagot ng server (HTTP ${response.status}). Tiyaking tumatakbo ang PHP API sa hosting.`
      );
    }

    if (!response.ok) {
      const error = new Error(result.message || "Hindi naproseso ang kahilingan. Subukan muli.");
      error.code = result.code || "";
      throw error;
    }

    return result;
  } finally {
    submitButton.disabled = false;
    submitButton.removeAttribute("aria-busy");
    submitButton.textContent = originalButtonLabel;
  }
}

const registerForm = document.querySelector("#register-form");
const registerMessage = document.querySelector("#register-message");
const loginForm = document.querySelector("#login-form");
const loginMessage = document.querySelector("#login-message");

registerForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const fields = new FormData(registerForm);
  const password = fields.get("password");
  const passwordConfirm = fields.get("password_confirm");

  if (password !== passwordConfirm) {
    registerMessage.textContent = "Hindi magkatugma ang password at confirmation.";
    registerMessage.classList.remove("is-success");
    return;
  }

  try {
    const result = await submitForm(registerForm, registerMessage, "register");
    const accountType = fields.get("account_type");
    registerForm.reset();
    registerForm.elements.account_type.value = accountType;
    if (accountType !== "client" && !registerRoleField.disabled) {
      const selectedRole = registerRoleOptions.find((option) => option.value === accountType);
      if (selectedRole) {
        selectedRole.checked = true;
        selectedRole.closest(".role-choice-option").classList.add("is-selected");
      }
    }
    registerMessage.textContent = result.message;
    registerMessage.classList.add("is-success");
  } catch (error) {
    registerMessage.textContent = error.message;
    registerMessage.classList.remove("is-success");
  }
});

loginForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  resendVerificationButton.hidden = true;

  try {
    const result = await submitForm(loginForm, loginMessage, "login");
    if (result.admin) {
      sessionStorage.removeItem("nvp_client_name");
      sessionStorage.removeItem("nvp_client_csrf");
      sessionStorage.removeItem("nvp_pending_csrf");
      window.location.replace(new URL("admin.html", document.baseURI).href);
    } else if (result.pending_application) {
      sessionStorage.removeItem("nvp_client_name");
      sessionStorage.removeItem("nvp_client_csrf");
      sessionStorage.setItem("nvp_pending_csrf", result.csrf);
      window.location.replace(new URL("index.html#onboarding", document.baseURI).href);
    } else {
      loginMessage.textContent = `${result.message} ${result.name}`;
      loginMessage.classList.add("is-success");
      sessionStorage.removeItem("nvp_pending_csrf");
      sessionStorage.setItem("nvp_client_name", result.name);
      sessionStorage.setItem("nvp_client_csrf", result.csrf);
      window.location.replace(new URL("client.html", document.baseURI).href);
    }
  } catch (error) {
    loginMessage.textContent = error.message;
    loginMessage.classList.remove("is-success");
    resendVerificationButton.hidden = error.code !== "email_not_verified";
  }
});

resendVerificationButton.addEventListener("click", async () => {
  const email = loginForm.elements.email.value.trim();
  if (!email) {
    loginMessage.textContent = "Ilagay muna ang email address para makapagpadala kami ng panibagong link.";
    loginMessage.classList.remove("is-success");
    return;
  }

  try {
    const result = await submitForm(
      loginForm,
      loginMessage,
      "resend-verification",
      getAuthApiUrl(),
      { email },
      resendVerificationButton,
    );
    loginMessage.textContent = result.message;
    loginMessage.classList.add("is-success");
  } catch (error) {
    loginMessage.textContent = error.message;
    loginMessage.classList.remove("is-success");
  }
});

async function loadPendingApplication() {
  onboardingTitle.textContent = "Registration pending";
  onboardingMessage.textContent = "Checking your registration status...";
  onboardingDocument.textContent = "";
  try {
    const response = await fetch(getAuthApiUrl(), {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": sessionStorage.getItem("nvp_pending_csrf") || "",
      },
      body: JSON.stringify({ action: "application-status" }),
    });
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "Hindi makuha ang registration status.");
    }

    const application = result.application;
    const documentRequirements = {
      client: "Submit a pet ownership or vaccination record to the clinic Admin.",
      staff: "Submit a valid ID or proof of employment to the clinic Admin.",
      veterinarian: "Submit a copy of your professional license to the clinic Admin.",
      admin: "Submit an ID and proof that you are authorized to administer the clinic system.",
    };
    onboardingDocument.textContent =
      documentRequirements[application.account_type] ||
      "Submit the identity and role document requested by the clinic Admin.";

    if (application.status === "approved") {
      onboardingTitle.textContent = "Account approved";
      onboardingMessage.textContent = "Your account is approved. Log in again to open the features for your account role.";
    } else if (application.status === "rejected") {
      onboardingTitle.textContent = "Registration not approved";
      onboardingMessage.textContent = application.review_note
        ? `Admin note: ${application.review_note}`
        : "Contact the clinic Admin for details.";
    } else {
      onboardingTitle.textContent = `Pending ${application.account_type} approval`;
      onboardingMessage.textContent =
        "Your email is verified. Submit the required document to the clinic Admin. Your account stays restricted until the Admin reviews it.";
    }
  } catch (error) {
    onboardingMessage.textContent = error.message;
    onboardingDocument.textContent = "Return to login and sign in again to check your application.";
  }
}

onboardingLogoutButton.addEventListener("click", async () => {
  onboardingLogoutButton.disabled = true;
  try {
    const response = await fetch(getAuthApiUrl(), {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": sessionStorage.getItem("nvp_pending_csrf") || "",
      },
      body: JSON.stringify({ action: "logout" }),
    });
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "Hindi nakapag-log out.");
    }
    sessionStorage.removeItem("nvp_pending_csrf");
    window.location.replace(new URL("index.html#login", document.baseURI).href);
  } catch (error) {
    onboardingMessage.textContent = error.message;
    onboardingLogoutButton.disabled = false;
  }
});

showView();
