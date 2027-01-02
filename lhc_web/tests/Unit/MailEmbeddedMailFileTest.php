<?php

namespace Tests\Unit;

/**
 * Mail files (`mailconv/inlinedownload`) are embedded by an id from the mail content, so operator has to have access
 * to the conversation of the file and a permission to include images.
 */
class MailEmbeddedMailFileTest extends LegacyTestCase
{
    private const USER_ID = 2000000101;
    private const OWN = 2000000111;
    private const FOREIGN = 2000000112;

    private $globals = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Records are never saved, only put in the `fetch` cache
        $this->setGlobal('lhCacheUserDepartaments_' . self::USER_ID . '_0', [self::OWN]);

        foreach ([self::OWN, self::FOREIGN] as $id) {
            $conversation = new \erLhcoreClassModelMailconvConversation();
            $conversation->id = $id;
            $conversation->dep_id = $id;
            $conversation->user_id = 0;
            $conversation->status = \erLhcoreClassModelMailconvConversation::STATUS_ACTIVE;
            $this->setGlobal('erLhcoreClassModelMailconvConversation' . $id, $conversation);

            $message = new \erLhcoreClassModelMailconvMessage();
            $message->id = $id;
            $message->conversation_id = $id;
            $this->setGlobal('erLhcoreClassModelMailconvMessage' . $id, $message);

            $file = new \erLhcoreClassModelMailconvFile();
            $file->id = $id;
            $file->message_id = $id;
            $file->name = $id . '.png';
            $file->file_path = 'var/';
            $file->file_name = 'missing-campaign-image.png';
            $this->setGlobal('erLhcoreClassModelMailconvFile' . $id, $file);
        }

        $this->loginOperator();
    }

    protected function tearDown(): void
    {
        foreach ($this->globals as $key => $value) {
            if ($value === null) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }

        \Mockery::close();
        parent::tearDown();
    }

    private function setGlobal($key, $value): void
    {
        if (!array_key_exists($key, $this->globals)) {
            $this->globals[$key] = $GLOBALS[$key] ?? null;
        }
        $GLOBALS[$key] = $value;
    }

    private function loginOperator($logged = true, array $permissions = ['include_images']): void
    {
        $user = $this->createMockUser(self::USER_ID, ['all_departments' => 0, 'cache_version' => 0]);
        $user->cache_version = 0;
        $user->shouldReceive('isLogged')->andReturn($logged);
        $user->shouldReceive('hasAccessTo')->andReturnUsing(fn($module, $function) => $module === 'lhmailconv' && in_array($function, $permissions, true));
        $this->setGlobal('LhUserInstance', $user);
    }

    private function embedded($fileId, array $params = []): bool
    {
        $mail = new class {
            public $files = [];
            public function AddEmbeddedImage($path, $cid, $name) { $this->files[] = $name; }
            public function AddAttachment($path, $name) { $this->files[] = $name; }
        };

        // Same file is repeated, because the second one goes through a different branch
        $image = '<img src="' . \erLhcoreClassDesign::baseurl('mailconv/inlinedownload') . '/' . $fileId . '/' . $fileId . '" />';
        $html = $image . $image;
        $content = \erLhcoreClassMailconvValidator::prepareMailContent($html, $mail, $params);

        $this->assertSame($mail->files === [], $content === $html);

        return $mail->files !== [];
    }

    public function test_operator_has_to_have_access_to_the_conversation()
    {
        $this->assertTrue($this->embedded(self::OWN));
        $this->assertFalse($this->embedded(self::FOREIGN), 'foreign department');

        $GLOBALS['erLhcoreClassModelMailconvFile' . self::OWN]->message_id = self::FOREIGN;
        $this->assertFalse($this->embedded(self::OWN), 'access is checked by the message, not by the URL');
    }

    public function test_permission_to_include_images_is_required()
    {
        $this->loginOperator(true, []);
        $this->assertFalse($this->embedded(self::OWN));
    }

    public function test_file_is_not_embedded_if_operator_is_not_logged_in()
    {
        $this->loginOperator(false);
        $this->assertFalse($this->embedded(self::OWN));
        $this->assertFalse($this->embedded(self::OWN, ['is_campaign' => false, 'campaign_files' => [self::OWN]]));
    }

    public function test_campaign_mail_is_sent_without_logged_in_operator()
    {
        $this->loginOperator(false);
        $this->assertTrue($this->embedded(self::OWN, ['is_campaign' => true, 'campaign_files' => [self::OWN]]));
        $this->assertFalse($this->embedded(self::FOREIGN, ['is_campaign' => true, 'campaign_files' => [self::OWN]]), 'not in the saved campaign');
        $this->assertFalse($this->embedded(self::OWN, ['is_campaign' => true]));
    }

    public function test_campaign_worker_embeds_only_files_of_the_saved_campaign()
    {
        $campaign = new \erLhcoreClassModelMailconvMailingCampaign();
        $campaign->mailbox = new \erLhcoreClassModelMailconvMailbox();
        $campaign->body = '{args.recipient.attr_str_1}<img src="' . \erLhcoreClassDesign::baseurl('mailconv/inlinedownload') . '/' . self::OWN . '/' . self::OWN . '" />';
        $campaign->subject = 'Campaign';
        $campaign->reply_email = 'support@example.com';

        $recipient = new \erLhcoreClassModelMailconvMailingCampaignRecipient();
        $recipient->mailbox_front = '';
        $recipient->recipient = 'customer@example.org';
        $recipient->recipient_attr_str_1 = '<img src="' . \erLhcoreClassDesign::baseurl('mailconv/inlinedownload') . '/' . self::FOREIGN . '/' . self::FOREIGN . '" />';
        $GLOBALS['erLhcoreClassModelMailconvFile' . self::FOREIGN]->file_name = 'foreign-image.png';

        // File does not exist on a disk, so mail is not sent, but it was tried to be embedded
        $this->loginOperator(false);
        $output = \erLhcoreClassMailConvMailingWorker::sendEmail($recipient, $campaign);
        $this->assertFalse($output['send']);
        $this->assertStringContainsString('missing-campaign-image.png', $output['errors']['general']);
    }

    public function test_new_mail_files_are_checked_when_campaign_is_saved()
    {
        $image = fn($id, $prefix = '/site_admin/') => '<p><img src="' . $prefix . 'mailconv/inlinedownload/' . $id . '/1" /></p>';
        $canUse = fn($body, $previous = '') => \erLhcoreClassMailconvMailingValidator::canUseMailFiles($body, $previous);

        $this->assertTrue($canUse('<p>No images</p>'));
        $this->assertTrue($canUse($image(self::OWN)));
        foreach (['/site_admin/', '/', 'https://example.com/index.php/', ''] as $prefix) {
            $this->assertFalse($canUse($image(self::OWN) . $image(self::FOREIGN, $prefix)), $prefix);
        }
        $this->assertFalse($canUse($image('{args.recipient.attr_str_1}')), 'file is not known yet');

        // Campaign was created by operator who has access to the file
        $this->assertTrue($canUse($image(self::FOREIGN) . 'Changed', $image(self::FOREIGN)));
        $this->assertFalse($canUse($image(self::FOREIGN), $image(self::OWN)));

        $this->loginOperator(true, []);
        $this->assertFalse($canUse($image(self::OWN)), 'no permission to include images');
        $this->assertTrue($canUse($image(self::OWN), $image(self::OWN)));
    }
}
