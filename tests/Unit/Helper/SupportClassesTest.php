<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Mailer, database (internal / external), Joomla messages, messager.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Helper;

use Joomla\Database\Pgsql\PgsqlDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use QlformNamespace\Module\Qlform\Site\Database\FormDatabase;
use QlformNamespace\Module\Qlform\Site\Database\ExternalFormDatabase;
use QlformNamespace\Module\Qlform\Site\Message\JmessageSender;
use QlformNamespace\Module\Qlform\Site\Mail\Mailer;
use QlformNamespace\Module\Qlform\Site\Message\MessageDisplay;
use QlformNamespace\Module\Qlform\Site\Helper\FormProcessor;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(Mailer::class)]
#[CoversClass(FormDatabase::class)]
#[CoversClass(ExternalFormDatabase::class)]
#[CoversClass(JmessageSender::class)]
#[CoversClass(MessageDisplay::class)]
final class SupportClassesTest extends QlformTestCase
{
    private const MAIL_PARAMS = ['emailsender' => 'site@example.org', 'emailreplyto' => 'ann@example.org'];

    private static function labelled(array $data): array
    {
        $result = [];
        foreach ($data as $k => $v) {
            $result[$k] = ['name' => $k, 'label' => ucfirst($k), 'data' => $v];
        }
        return $result;
    }

    /* ---------------- mailer ---------------- */

    public function testMailBodyHasHeadlineAndLabelledData(): void
    {
        $mailer = new Mailer();
        $body = $mailer->generateMail(self::labelled(['name' => 'Ann', 'email' => 'ann@example.org', 'subject' => 'Hi', 'message' => '<b>Hello</b>']), 'Contact', "Intro\n");

        $this->assertStringStartsWith("Contact\n\nHi\nAnn <ann@example.org>\n\nIntro\n", $body);
        $this->assertStringContainsString("Message: Hello\n", $body, 'html stripped, label used');
    }

    public function testMailIsSentWithSenderAndReplyTo(): void
    {
        $this->assertTrue((new Mailer())->mail('office@example.org', 'Contact', self::labelled(['name' => 'Ann']), self::MAIL_PARAMS));

        $this->assertSame(['office@example.org'], $this->sentMails[0]['to']);
        $this->assertSame('site@example.org', $this->sentMails[0]['sender']);
        $this->assertSame('ann@example.org', $this->sentMails[0]['replyTo']);
    }

    public function testOnlyCheckedFilesAreAttached(): void
    {
        $mailer = new Mailer();
        $mailer->files = [
            'cv' => ['fileChecked' => true, 'current' => '/tmp/cv', 'name' => 'cv.pdf', 'type' => 'application/pdf'],
            'virus' => ['fileChecked' => false, 'current' => '/tmp/virus', 'name' => 'virus.exe', 'type' => 'application/octet-stream'],
        ];
        $mailer->mail('office@example.org', 'Contact', [], self::MAIL_PARAMS);

        $this->assertSame(['cv.pdf'], $this->sentMails[0]['attachments']);
        $this->assertSame([], $mailer->files, 'files are attached only once');
    }

    public function testFailingMailReturnsFalseWithMessage(): void
    {
        $this->mailSucceeds = false;
        $mailer = new Mailer();

        $this->assertFalse($mailer->mail('office@example.org', 'Contact', [], self::MAIL_PARAMS));
        $this->assertSame(['smtp down'], $mailer->arrMessages);
    }

    public function testCheckEmail(): void
    {
        $mailer = new Mailer();
        $this->assertTrue($mailer->checkEmail('ann@example.org'));
        $this->assertFalse($mailer->checkEmail('ann@'));
        $this->assertFalse($mailer->checkEmail(''));
    }

    /* ---------------- database ---------------- */

    public function testDatabaseSaveInsertsObjectIntoTable(): void
    {
        $db = $this->db();
        $db->expects($this->once())->method('insertObject')
            ->with('#__qlform', $this->callback(fn ($row) => $row instanceof \stdClass && 'Ann' === $row->name), 'id')
            ->willReturnCallback(function ($table, $row) {
                $row->id = 17;
                return true;
            });

        $data = ['name' => 'Ann'];
        (new FormDatabase($db))->save('#__qlform', $data, 'id');
        $this->assertSame(17, $data->id, 'insert id is written back');
    }

    public function testDatabaseNamesComeFromSiteConfig(): void
    {
        $database = new FormDatabase($this->db());

        $this->assertSame('joomla', $database->getDatabaseName());
        $this->assertSame('jos_qlform', $database->getTableName('#__qlform'));
        $this->assertSame('other_table', $database->getTableName('other_table'));
    }

    public function testTableExists(): void
    {
        $database = new FormDatabase($this->db(null, ['jos_users', 'jos_qlform']));

        $this->assertTrue($database->tableExists('joomla', 'jos_qlform'));
        $this->assertFalse($database->tableExists('joomla', 'jos_missing'));
    }

    public function testDatabaseFieldsToArray(): void
    {
        $fields = [(object) ['Field' => 'id'], (object) ['Field' => 'name']];
        $this->assertSame(['id' => 0, 'name' => 1], (new FormDatabase($this->db()))->databaseFieldsObjectToArray($fields));
    }

