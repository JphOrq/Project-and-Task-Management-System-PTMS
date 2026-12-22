<?php

use App\Libraries\Deadline;
use PHPUnit\Framework\TestCase;

final class DeadlineTest extends TestCase
{
    public function testOnlyOpenWorkPastItsOwnDeadlineIsLockedForMembers(): void
    {
        $today = Deadline::today();
        $past = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
        $future = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
        $labels = ['planned' => 'Planned', 'active' => 'In progress', 'todo' => 'To do', 'in_progress' => 'In progress'];

        foreach ($labels as $status => $label) {
            $item = ['status' => $status, 'due_date' => $past];
            self::assertSame($label . ' → Overdue', Deadline::label($item));
            self::assertTrue(Deadline::locked($item, ['role' => 'member']));
            self::assertFalse(Deadline::locked($item, ['role' => 'admin']));
            foreach ([$today, $future, null] as $date) {
                $item['due_date'] = $date;
                self::assertSame($label, Deadline::label($item));
                self::assertFalse(Deadline::locked($item, ['role' => 'member']));
            }
        }
    }

    public function testClosedWorkKeepsItsStatusAfterTheDueDate(): void
    {
        foreach (['completed' => 'Completed', 'archived' => 'Archived', 'done' => 'Done', 'closed' => 'Closed'] as $status => $label) {
            $item = ['status' => $status, 'due_date' => '2001-01-01'];
            self::assertFalse(Deadline::isOverdue($item));
            self::assertSame($label, Deadline::label($item));
        }
    }
}
