<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Schedule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

/** Tâches récurrentes du transport `scheduler_default`. */
final class ScheduleTest extends TestCase
{
    /** @return list<RecurringMessage> */
    private function messages(): array
    {
        return array_values((new Schedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages());
    }

    public function testLesDeuxTachesPlanifieesSontDeclarees(): void
    {
        self::assertCount(2, $this->messages());
    }

    public function testLesCommandesPlanifieesSontCellesAttendues(): void
    {
        $commandes = [];
        foreach ($this->messages() as $recurrent) {
            $messages = $recurrent->getProvider()->getMessages(new MessageContext('default', $recurrent->getId(), $recurrent->getTrigger(), new \DateTimeImmutable()));
            foreach ($messages as $message) {
                self::assertInstanceOf(RunCommandMessage::class, $message);
                $commandes[] = $message->input;
            }
        }

        self::assertContains('app:orders:expire --older-than=24', $commandes);
        self::assertContains('app:messenger:purge-failed --older-than=30', $commandes);
    }
}
