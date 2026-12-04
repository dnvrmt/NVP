# NVP Registration and Access Approval

Open the site through XAMPP at `http://localhost/nvp_clinic/`. Clicking **Get Started** offers two choices: Client or Clinic Team. The Clinic Team button opens the registration form, where the user selects Admin, Staff, or Veterinarian.

## Deploying to PHP hosting

GitHub Pages does not run PHP or provide a MySQL database. Host the whole project on a PHP web host instead, with the frontend and `api/` folder on the same domain. For example, upload the project to `public_html/nvp_clinic/` so it opens at `https://your-domain.example/nvp_clinic/`. The frontend and API use same-origin requests and sessions.

### Tiiny Host compatibility

Tiiny Host's [free PHP hosting page](https://tiiny.host/host/free-php-hosting/) describes uploading PHP files and says current support is for single PHP files; it does not document a MySQL database service. This app requires multiple PHP API files and MySQL/MariaDB, so do not treat a Tiiny upload as a complete deployment unless Tiiny confirms support for both multi-file PHP applications and database connections. Hosting only the frontend on Tiiny would require a separately hosted API/database and cross-origin session changes.

1. Create a MySQL/MariaDB database and database user in the hosting control panel, then grant that user access to the database.
2. Export the existing `nvp_clinic` database from local phpMyAdmin and import it into the hosted database. This project does not include the initial registration schema; `api/admin_modules.sql` is a migration for an existing database, not a database installer. Do not upload real clinic/client records unless authorized.
3. Upload the project files, including `api/`, to the hosting account. Do not upload database passwords, email app passwords, or database exports to a public GitHub repository.
4. Configure these server-side environment variables in the hosting control panel (never in browser JavaScript):
   - `NVP_DB_HOST`
   - `NVP_DB_NAME`
   - `NVP_DB_USER`
   - `NVP_DB_PASSWORD`
   - `NVP_APP_URL` — the public HTTPS base URL, such as `https://your-domain.example/nvp_clinic`. Do not set this to `localhost` on a public host: verification links are built from this value, and `localhost` only opens on the server computer.
   - `NVP_MAIL_FROM` — an email address permitted by the hosting provider's mail setup
5. Enable HTTPS and test login, registration, and email verification. PHP email delivery depends on the host's mail configuration; some hosts require SMTP setup or a supported mail service.

The login and dashboard paths now resolve relative to the installed project folder, so the app can be hosted at the domain root or in a subfolder. It still needs a PHP server and a reachable MySQL/MariaDB database; uploading it to GitHub Pages alone will not make authentication work.

All four user types sign in from the same **Login** page with an email and password. Applicants who verify their email can sign in to a restricted status page while awaiting review. Admins may also approve an applicant who has not verified email after reviewing the required document. Once approved, the applicant can immediately sign in with the registered email and password. Approved Clients open the Client portal, while approved Admin, Staff, and Veterinarian accounts open their role-specific dashboard.

Every new registration is stored as a pending access request and receives a **Register now** email link. The verification link expires after 24 hours; applicants can request another link from the Login page. Email verification lets an applicant sign in to the restricted status page, but it is not required for final Admin approval. Documents are submitted to the Admin outside this app; the Admin must review the document before approving the request. Client applicants submit a pet ownership or vaccination record, Staff submit a valid ID or proof of employment, Veterinarians submit a professional license, and Admin applicants submit an ID and proof of authorization. An Admin reviews and approves or rejects each request; a decision email containing the rejection reason is sent after the review is saved. A Super Admin can also approve requests for initial setup or account recovery. Approved accounts only receive the features assigned to their role.

The app expects an existing `nvp_clinic` database with its core registration tables. This project does not include a database bootstrap installer. After backing up the database, apply or re-run the clinic dashboard migration from the project folder in PowerShell:

```powershell
Get-Content -Raw api\admin_modules.sql | & 'C:\xampp\mysql\bin\mysql.exe' -u root nvp_clinic
```

Ensure MySQL is running in XAMPP. The migration preserves existing records and marks legacy requests as email-verified so they are not blocked by the new verification flow.

## Email setup for XAMPP

Email verification requires XAMPP Sendmail and a Gmail account with 2-Step Verification enabled. Create a Google App Password and keep it private; do not put it in project code or commit it.

