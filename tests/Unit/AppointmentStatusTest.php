<?php

namespace Tests\Unit;

use App\Enums\AppointmentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AppointmentStatusTest extends TestCase
{
    public function test_pending_can_be_confirmed_or_cancelled_only(): void
    {
        $this->assertTrue(AppointmentStatus::Pending->canTransitionTo(AppointmentStatus::Confirmed));
        $this->assertTrue(AppointmentStatus::Pending->canTransitionTo(AppointmentStatus::Cancelled));
        $this->assertFalse(AppointmentStatus::Pending->canTransitionTo(AppointmentStatus::Completed));
        $this->assertFalse(AppointmentStatus::Pending->canTransitionTo(AppointmentStatus::NoShow));
        $this->assertFalse(AppointmentStatus::Pending->canTransitionTo(AppointmentStatus::Pending));
    }

    public function test_confirmed_can_complete_cancel_or_no_show_only(): void
    {
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Completed));
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Cancelled));
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::NoShow));
        $this->assertFalse(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Pending));
        $this->assertFalse(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Confirmed));
    }

    #[DataProvider('terminalStatuses')]
    public function test_terminal_statuses_allow_no_transitions(AppointmentStatus $status): void
    {
        $this->assertSame([], $status->allowedTransitions());

        foreach (AppointmentStatus::cases() as $target) {
            $this->assertFalse($status->canTransitionTo($target));
        }
    }

    /** @return array<string, array{AppointmentStatus}> */
    public static function terminalStatuses(): array
    {
        return [
            'completed' => [AppointmentStatus::Completed],
            'cancelled' => [AppointmentStatus::Cancelled],
            'no_show' => [AppointmentStatus::NoShow],
        ];
    }

    public function test_only_active_statuses_occupy_the_slot(): void
    {
        $this->assertTrue(AppointmentStatus::Pending->occupiesSlot());
        $this->assertTrue(AppointmentStatus::Confirmed->occupiesSlot());
        $this->assertTrue(AppointmentStatus::Completed->occupiesSlot());
        $this->assertFalse(AppointmentStatus::Cancelled->occupiesSlot());
        $this->assertFalse(AppointmentStatus::NoShow->occupiesSlot());
    }
}
