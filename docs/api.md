# API reference

Base URL: `/api/v1` · Content type: `application/json`
Authenticated requests: `Authorization: Bearer <token>` (Sanctum).
Errors: `{ "message": "...", "errors": { "field": ["..."] } }` with the
matching HTTP status (401/403/404/422/429).

## Auth

### POST /auth/register
```json
{ "name": "Ali Patient", "email": "ali@example.test", "phone": "09121111111",
  "password": "secret-password", "password_confirmation": "secret-password" }
```
`201` → `{ data: { user, token } }`. New accounts are always patients.

### POST /auth/login
`{ "email": "...", "password": "..." }` → `{ data: { user, token } }`.
Wrong credentials → `422`.

### GET /auth/me · POST /auth/logout
Current user (with doctor profile/services when relevant); logout revokes
the token used for the request.

## Catalogue (public)

- `GET /doctors?search=&service_id=&per_page=` — paginated doctors with
  profile + services.
- `GET /doctors/{id}` — doctor with profile, services, weekly schedule.
- `GET /services?search=` — active services (admins also see inactive ones).
- `GET /doctors/{id}/schedule` — `{ working_schedules, exceptions }`.
  Weekday is ISO-8601: 1 = Monday … 7 = Sunday.

## Availability

`GET /availability?doctor_id=3&service_id=1&date=2026-01-05`

```json
{ "data": { "doctor_id": 3, "service_id": 1, "date": "2026-01-05",
  "slots": [ { "starts_at": "2026-01-05T09:00:00+03:30",
               "ends_at":   "2026-01-05T09:30:00+03:30" } ] } }
```

Slots exclude past times, booked/overlapping appointments and days off.

## Appointments

### POST /appointments
```json
{ "doctor_id": 3, "service_id": 1, "starts_at": "2026-01-05T09:00:00+03:30",
  "notes": "First visit" }
```
Patients book for themselves. Staff may add `"patient_id": 7` to book on
behalf of a patient. `201` with the appointment (`status: "pending"`,
`price_snapshot` frozen from the service). Taken/overlapping slot, time
outside working hours, or a service the doctor does not offer → `422`.

### GET /appointments
Role-scoped: patients see their own, doctors theirs, admin/receptionist all.
Filters: `status`, `date` (Y-m-d), `doctor_id`, `patient_id`, `search`
(patient name). Paginated (`per_page` up to 100).

### PATCH /appointments/{id}/status
`{ "status": "confirmed" }`. Valid transitions:
`pending → confirmed|cancelled`, `confirmed → completed|cancelled|no_show`.
Patients may only cancel, and not after the start time. Invalid → `422`.

## Payments

### POST /appointments/{id}/payments
Creates a pending payment for the appointment amount and returns
`{ data: { payment, redirect_url } }`. Already-paid appointment → `422`.

### GET|POST /payments/{id}/verify?authority=...&status=ok
Gateway callback (no auth). With the bundled **fake driver**, `status=ok`
marks the payment `paid` with a reference id; `status=failed` marks it
`failed`. Verifying an already-paid payment is idempotent.

## CRM (staff only)

- `GET /patients?search=` — patients with appointment counts.
- `GET /patients/{id}` — patient + 20 most recent appointments.
- `GET /patients/{id}/visit-notes` — clinical notes, newest first.
- `POST /patients/{id}/visit-notes` — doctors/admin only.
  `{ "title": "...", "body": "...", "appointment_id": 12 }`

## Administration

- `POST /doctors` (admin) — `{ name, email, password, specialty, bio?,
  service_ids? }`.
- `POST /services`, `PUT /services/{id}`, `DELETE /services/{id}` (admin;
  delete deactivates).
- `PUT /doctors/{id}/schedule` (admin/receptionist) — replaces the weekly
  schedule: `{ "schedules": [ { "weekday": 6, "start_time": "09:00",
  "end_time": "17:00" } ] }`.
- `POST /doctors/{id}/schedule-exceptions` — `{ "date": "2026-01-06",
  "is_day_off": true, "reason": "Leave" }` or custom hours with
  `is_day_off: false, start_time, end_time`.
- `GET /admin/stats?from=2026-01-01&to=2026-01-31` — totals, counts by
  status, appointments per day, paid revenue (Toman).
