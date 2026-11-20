<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * End-to-end flow of a form request (what formerly was mod_qlform.php):
 * build form -> receive post -> validate -> mail / redirect / messages.
 * Runs in ajax mode, so no document / web assets are needed.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Helper;

use Joomla\CMS\Form\Form;
use PHPUnit\Framework\Attributes\CoversClass;
use QlformNamespace\Module\Qlform\Site\Helper\QlformHelper;
use QlformNamespace\Module\Qlform\Site\Helper\QlformProcessor;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(QlformHelper::class)]
#[CoversClass(QlformProcessor::class)]
final class ProcessFlowTest extends QlformTestCase
{
    private const VALID_POST = ['formSent' => '1', 'jform' => ['name' => 'Ann', 'email' => 'ann@example.org', 'subject' => 'Hi', 'message' => 'Hello there']];

    private function baseParams(array $params = []): array
    {
        return array_merge([
            'xml' => self::defaultXml(),
            'captcha' => '0',
            'messageType' => 1,
            'message' => 'Thank you',
            'validate' => 1,
        ], $params);
    }

    private function processRequest(array $params = [], array $post = [], bool $ajax = true): array
    {
        $this->setRequest($post);
        $helper = new QlformHelper();
        $helper->setDatabase($this->db());

        return $helper->process($this->module(), $this->params($this->baseParams($params)), $this->app, $ajax);
    }

    private static function messages(array $result): array
    {
        return array_column($result['objHelper']->arrMessages, 'str');
    }

    public function testLayoutVariablesAreKeptForTemplateOverrides(): void
    {
        $result = $this->processRequest();

        foreach (['objHelper', 'objForm', 'objCaptcha', 'validated', 'messages', 'numModuleId', 'boolShowCaptcha', 'boolFieldModuleId', 'array_posts'] as $var) {
            $this->assertArrayHasKey($var, $result, "template variable \$$var missing");
        }
    }

    public function testFormIsBuiltWhenNothingWasSent(): void
    {
        $result = $this->processRequest();

        $this->assertInstanceOf(Form::class, $result['objForm']);
        $this->assertSame(['jform_name', 'jform_email', 'jform_subject', 'jform_message'], array_keys($result['objForm']->getFieldset('fieldset1')));
        $this->assertSame('jform', $result['objForm']->getFormControl());
        $this->assertFalse($result['validated']);
        $this->assertSame([], self::messages($result));
        $this->assertSame(42, $result['numModuleId']);
    }

    public function testInvalidXmlGivesMessageInsteadOfFatal(): void
    {
        $result = $this->processRequest(['xml' => '[form][fieldset name="a"][field name="x" ]']);

        $this->assertFalse($result['objForm']);
        $this->assertFalse($result['validated']);
        $this->assertContains('MOD_QLFORM_NO_FORM_GIVEN', self::messages($result));
    }

    public function testValidPostIsValidatedAndSuccessMessageShown(): void
    {
        $result = $this->processRequest([], self::VALID_POST);

        $this->assertTrue($result['validated']);
        $this->assertSame(['Thank you'], self::messages($result));
        $this->assertStringContainsString('Thank you', $result['messages']);
        $this->assertSame([], $this->sentMails, 'no e-mail without todoEmail');
    }

    public function testMissingRequiredFieldFailsValidationAndKeepsInput(): void
    {
        $post = self::VALID_POST;
        unset($post['jform']['message']);
        $result = $this->processRequest([], $post);

        $this->assertFalse($result['validated']);
        $this->assertContains('MOD_QLFORM_VALIDATION_FAILED', self::messages($result));
        $this->assertSame('Ann', $result['objForm']->getValue('name'), 'sent data is bound back into the form');
    }

    public function testInvalidEmailFailsValidation(): void
    {
        $post = self::VALID_POST;
        $post['jform']['email'] = 'no-email';
        $this->assertFalse($this->processRequest([], $post)['validated']);
    }

    public function testValidationCanBeSwitchedOff(): void
    {
        $this->assertTrue($this->processRequest(['validate' => 0], ['formSent' => '1', 'jform' => ['name' => '']])['validated']);
    }

