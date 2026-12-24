<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo data for "Setareh Dental & Beauty Clinic".
     * Every demo account uses the password: password
     */
    public function run(): void
    {
        $password = Hash::make('password');

        User::updateOrCreate(
            ['email' => 'admin@clinic.test'],
            ['name' => 'Clinic Admin', 'password' => $password, 'role' => Role::Admin, 'phone' => '09120000001']
        );
        User::updateOrCreate(
            ['email' => 'reception@clinic.test'],
            ['name' => 'Sara Reception', 'password' => $password, 'role' => Role::Receptionist, 'phone' => '09120000002']
        );

        $services = collect([
            ['name' => 'Dental Cleaning', 'duration_minutes' => 30, 'price' => 900_000, 'description' => 'Scaling, polishing and oral check-up.'],
            ['name' => 'Root Canal Treatment', 'duration_minutes' => 60, 'price' => 4_500_000, 'description' => 'Single-visit endodontic treatment.'],
            ['name' => 'Teeth Whitening', 'duration_minutes' => 45, 'price' => 3_200_000, 'description' => 'In-office laser whitening.'],
            ['name' => 'Laser Hair Removal', 'duration_minutes' => 30, 'price' => 1_500_000, 'description' => 'Diode laser session, one area.'],
            ['name' => 'Botox Injection', 'duration_minutes' => 30, 'price' => 5_000_000, 'description' => 'Forehead and frown lines.'],
            ['name' => 'Skin Facial', 'duration_minutes' => 60, 'price' => 1_800_000, 'description' => 'Deep cleansing and hydration facial.'],
        ])->map(fn (array $data) => Service::updateOrCreate(['name' => $data['name']], $data));

        $doctors = collect([
            ['name' => 'Dr. Sara Ahmadi', 'email' => 'sara@clinic.test', 'specialty' => 'Dentist', 'service_indexes' => [0, 1, 2]],
            ['name' => 'Dr. Reza Karimi', 'email' => 'reza@clinic.test', 'specialty' => 'Orthodontist', 'service_indexes' => [0, 2]],
            ['name' => 'Dr. Mina Hosseini', 'email' => 'mina@clinic.test', 'specialty' => 'Dermatologist', 'service_indexes' => [3, 4, 5]],
        ])->map(function (array $data) use ($password, $services) {
            $doctor = User::updateOrCreate(
                ['email' => $data['email']],
                ['name' => $data['name'], 'password' => $password, 'role' => Role::Doctor]
            );
            $doctor->doctorProfile()->updateOrCreate([], [
                'specialty' => $data['specialty'],
                'bio' => "{$data['specialty']} at Setareh Dental & Beauty Clinic.",
                'is_active' => true,
            ]);
            $doctor->services()->sync($services->only($data['service_indexes'])->pluck('id'));

            // Sat–Thu (ISO 6,7,1..4) 09:00–17:00, Friday off — typical Iranian clinic week.
            $doctor->workingSchedules()->delete();
            foreach ([6, 7, 1, 2, 3, 4] as $weekday) {
                $doctor->workingSchedules()->create([
                    'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '17:00',
                ]);
            }

            return $doctor;
        });

        $patients = collect([
            ['name' => 'Ali Patient', 'email' => 'patient@clinic.test', 'phone' => '09121111111'],
            ['name' => 'Maryam Rahimi', 'email' => 'maryam@example.test', 'phone' => '09122222222'],
            ['name' => 'Hossein Nazeri', 'email' => 'hossein@example.test', 'phone' => '09123333333'],
            ['name' => 'Fatemeh Moradi', 'email' => 'fatemeh@example.test', 'phone' => '09124444444'],
        ])->map(fn (array $data) => User::updateOrCreate(
            ['email' => $data['email']],
            [...$data, 'password' => $password, 'role' => Role::Patient]
        ));

        if (Appointment::count() === 0) {
            $tomorrow = CarbonImmutable::tomorrow();
            // Skip Friday so demo appointments land inside working hours.
            while ($tomorrow->dayOfWeekIso === 5) {
                $tomorrow = $tomorrow->addDay();
            }

            $samples = [
                [$patients[0], $doctors[0], $services[0], 9, AppointmentStatus::Confirmed, true],
                [$patients[1], $doctors[0], $services[1], 10, AppointmentStatus::Pending, false],
                [$patients[2], $doctors[2], $services[3], 11, AppointmentStatus::Confirmed, true],
                [$patients[3], $doctors[1], $services[2], 12, AppointmentStatus::Pending, false],
            ];

            foreach ($samples as [$patient, $doctor, $service, $hour, $status, $paid]) {
                $startsAt = $tomorrow->setTime($hour, 0);
                $appointment = Appointment::create([
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'service_id' => $service->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->addMinutes($service->duration_minutes),
                    'status' => $status,
                    'price_snapshot' => $service->price,
                    'active_slot_key' => Appointment::slotKey($doctor->id, $startsAt),
                ]);

                if ($paid) {
                    $appointment->payments()->create([
                        'amount' => $service->price,
                        'status' => PaymentStatus::Paid,
                        'gateway' => 'fake',
                        'authority' => 'SEED-'.$appointment->id,
                        'ref_id' => 'SEEDREF-'.$appointment->id,
                        'paid_at' => now(),
                    ]);
                }
            }

            $patients[0]->visitNotes()->create([
                'doctor_id' => $doctors[0]->id,
                'title' => 'Initial check-up',
                'body' => 'Mild tartar build-up; cleaning booked. No cavities found.',
            ]);
        }
    }
}
