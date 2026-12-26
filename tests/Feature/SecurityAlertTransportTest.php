<?php

namespace Tests\Feature;

use App\Services\SecurityAlertTransport;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityAlertTransportTest extends TestCase
{
    public function test_dedicated_mailer_constructs_only_single_recipient_safe_message_in_memory(): void
    {
        config(['mail.mailers.security-alerts'=>['transport'=>'array'],
            'security-alerts.from_address'=>'alerts@example.test',
            'security-alerts.smtp_host'=>'synthetic.invalid',
            'security-alerts.smtp_username'=>'synthetic',
            'security-alerts.smtp_password'=>'synthetic',
            'google.workspace_domains'=>['example.test']]);
        $transport = app(SecurityAlertTransport::class);
        $this->assertTrue($transport->ready());
        $transport->deliver('recipient@example.test','Sistem ABM: Peristiwa','Synthetic notice','abm-synthetic@abm.invalid');
        $messages = Mail::mailer('security-alerts')->getSymfonyTransport()->messages();
        $this->assertCount(1,$messages);
        $mail = $messages->sole()->getOriginalMessage();
        $this->assertSame('recipient@example.test',$mail->getTo()[0]->getAddress());
        $this->assertCount(1,$mail->getTo());
        $this->assertSame([],$mail->getCc());
        $this->assertSame([],$mail->getBcc());
        $this->assertSame('alerts@example.test',$mail->getFrom()[0]->getAddress());
        $this->assertSame('Synthetic notice',$mail->getTextBody());
        $this->assertSame('abm-synthetic@abm.invalid',$mail->getHeaders()->get('Message-ID')->getId());
        config(['security-alerts.from_address'=>'alerts@external.invalid']);
        $this->assertFalse($transport->ready());
    }
}
