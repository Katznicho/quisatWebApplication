<?php

namespace Tests\Unit;

use App\Services\EmailDeliverability;
use Tests\TestCase;

class EmailDeliverabilityTest extends TestCase
{
    public function test_rejects_probe_example_dot_com_inboxes(): void
    {
        $mail = new EmailDeliverability;

        $this->assertNotNull($mail->rejectionReason('qa-admin-i40792@example.com'));
        $this->assertNotNull($mail->rejectionReason('qa-up5-admin-i41006@example.com'));
        $this->assertNotNull($mail->rejectionReason('qa-parent-i40792@example.com'));
        $this->assertNotNull($mail->rejectionReason('qa-admin-i40792@gmail.com'));
        $this->assertNotNull($mail->rejectionReason('qa.admin.i41060@gmail.com'));
        $this->assertNotNull($mail->rejectionReason('tehyme1790@fivermail.com'));
        $this->assertNotNull($mail->rejectionReason('zakabe3916@vomoto.com'));
        $this->assertNotNull($mail->rejectionReason('adm41060x@inboxes.com'));
        $this->assertNotNull($mail->rejectionReason('probe@euploading.com'));
        $this->assertNotNull($mail->rejectionReason('probe@yopmail.com'));
    }

    public function test_allows_ordinary_school_inboxes(): void
    {
        config(['signup.verify_mx' => false]);

        $this->assertNull((new EmailDeliverability)->rejectionReason('nakiwalamoureen@gmail.com'));
        $this->assertNull((new EmailDeliverability)->rejectionReason('admin@quisat.com'));
    }
}
