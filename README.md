# Clinic Booking & CRM API

[![tests](https://github.com/Teon54/clinic-booking-api/actions/workflows/tests.yml/badge.svg)](https://github.com/Teon54/clinic-booking-api/actions/workflows/tests.yml)

> **فارسی:** یک API رزرو آنلاین نوبت و مدیریت ارتباط با بیمار (CRM) برای کلینیک‌های دندان‌پزشکی و زیبایی، ساخته‌شده با Laravel. شامل احراز هویت با Sanctum، دسترسی نقش‌محور (مدیر، پزشک، پذیرش، بیمار)، محاسبه اسلات‌های خالی بر اساس برنامه کاری پزشک با کش Redis، جلوگیری از رزرو هم‌زمان یک نوبت، پرداخت آنلاین (درایور آزمایشی با ساختار آماده زرین‌پال)، یادآوری نوبت با صف (Queue) و گزارش‌های مدیریتی است.

A production-style REST API for dental & beauty clinics: online appointment
booking plus a lightweight patient CRM. Built with Laravel 13, Sanctum token
auth, Redis-backed availability caching, queued notifications and a
gateway-agnostic payment layer.

## Features

- **Auth & roles** — Sanctum bearer tokens; `admin`, `doctor`, `receptionist`,
  `patient` enforced by middleware + policies. Patients only ever see their
  own appointments; CRM endpoints are staff-only.
- **Doctors & services** — specialties, service catalogue with duration and
  price (integer Toman, no float money), doctor↔service mapping.
- **Schedules** — weekly working hours per doctor plus date exceptions
  (days off / custom hours).
- **Availability** — free slots computed from working windows minus booked
  appointments, cached for 5 minutes with version keys that are bumped on
  every booking/cancellation and on weekly-schedule replacement (the service
  duration is part of the cache key too), so stale slots are never served.
  Works with the Redis cache store in Docker and falls back to any Laravel
  cache driver locally.
- **Booking integrity** — double-booking is prevented in three layers: a
  transaction locking the doctor row, an overlap check inside it, and a unique
  `active_slot_key` index as the final guard. Cancelled slots become bookable
  again.
- **Appointment lifecycle** — `pending → confirmed → completed / cancelled /
  no_show` with explicit valid-transition checks; patients may only cancel,
  and never after the appointment has started.
- **CRM** — patient directory with search, per-patient history, clinical
  visit notes (doctors write, staff read), and an admin stats endpoint
  (appointments per day/status, paid revenue).
- **Payments** — one payment record per appointment behind a
  `PaymentGateway` interface shaped after ZarinPal's request/verify flow.
  Ships with a **fake driver** for local/demo use; swapping in a real driver
  is a one-line binding change in `AppServiceProvider`.
- **Notifications** — queued booking-confirmation notification and a reminder
  job dispatched 24h before the appointment (re-checks status at run time,
  so cancelled appointments get no reminder). Mail uses the `log` driver
  locally; add an SMS channel (e.g. Kavenegar) in production.
- **API quality** — Form Request validation, API Resources, consistent JSON
  error envelope, pagination, filtering/search on list endpoints, rate
  limiting on auth (10/min/IP) and booking (20/min/user).

## Tech stack

| Layer | Choice |
|---|---|
| Framework | Laravel 13 (PHP 8.3) |
| Auth | Laravel Sanctum (bearer tokens) |
| Database | MySQL 8.4 (Docker) / SQLite (local & tests) |
| Cache & queue | Redis 7 (Docker) / database driver (local) |
| Containers | Docker Compose: nginx + PHP-FPM + queue worker + MySQL + Redis |
| Tests | PHPUnit feature + unit tests (27 tests) |

## Architecture

```
app/
  Enums/            Role, AppointmentStatus (transition map), PaymentStatus
  Http/
    Controllers/Api Thin controllers, one per resource
    Requests/       Form Request validation
    Resources/      API response shaping
    Middleware/     EnsureRole
  Policies/         AppointmentPolicy
  Services/
    AvailabilityService   Slot computation + versioned caching
    BookingService        Transactional booking + status transitions
    Payments/             PaymentGateway interface + FakePaymentGateway
  Jobs/             SendAppointmentReminder (delayed, queued)
  Notifications/    AppointmentBooked, AppointmentReminder (queued)
```

Business rules live in the service layer; controllers only validate input,
authorize, and shape responses.

## Getting started

### Local (SQLite, zero services)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve          # http://localhost:8000
php artisan queue:work     # optional: process notifications/reminders
```

### Docker (MySQL + Redis + queue worker)

```bash
export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
docker compose up --build
docker compose exec app php artisan db:seed
# API on http://localhost:8000
```

## Demo accounts (seeded, password: `password`)

| Role | Email |
|---|---|
| Admin | `admin@clinic.test` |
| Receptionist | `reception@clinic.test` |
| Doctor (Dentist) | `sara@clinic.test` |
| Doctor (Orthodontist) | `reza@clinic.test` |
| Doctor (Dermatologist) | `mina@clinic.test` |
| Patient | `patient@clinic.test` |

The seeder creates the "Setareh Dental & Beauty Clinic" demo: 6 services,
3 doctors working Sat–Thu 09:00–17:00, 4 patients and sample appointments
(some already paid through the fake gateway).

## API overview

Base path: `/api/v1`. Authenticated endpoints need
`Authorization: Bearer <token>`. Full reference with examples: [docs/api.md](docs/api.md).

| Method | Endpoint | Access | Description |
|---|---|---|---|
| POST | `/auth/register` | public | Register as patient, returns token |
| POST | `/auth/login` | public | Login, returns token |
| GET | `/auth/me` | auth | Current user |
| POST | `/auth/logout` | auth | Revoke current token |
| GET | `/doctors` | public | List doctors (`search`, `service_id`) |
| GET | `/doctors/{id}` | public | Doctor detail + schedule |
| POST | `/doctors` | admin | Create doctor |
| GET | `/services` | public | List active services (`search`) |
| POST/PUT/DELETE | `/services[/{id}]` | admin | Manage services (delete = deactivate) |
| GET | `/availability?doctor_id=&service_id=&date=Y-m-d` | public | Free slots |
| GET | `/doctors/{id}/schedule` | public | Weekly schedule + exceptions |
| PUT | `/doctors/{id}/schedule` | admin, receptionist | Replace weekly schedule |
| POST | `/doctors/{id}/schedule-exceptions` | admin, receptionist | Day off / custom hours |
| GET | `/appointments` | auth | Role-scoped list (`status`, `date`, `doctor_id`, `search`) |
| POST | `/appointments` | auth | Book a slot (staff may pass `patient_id`) |
| GET | `/appointments/{id}` | owner/staff | Appointment detail |
| PATCH | `/appointments/{id}/status` | owner/staff | Transition status |
| POST | `/appointments/{id}/payments` | owner/staff | Start payment, returns redirect URL |
| GET/POST | `/payments/{id}/verify` | gateway callback | Verify payment |
| GET | `/patients` | staff | CRM patient list (`search`) |
| GET | `/patients/{id}` | staff | Patient + recent appointments |
| GET/POST | `/patients/{id}/visit-notes` | staff / doctor+admin | Clinical notes |
| GET | `/admin/stats?from=&to=` | admin | Counts per day/status, paid revenue |

### Quick example

```bash
# Login as the demo patient
TOKEN=$(curl -s -X POST localhost:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"patient@clinic.test","password":"password"}' | jq -r .data.token)

# See free slots, then book one
curl "localhost:8000/api/v1/availability?doctor_id=3&service_id=1&date=$(date -d tomorrow +%F)"
curl -X POST localhost:8000/api/v1/appointments \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"doctor_id":3,"service_id":1,"starts_at":"2026-01-05T09:00:00+03:30"}'
```

## Testing

```bash
php artisan test
```

Feature tests cover auth & role authorization, availability computation
(including days off), double-booking and overlap rejection, slot re-booking
after cancellation, status-transition rules, patient data isolation, CRM
note permissions, and the full payment flow against the fake gateway.

## Honest limitations / production notes

- Payments ship with a **fake gateway driver** — no real money moves. The
  interface mirrors ZarinPal's authority/verify flow, so a real driver is a
  drop-in replacement.
- Notifications go through the **mail channel with the log driver** locally.
  For SMS reminders, add an SMS channel to the two notification classes.
- Availability slot steps equal the service duration (no buffer time between
  appointments yet).
- Demo credentials and secrets in `docker-compose.yml` are for local use only.

## Author

Sajjad Mohammadi (Teon) — Laravel backend developer.
