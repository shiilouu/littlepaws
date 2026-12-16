# Little Paws Veterinary Clinic (v3, with API integration)

Web-based appointment reservation system for pet clinics, with API integration.
This version has the UI, all the functions of the modules, the MySQL database, the three external APIs
from SRS 7.2 (Google Sign-In, TheDogAPI/TheCatAPI, EmailJS) and our own REST API from SRS 7.3.
It runs on localhost (XAMPP). The computer only needs internet for the external APIs.

| Part | Used here |
|---|---|
| Front end | HTML, CSS, JavaScript with Bootstrap 5.3 and jQuery 3 (in `assets/vendor`, works offline) |
| Back end | Plain PHP 8 pages, plus a REST API in `api/` (JSON, `/api/v1/...`) |
| Database | MySQL / MariaDB, 12 tables (`database/little_paws.sql`) |
| Login | Email and password (hashed with `password_hash()`), or Google Sign-In |
| External APIs | Google Sign-In, TheDogAPI and TheCatAPI, EmailJS (keys in `.env`) |
| API testing | Postman (`docs/LittlePaws.postman_collection.json`) |
| API documentation | OpenAPI / Swagger (`docs/openapi.yaml`, view at `docs/swagger.html`) |

---

## How to run it on XAMPP

1. Install XAMPP with PHP 8.1 or newer. Start **Apache** and **MySQL**.
2. Copy the `littlepaws` folder into `C:\xampp\htdocs\` (Mac: `/Applications/XAMPP/htdocs/`).
3. Open **http://localhost/phpmyadmin**, click **Import**, choose `database/little_paws.sql`, then click **Go**.
4. Open **http://localhost/littlepaws/**

If your MySQL has a password, change it in `includes/config.php`.

**Mac only:** XAMPP needs permission to save pet photos. Open Terminal and run
`chmod 777 /Applications/XAMPP/xamppfiles/htdocs/<your folder>/uploads/pets`

### Sample accounts (password is case-sensitive)

| Role | Email | Password | Pets |
|---|---|---|---|
| Admin / Vet | littlepawsclinicph@gmail.com | Admin123! | |
| Owner: Shelo Resaba | resabashelo@gmail.com | Owner123! | Tofu, Maya, Lia, Summer (cats) |
| Owner: Abbygael Almadin | almadinabby@gmail.com | Owner123! | Toby, Lyca, Kuku (dogs) |
| Owner: Chico-Sai Bas | baschicosci@gmail.com | Owner123! | Nigs (cat) |
| Owner: Kaye Mallonga | krystalkayem@gmail.com | Owner123! | Jefferson (dog) |

Sample appointments use dates relative to the day you import the SQL, so "today" and "tomorrow" always have data.
Import the SQL again any time to reset everything.

---

## Modules and pages

| Module | Page | FR |
|---|---|---|
| Register and log in | `login.php`, `logout.php` | FR-01, FR-02 |
| Owner dashboard (my appointments with status) | `owner/dashboard.php` | FR-18 |
| My pets (add, edit, delete, breed, photo) | `owner/pets.php` | FR-03, FR-04 |
| Book appointment (only free slots shown) | `owner/book.php` | FR-05, FR-06 |
| Appointment details (reschedule, cancel) | `owner/appointment.php` | FR-07 |
| Pet records (visit history, vaccines) | `owner/records.php` | FR-17 |
| Admin dashboard | `admin/dashboard.php` | FR-21 |
| Appointments (confirm, cancel, mark Completed) | `admin/appointments.php` | FR-08, FR-19 |
| Visit record with medicines given, vaccination tracker | `admin/visit.php` | FR-09, FR-10, FR-13 |
| Pets and vaccines | `admin/pets.php` | FR-10, FR-17 |
| Inventory and pharmacy (add, edit, delete, add stock, red items) | `admin/inventory.php` | FR-11, FR-12 |
| Manage vets (add, edit, deactivate, email) | `admin/vets.php` | FR-20 |
| Vet schedule: pets under each vet, days off, owners to inform | `admin/vet.php` | FR-20 |

| Reminders and emails: Send Reminder buttons, email log, retry pending | `admin/reminders.php` | FR-14, FR-15, FR-16 |
| REST API (all endpoints in SRS 7.3) | `api/` | All |

---

## Folder structure

```
little-paws/
├── index.php, login.php, logout.php
├── owner/            Pet owner pages
├── admin/            Admin / vet pages
├── api/              REST API: index.php (router) and routes/ (one file per module)
├── docs/             openapi.yaml (Swagger API docs), swagger.html, Postman collection
├── includes/
│   ├── config.php    Database settings
│   ├── env.php       Reads the API keys from .env
│   ├── init.php      Database connection, login session, helpers (loaded by every page)
│   ├── services.php  External APIs: Google Sign-In, TheDogAPI/TheCatAPI, EmailJS
│   ├── clinic.php    Booking, status, visit and stock rules shared by the pages and the REST API
│   ├── header.php    Top of every page (menu)
│   ├── footer.php    Bottom of every page (scripts, messages)
│   └── records.php   Visit history and vaccine views shared by owner and admin pages
├── assets/           CSS (Little Paws theme), jQuery helpers, images, Bootstrap and jQuery
├── uploads/pets/     Uploaded pet photos (only the file path is saved in the database)
├── database/         little_paws.sql (fresh install) and update_to_v3.sql (keeps your data)
└── .env.example      Copy to .env and fill in the API keys (.env is not uploaded to GitHub)
```

## Update v2 (cancel reason, rebooking, vet days off)

- Cancelling needs a reason (owner or admin). The owner sees who cancelled and why, on the dashboard, the appointment and the pet's records.
- Owners can **Book again** from a cancelled appointment; the pet, vet, type and reason are filled in.
- The cancel dialog offers **Reschedule instead** to owners.
- Vets have an email, copied (CC) on the appointment emails sent through EmailJS.
- Each vet has a schedule page: appointments in a date range, every pet under that vet, and **days off**.
  Days off block booking; the affected appointments can be cancelled with a reason, and the owners' emails are listed to inform them.

**Already have a database?** Run `database/update_to_v3.sql` once in phpMyAdmin (SQL tab). It adds v2 and v3 and keeps your data.

## Rules built in

- Fixed slots: 9, 10, 11 AM and 1, 2, 3, 4 PM. One appointment per vet per slot; booked slots are hidden.
- New bookings are Pending. A rescheduled appointment goes back to Pending.
- Owners can cancel their own Pending or Confirmed appointments. Admin confirms Pending, cancels Pending or Confirmed, and marks Confirmed as Completed.
- Saving a visit record deducts the medicines from stock. Stock never goes below zero.
- Inventory items are red when stock is at or below the low-stock level, or when they expire within 30 days.
- Owners only see their own pets, appointments and records. Owners cannot open admin pages.
- Every query uses prepared statements, every printed value is escaped, and every form has a CSRF token.


---

## Update v3: API integration (SRS 7.2 and 7.3)

**Already have a database (basic or v2)?** Run `database/update_to_v3.sql` once in phpMyAdmin (SQL tab). It keeps your data and skips anything already there.
It adds `users.google_id` and 4 tables: `stock_movements`, `breed_cache`, `email_logs`, `api_tokens`.

### Step 1: make the .env file

Copy `.env.example` to a new file named `.env` in the same folder, then fill in the keys below.
**Never upload `.env` to GitHub** (it is already in `.gitignore`). Each groupmate makes their own `.env`.
A key left empty only turns that feature off; the rest of the system still works.

### Step 2: get the free keys

**Google Sign-In** (`GOOGLE_CLIENT_ID`)
1. Go to console.cloud.google.com and create a project.
2. APIs & Services > OAuth consent screen: choose External, fill in the app name and your email.
   While the app is in Testing, add each groupmate's Gmail under **Test users**.
3. APIs & Services > Credentials > Create credentials > OAuth client ID > **Web application**.
4. Under **Authorized JavaScript origins**, add `http://localhost` (add `http://localhost:8080` too if your XAMPP uses port 8080).
5. Copy the Client ID into `.env`.
6. Open the site as `http://localhost/...` (not `127.0.0.1`), or Google will refuse the button.