1. In `C:\xampp\sendmail\sendmail.ini`, configure Gmail SMTP:

   ```ini
   smtp_server=smtp.gmail.com
   smtp_port=587
   smtp_ssl=auto
   auth_username=denvermanato0@gmail.com
   auth_password=your-16-character-app-password
   force_sender=denvermanato0@gmail.com
   ```

2. In the active XAMPP `php.ini`, enable Sendmail:

   ```ini
   sendmail_path="\"C:\xampp\sendmail\sendmail.exe\" -t"
   ```

3. Add the sender and app URL to Apache's `httpd.conf`:

   ```apache
   SetEnv NVP_MAIL_FROM denvermanato0@gmail.com
   SetEnv NVP_APP_URL http://localhost/nvp_clinic
   ```

   For a deployed site, set `NVP_APP_URL` to its public HTTPS base URL. For local testing, the verification email uses the local app address and folder used when the registration was submitted. Emails already sent keep their original link; resend the verification email after correcting `NVP_APP_URL`.

4. Restart Apache and test with a registration using an email address you can access. Check `C:\xampp\sendmail\error.log` if delivery fails.

Open a local verification email on the same computer that is running XAMPP, with Apache still running. A `localhost` link is only reachable on that computer; it will not open the development site from a phone or another computer. To test from another device on the same network, configure `NVP_APP_URL` with the XAMPP computer's local network address and make sure Apache is reachable on that network.

## Admin dashboard modules

After creating the `nvp_clinic` database, apply the clinic records and dashboard-module schema once:

```powershell
Get-Content -Raw api\admin_modules.sql | & 'C:\xampp\mysql\bin\mysql.exe' -u root nvp_clinic
```

This adds pet, appointment, reservation, veterinarian and staff profiles, veterinarian unavailability, the daily patient check-in queue, service proposals, itemized payments, structured clinical consultations, diagnoses, treatments, vaccination and prescription records, medical certificates, follow-ups, notifications, role permissions, and clinic settings. It also enables client account activation and veterinarian access requests. Client workflows add pet profile details, appointment reason and condition fields, reservation price snapshots, appointment reschedule requests, payment references, and per-client notification read state. Re-running the migration is safe and preserves existing records.

Admin dashboard modules load their records from these tables. Admins can manage accounts, appointments, reservations, clinic settings, staff, and announcements. New services and service price changes go through an Admin review proposal. The Admin dashboard includes access approvals, staff profiles and recent audited activity, operational monitoring, income reports, audit logs, and system settings. Staff can record payments; Veterinarians enter clinical records, while Admins and Staff have read-only clinical monitoring.

The Staff dashboard includes pet-owner and pet records, appointments and reservations, today's patient check-in queue, veterinarian schedules, read-only clinical records, payment history and receipt printing, client notifications, operational reports, and the staff member's own profile. Staff can review Client reschedule requests and add payment reference numbers. Veterinarians can see and update only their assigned patient records and check-in queue; clinical decisions remain veterinarian-only. The Client portal supports pet profiles and opaque pet QR codes, appointment requests and cancellations, reschedule requests, service reservations, owner-scoped clinical history, vaccination and prescription records, payment receipts, notifications, and profile/password updates. Appointment booking includes a rules-based preliminary symptom screener: RED warning signs show emergency guidance and cannot be booked as routine visits; YELLOW cases are marked urgent; GREEN cases proceed through regular booking. This screening is not an AI diagnosis and does not replace veterinary advice. Veterinarians can review triage results and scan a pet QR code for an assigned patient; unsupported camera scanning has a manual-code fallback. Clients can view only their own pets' consultations, diagnoses, treatments, vaccinations, prescriptions, certificates, and follow-ups. Appointment creation and reschedule approval use a shared scheduler lock and reject overlapping or out-of-hours slots. Only Admins can record veterinarian unavailable periods.

Appointment and vaccination reminders are generated as in-app notifications when a Client opens Notifications. They are not delivered by background jobs, SMS, Messenger, or push notification. Integrating an external delivery channel requires choosing and configuring a provider. Pet QR images use a QRCode.js CDN script, so QR rendering requires internet access; the encoded value is only an opaque pet token.

Apply the migration before using the updated registration workflow. Email delivery will remain unavailable until Sendmail is configured.