    public function testHtmlIsStrippedFromSentData(): void
    {
        $post = self::VALID_POST;
        $post['jform']['message'] = '<script>alert(1)</script>Hello';
        $result = $this->processRequest(['todoEmail' => 1, 'emailrecipient' => 'office@example.org'], $post);

        $this->assertTrue($result['validated']);
        $this->assertStringNotContainsString('<script>', $this->sentMails[0]['body']);
    }

    public function testFilledHoneypotIsIgnored(): void
    {
        $result = $this->processRequest(['honeypot' => 1], self::VALID_POST + ['JabBerwOcky' => 'i am a bot']);
        $this->assertFalse($result['validated']);
        $this->assertSame([], self::messages($result));

        $this->assertTrue($this->processRequest(['honeypot' => 1], self::VALID_POST + ['JabBerwOcky' => ''])['validated'], 'empty honeypot');
        $this->assertFalse($this->processRequest(['honeypot' => 1], self::VALID_POST)['validated'], 'honeypot field missing');
    }

    public function testFormOfOtherModuleIsIgnored(): void
    {
        $this->assertFalse($this->processRequest(['fieldModuleId' => 1], self::VALID_POST + ['moduleId' => '7'])['validated']);
        $this->assertTrue($this->processRequest(['fieldModuleId' => 1], self::VALID_POST + ['moduleId' => '42'])['validated']);
    }

    public function testEmailIsSentToEveryRecipient(): void
    {
        $result = $this->processRequest([
            'todoEmail' => 1,
            'emailrecipient' => "office@example.org\nboss@example.org\n",
            'emailsubject' => 'Contact',
            'emailreplyto' => 'email',
            'emailsentdisplay' => 1,
        ], self::VALID_POST);

        $this->assertTrue($result['validated']);
        $this->assertSame([['office@example.org'], ['boss@example.org']], array_column($this->sentMails, 'to'));
        $this->assertSame('Contact', $this->sentMails[0]['subject']);
        $this->assertSame('ann@example.org', $this->sentMails[0]['replyTo']);
        $this->assertStringContainsString('Hello there', $this->sentMails[0]['body']);
        $this->assertContains('MOD_QLFORM_MAIL_SENT', self::messages($result));
    }

    public function testEmailRecipientSwitchByFieldValue(): void
    {
        $post = self::VALID_POST;
        $post['jform']['subject'] = 'sales';
        $this->processRequest([
            'todoEmail' => 1,
            'emailswitch' => 1,
            'emailfieldname' => 'subject',
            'emailrecipient' => "default@example.org\nsales:sales@example.org;boss@example.org\nsupport:support@example.org",
        ], $post);

        $this->assertSame([['sales@example.org'], ['boss@example.org']], array_column($this->sentMails, 'to'));
    }

    public function testEmailRecipientSwitchFallsBackToDefault(): void
    {
        $post = self::VALID_POST;
        $post['jform']['subject'] = 'unknown';
        $this->processRequest([
            'todoEmail' => 1,
            'emailswitch' => 1,
            'emailfieldname' => 'subject',
            'emailrecipient' => "default@example.org\nsales:sales@example.org",
        ], $post);

        $this->assertSame([['default@example.org']], array_column($this->sentMails, 'to'));
    }

    public function testFailingMailIsReported(): void
    {
        $this->mailSucceeds = false;
        $result = $this->processRequest(['todoEmail' => 1, 'emailrecipient' => 'office@example.org'], self::VALID_POST);

        $this->assertContains('MOD_QLFORM_MAIL_SENT_ERROR', self::messages($result));
        $this->assertContains('MOD_QLFORM_MAIL_SENT_ERROR_COUNT', self::messages($result));
    }

    public function testCaptchaIsRemovedFromMailIfConfigured(): void
    {
        $post = self::VALID_POST;
        $post['jform']['captcha'] = 'secret-token';
        $this->processRequest(['todoEmail' => 1, 'emailrecipient' => 'office@example.org', 'captcharemovefromdata' => 1, 'validate' => 0], $post);

        $this->assertStringNotContainsString('secret-token', $this->sentMails[0]['body']);
    }