    public function testSaveToDatabaseOnlyStoresExistingColumns(): void
    {
        $db = $this->db(null, ['jos_qlform'], [(object) ['Field' => 'id'], (object) ['Field' => 'name'], (object) ['Field' => 'email']]);
        $db->expects($this->once())->method('insertObject')
            ->with('jos_qlform', $this->callback(fn ($row) => ['name' => 'Ann', 'email' => 'a@b.c'] === (array) $row));

        $processor = new FormProcessor($this->params([]), $this->module(), $db);
        $processor->connectToDatabase();
        $this->assertTrue($processor->checkTableExists($processor->objDatabase, '#__qlform', 1));
        $processor->saveToDatabase('jos_qlform', ['name' => 'Ann', 'email' => 'a@b.c', 'unknown' => 'x']);
        $this->assertNull($processor->getDbInsertId(), 'no unique id column configured: no error');
    }

    public function testMissingTableIsReported(): void
    {
        $processor = new FormProcessor($this->params([]), $this->module(), $this->db(null, ['jos_users']));
        $processor->connectToDatabase();

        $this->assertFalse($processor->checkTableExists($processor->objDatabase, '#__qlform', 1));
        $this->assertSame('MOD_QLFORM_DBTABLENOTFOUND', $processor->arrMessages[0]['str']);
    }

    public static function externalDriverProvider(): array
    {
        return [
            'legacy value postgre' => ['postgre', PgsqlDriver::class],
            'pgsql' => ['pgsql', PgsqlDriver::class],
        ];
    }

    #[DataProvider('externalDriverProvider')]
    public function testExternalDatabaseDriver(string $driver, string $class): void
    {
        $external = new ExternalFormDatabase($this->db(), ['driver' => $driver, 'host' => 'db.example.org', 'user' => 'u', 'password' => 'p', 'database' => 'forms', 'prefix' => 'x_']);

        $connection = $external->getDatabase();
        $this->assertInstanceOf($class, $connection);
        $this->assertSame($connection, $external->getDatabase(), 'one connection per request');
        $this->assertSame('forms', $external->getDatabaseName());
        $this->assertSame('x_', $external->getPrefix());
        $this->assertSame('#__table', $external->getTableName('#__table'), 'external tables are used as written');
    }

    /* ---------------- joomla messages ---------------- */

    public static function jmessageFormatProvider(): array
    {
        return [
            'json' => ['json', '{"name":{"name":"name","label":"Name","data":"Ann"}}'],
            'html' => ['html', '<strong>Name</strong><br />Ann<br />'],
            'implode' => ['implode', 'Name#Ann'],
        ];
    }

    #[DataProvider('jmessageFormatProvider')]
    public function testJmessageFormats(string $type, string $expected): void
    {
        $this->assertSame($expected, (new JmessageSender(null))->getDataAsString(self::labelled(['name' => 'Ann']), $type, '#'));
    }

    public function testJmessageSubjectAppendsFieldValues(): void
    {
        $subject = (new JmessageSender(null))->getSubject('Contact', self::labelled(['name' => 'Ann', 'email' => 'a@b.c']), 'name, missing');
        $this->assertSame('Contact - Ann', $subject);
    }

    public function testJmessagesAreStoredOncePerRecipient(): void
    {
        $db = $this->db();
        $db->expects($this->exactly(2))->method('insertObject')
            ->with('#__messages', $this->callback(fn ($row) => 5 === $row->user_id_from && 'Contact' === $row->subject));

        $processor = new FormProcessor($this->params(['jmessagesender' => 5, 'jmessagerecipient' => 7, 'jmessagerecipients_additional' => '8, 7', 'jmessagesubject' => 'Contact']), $this->module(), $db);
        $processor->form = $this->createMock(\Joomla\CMS\Form\Form::class);
        $processor->sendJmessageAll(['name' => 'Ann']);
    }

    public function testJmessageWithoutSenderIsReported(): void
    {
        $processor = new FormProcessor($this->params(['jmessagerecipient' => 7]), $this->module(), $this->db());
        $processor->sendJmessageAll(['name' => 'Ann']);

        $this->assertSame('MOD_QLFORM_MSG_JMESSAGEINSERTSENDERANDRECIPIENTSENDER', $processor->arrMessages[0]['str']);
    }

    /* ---------------- messager ---------------- */

    public function testMessagesAreRenderedAsParagraphs(): void
    {
        $messager = new MessageDisplay([['str' => 'Thanks'], ['str' => '<ul><li>x</li></ul>']], 1);

        $this->assertSame("<p>Thanks</p>\n<ul><li>x</li></ul>\n", $messager->message);
        $this->assertSame([], $this->enqueued);
    }

    public function testMessagesAsJoomlaMessages(): void
    {
        new MessageDisplay([['str' => 'Thanks'], ['str' => 'Failed', 'warning' => 1], ['str' => '  ']], 2);

        $this->assertSame([['Thanks', 'message'], ['Failed', 'error']], $this->enqueued);
    }
}
