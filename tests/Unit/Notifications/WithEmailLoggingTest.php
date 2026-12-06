<?php

namespace Tests\Unit\Notifications;

use App\Notifications\Concerns\WithEmailLogging;
use Illuminate\Notifications\Messages\MailMessage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WithEmailLoggingTest extends TestCase
{
    #[Test]
    public function metadados_preservam_ids_suportados_e_destinatarios_sem_id(): void
    {
        $notification = new class
        {
            /** @use WithEmailLogging<object> */
            use WithEmailLogging;

            protected function toMailMessage($notifiable): MailMessage
            {
                return (new MailMessage)->line('Mensagem de teste.');
            }
        };

        $notification->toMail((object) ['id' => 123]);
        $this->assertSame('123', $notification->emailNotifiableId);

        $notification->toMail((object) []);
        $this->assertNull($notification->emailNotifiableId);

        $notification->toMail((object) ['id' => null]);
        $this->assertSame('', $notification->emailNotifiableId);
    }
}