    public function testSendCopyGoesToSenderWithoutServerData(): void
    {
        $post = self::VALID_POST;
        $post['jform']['sendcopy'] = '1';
        $this->processRequest([
            'todoSendcopy' => 1,
            'sendcopyType' => 1,
            'sendcopyfieldname' => 'email',
            'emailsubject' => 'Contact',
            'server_data' => 1,
            'sendcopypretext' => 'Dear {*name*}',
        ], $post);

        $this->assertCount(1, $this->sentMails);
        $this->assertSame(['ann@example.org'], $this->sentMails[0]['to']);
        $this->assertSame('MOD_QLFORM_COPY: Contact', $this->sentMails[0]['subject']);
        $this->assertStringContainsString('Dear Ann', $this->sentMails[0]['body']);
        $this->assertStringNotContainsString('192.168', $this->sentMails[0]['body'], 'server data must not go to the sender');
    }

    public function testNoSendCopyWithoutCheckbox(): void
    {
        $this->processRequest(['todoSendcopy' => 1, 'sendcopyType' => 1, 'sendcopyfieldname' => 'email'], self::VALID_POST);
        $this->assertSame([], $this->sentMails);
    }

    public function testRedirectAfterSuccess(): void
    {
        $this->setRequest(self::VALID_POST);
        $this->app->expects($this->once())->method('redirect')->with('https://example.org/thanks');

        $helper = new QlformHelper();
        $helper->setDatabase($this->db());
        $helper->process($this->module(), $this->params($this->baseParams(['locationbool' => 1, 'location' => 'https://example.org/thanks'])), $this->app, true);
    }

    public function testNoRedirectOnFailedValidation(): void
    {
        $this->setRequest(['formSent' => '1', 'jform' => []]);
        $this->app->expects($this->never())->method('redirect');

        $helper = new QlformHelper();
        $helper->setDatabase($this->db());
        $helper->process($this->module(), $this->params($this->baseParams(['locationbool' => 1, 'location' => 'https://example.org/thanks'])), $this->app, true);
    }

    public function testServerDataIsAddedAndAnonymized(): void
    {
        $result = $this->processRequest(['server_data' => 1, 'server_data_ip_anonymize' => 1], self::VALID_POST);
        $this->assertSame('192.168.x.x', $result['data']['server']['REMOTE_ADDR']);
    }

    public function testAddPostToFormCollectsFormerData(): void
    {
        $result = $this->processRequest(['addPostToForm' => 1], self::VALID_POST + ['former' => ['step1' => 'yes']]);
        $this->assertSame('yes', $result['array_posts']['step1']);
        $this->assertSame('Ann', $result['array_posts']['name']);
    }

    public function testMissingCustomClassIsReportedNotFatal(): void
    {
        $result = $this->processRequest(['todoSomethingElse' => 1], self::VALID_POST);

        $this->assertTrue($result['validated']);
        $this->assertContains('MOD_QLFORM_MSG_CLASSNOTFOUND', self::messages($result));
    }

    public function testCustomValidationClassMissingFailsValidation(): void
    {
        $this->assertFalse($this->processRequest(['validate' => 2], self::VALID_POST)['validated']);
    }

    public function testUserIdIsAddedAsHiddenField(): void
    {
        $result = $this->processRequest(['user_id' => 1]);

        $field = $result['objForm']->getField('user_id');
        $this->assertNotFalse($field);
        $this->assertSame('hidden', strtolower($field->type));
    }

    public function testSmtpCheckReportsFailure(): void
    {
        $this->mailSucceeds = false;
        $result = $this->processRequest(['smtpCheck' => 1, 'emailrecipient' => 'office@example.org']);

        $this->assertContains('MOD_QLFORM_MSG_SMTP_CONNECTION_NOT_WORKING', self::messages($result));
    }

    public function testMessagesCanBeEnqueuedAsJoomlaMessages(): void
    {
        $result = $this->processRequest(['messageType' => 2], self::VALID_POST);

        $this->assertSame('', $result['messages'], 'nothing rendered inside the module');
        $this->assertSame([['Thank you', 'message']], $this->enqueued);
    }
}