**TheDogAPI and TheCatAPI** (`THEDOGAPI_KEY`, `THECATAPI_KEY`)
Sign up for the free plan at thedogapi.com and thecatapi.com; the key arrives by email.
Breed lists are saved in `breed_cache` for 7 days, so the free limit is not reached. If the API is down,
the saved list is used, and owners can still type the breed. Aspin and Puspin are always in the list.

**EmailJS** (`EMAILJS_...`)
1. Sign up at emailjs.com. **Email Services** > Add New Service > Gmail. Copy the **Service ID**.
2. **Email Templates** > Create 2 templates (the free plan allows 2): one for appointment updates, one for reminders.
   Set up both the same way:
   - To Email: `{{to_email}}`
   - CC: `{{cc_email}}` (the vet's email)
   - Subject: `{{subject}}`
   - Content:
     ```
     Hi {{to_name}},

     {{message}}

     Pet: {{pet_name}}
     Vet: {{vet}}
     Date: {{date}} {{time}}

     Little Paws Veterinary Clinic
     {{app_url}}
     ```
   Copy each **Template ID**.
3. **Account** > API keys: copy the **Public key** and **Private key**.
4. **Account** > Security: turn on **"Allow EmailJS API for non-browser applications"**.
   Without this, EmailJS refuses every email sent from PHP.

### What uses each API

| API | Where | FR |
|---|---|---|
| Google Sign-In | "Continue with Google" on the login page; `POST /api/v1/auth/google` | FR-01, FR-02 |
| TheDogAPI / TheCatAPI | Add Pet form: breed list, temperament, sample photo (can be used as the pet's photo) | FR-03, FR-04 |
| EmailJS | Email when an appointment is booked, confirmed, rescheduled or cancelled, with the vet in CC | FR-14 |
| EmailJS | Admin > Reminders: Send Reminder for tomorrow's appointments and for vaccines due in 7 days | FR-15, FR-16 |

If EmailJS fails or takes more than 10 seconds, the booking still goes through and the email is saved as **pending**.
The admin sees it on the dashboard and can click **Retry pending** on the Reminders page (up to 3 tries).
Reminders already sent are skipped, so clicking Send Reminder twice does not email owners twice.

### REST API (SRS 7.3)

Base address on XAMPP: `http://localhost/<your folder>/api/v1`

**API documentation (OpenAPI / Swagger):** open `http://localhost/littlepaws/docs/swagger.html`,
or paste `docs/openapi.yaml` into editor.swagger.io. It lists all 30 endpoints with their FR, roles,
request bodies and answers. Click **Authorize** and paste a token from Log in to use **Try it out**.

1. Open Postman > Import > `docs/LittlePaws.postman_collection.json`.
2. Set the `base_url` variable to your folder, for example `http://localhost/littlepaws/api/v1`.
3. Run **Log in (owner)** and **Log in (admin)** first. They save the tokens for the other requests.

Every endpoint returns JSON. Errors use one format: `{"error": {"status": 409, "message": "..."}}`
with 400 (invalid input), 401 (not logged in), 403 (not allowed), 404 (not found), 409 (slot taken) or 500.
Login tokens last 7 days; only a hash of each token is saved in `api_tokens`.

### If something does not work

| Problem | Fix |
|---|---|
| API addresses give "Not Found" | Apache needs `mod_rewrite` and `AllowOverride All` (on by default in XAMPP). As a workaround, use `/api/index.php/v1/...` |
| Emails stay pending with an SSL error | Download `cacert.pem` from curl.se/docs/caextract.html, then in `php.ini` set `curl.cainfo` and `openssl.cafile` to its full path. Restart Apache. |
| "EmailJS answered 403" | Turn on "Allow EmailJS API for non-browser applications" (Step 2 above) |
| Google button does not show | `GOOGLE_CLIENT_ID` is empty, or the site is not opened through `http://localhost` |
| Breed list is short | No internet or no API key: the saved list is used until the API answers again |
