<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStatsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $from = CarbonImmutable::parse($request->query('from', now()->subDays(30)->toDateString()))->startOfDay();
        $to = CarbonImmutable::parse($request->query('to', now()->toDateString()))->endOfDay();

        $byStatus = Appointment::query()
            ->whereBetween('starts_at', [$from, $to])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $perDay = Appointment::query()
            ->whereBetween('starts_at', [$from, $to])
            ->selectRaw('DATE(starts_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => ['date' => $row->day, 'total' => (int) $row->total]);

        return response()->json(['data' => [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'appointments_total' => (int) $byStatus->sum(),
            'appointments_by_status' => collect(AppointmentStatus::cases())
                ->mapWithKeys(fn ($s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)]),
            'appointments_per_day' => $perDay,
            'revenue_paid' => (int) Payment::query()
                ->where('status', PaymentStatus::Paid)
                ->whereBetween('paid_at', [$from, $to])
                ->sum('amount'),
        ]]);
    }
}
