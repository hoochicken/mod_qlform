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

use Joomla\Database\DatabaseFactory;
use Joomla\Database\Pgsql\PgsqlDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use QlformNamespace\Module\Qlform\Site\Database\DbConfig;
use QlformNamespace\Module\Qlform\Site\Database\FormDatabase;
use QlformNamespace\Module\Qlform\Site\Database\FormDatabaseInterface;
use QlformNamespace\Module\Qlform\Site\Database\ExternalFormDatabase;
use QlformNamespace\Module\Qlform\Site\Message\JmessageSender;
use QlformNamespace\Module\Qlform\Site\Mail\Mailer;
use QlformNamespace\Module\Qlform\Site\Message\MessageDisplay;
use QlformNamespace\Module\Qlform\Site\Helper\FormProcessor;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(Mailer::class)]
#[CoversClass(FormDatabase::class)]
#[CoversClass(ExternalFormDatabase::class)]
#[CoversClass(DbConfig::class)]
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

    public function testDatabaseSaveInsertsRowAndReturnsId(): void
    {
        $db = $this->db();
        $db->expects($this->once())->method('insertObject')
            ->with('jos_qlform', $this->callback(fn ($row) => $row instanceof \stdClass && 'Ann' === $row->name), 'id')
            ->willReturnCallback(function ($table, $row) {
                $row->id = 17;
                return true;
            });

        $this->assertSame(17, (new FormDatabase($db))->save('#__qlform', ['name' => 'Ann'], 'id'));
    }

    public function testDatabaseSaveWithoutIdColumnReturnsNull(): void
    {
        $this->assertNull((new FormDatabase($this->db()))->save('jos_qlform', ['name' => 'Ann']));
    }

    public function testDatabaseNamesComeFromSiteConfig(): void
    {
        $database = new FormDatabase($this->db());

        $this->assertSame('joomla', $database->getDatabaseName());
        $this->assertSame('jos_', $database->getPrefix());
        $this->assertSame('jos_qlform', $database->getTableName('#__qlform'));
        $this->assertSame('other_table', $database->getTableName('other_table'));
    }

    public function testTablesAndColumns(): void
    {
        $database = new FormDatabase($this->db(null, ['jos_users', 'jos_qlform'], ['jos_qlform' => ['id', 'name']]));

        $this->assertInstanceOf(FormDatabaseInterface::class, $database);
        $this->assertTrue($database->tableExists('#__qlform'));
        $this->assertTrue($database->tableExists('jos_qlform'));
        $this->assertFalse($database->tableExists('#__missing'));
        $this->assertSame(['id', 'name'], $database->getColumnNames('#__qlform'));
    }

    public function testSaveToDatabaseOnlyStoresExistingColumns(): void
    {
        $db = $this->db(null, ['jos_qlform'], ['jos_qlform' => ['id', 'name', 'email']]);
        $db->expects($this->once())->method('insertObject')
            ->with('jos_qlform', $this->callback(fn ($row) => ['name' => 'Ann', 'email' => 'a@b.c'] === (array) $row));

        $processor = new FormProcessor($this->params([]), $this->module(), $db);
        $database = $processor->connectToDatabase();
        $this->assertTrue($processor->checkTableExists($database, '#__qlform', true));
        $this->assertSame(['id' => 0, 'name' => 1, 'email' => 2], $processor->arrTableFields);
        $this->assertNull($processor->saveToDatabase($database, '#__qlform', ['name' => 'Ann', 'email' => 'a@b.c', 'unknown' => 'x'], ''), 'no unique id column configured: no error');
    }

    /** internal and external storage active: each one stores the columns of its own table */
    public function testEachDatabaseUsesItsOwnColumns(): void
    {
        $internalDb = $this->db(null, ['jos_qlform'], ['jos_qlform' => ['name']]);
        $internalDb->expects($this->once())->method('insertObject')->with('jos_qlform', $this->callback(fn ($row) => ['name' => 'Ann'] === (array) $row));
        $internal = new FormDatabase($internalDb);

        $externalDb = $this->db(null, ['forms'], ['forms' => ['email']]);
        $externalDb->expects($this->once())->method('insertObject')->with('forms', $this->callback(fn ($row) => ['email' => 'a@b.c'] === (array) $row));
        $external = new FormDatabase($externalDb, new DbConfig(database: 'other'));

        $processor = new FormProcessor($this->params([]), $this->module(), $internalDb);
        $processor->checkTableExists($internal, '#__qlform', true);
        $processor->checkTableExists($external, 'forms', true);   // overwrites arrTableFields
        $processor->saveToDatabase($internal, '#__qlform', ['name' => 'Ann', 'email' => 'a@b.c']);
        $processor->saveToDatabase($external, 'forms', ['name' => 'Ann', 'email' => 'a@b.c']);
    }

    public function testMissingTableIsReported(): void
    {
        $processor = new FormProcessor($this->params([]), $this->module(), $this->db(null, ['jos_users']));

        $this->assertFalse($processor->checkTableExists($processor->connectToDatabase(), '#__qlform', true));
        $this->assertSame('MOD_QLFORM_DBTABLENOTFOUND', $processor->arrMessages[0]['str']);
    }

    /* ---------------- db config ---------------- */

    public static function driverProvider(): array
    {
        return [
            'legacy value postgre' => ['postgre', 'pgsql'],
            'pgsql' => ['pgsql', 'pgsql'],
            'empty' => ['', 'mysqli'],
            'mysql (pdo)' => ['mysql', 'mysql'],
        ];
    }

    #[DataProvider('driverProvider')]
    public function testDbConfigFromModuleParams(string $driver, string $expected): void
    {
        $config = DbConfig::fromModuleParams($this->params([
            'databaseexternaldriver' => $driver, 'databaseexternalhost' => 'mariadb', 'databaseexternaluser' => 'u',
            'databaseexternalpassword' => 'secret', 'databaseexternaldatabase' => 'forms', 'databaseexternalprefix' => 'x_',
        ]));

        $this->assertSame($expected, $config->driver);
        $this->assertSame(['driver' => $expected, 'host' => 'mariadb', 'user' => 'u', 'password' => 'secret', 'database' => 'forms', 'prefix' => 'x_'], $config->toDriverOptions());
    }

    public function testDbConfigFromApplication(): void
    {
        $this->config += ['dbtype' => 'mysqli', 'host' => 'mariadb:3306', 'user' => 'root', 'password' => 'pw'];
        $config = DbConfig::fromApplication($this->app);

        $this->assertSame('mariadb:3306', $config->host);
        $this->assertSame('joomla', $config->database);
        $this->assertSame('jos_', $config->prefix);
    }

    public function testDbConfigHidesPasswordInDumps(): void
    {
        $dump = print_r(new DbConfig(password: 'secret'), true);
        $this->assertStringNotContainsString('secret', $dump);
    }

    public function testExternalDatabaseConnectsLazilyOnce(): void
    {
        $connection = $this->db(null, ['x_forms']);
        $factory = $this->createMock(DatabaseFactory::class);
        $factory->expects($this->once())->method('getDriver')
            ->with('pgsql', $this->callback(fn ($o) => 'db.example.org' === $o['host'] && 'forms' === $o['database']))
            ->willReturn($connection);

        $external = new ExternalFormDatabase(new DbConfig('pgsql', 'db.example.org', 'u', 'p', 'forms', 'x_'), $factory);

        $this->assertSame('forms', $external->getDatabaseName());
        $this->assertSame('x_forms', $external->getTableName('#__forms'), '#__ is replaced with the external prefix');
        $this->assertTrue($external->tableExists('#__forms'));
        $this->assertSame($connection, $external->getDatabase());
    }

    public function testExternalDatabaseRealDriver(): void
    {
        $external = new ExternalFormDatabase(DbConfig::fromModuleParams($this->params(['databaseexternaldriver' => 'postgre', 'databaseexternaldatabase' => 'forms'])));
        $this->assertInstanceOf(PgsqlDriver::class, $external->getDatabase());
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
        $this->assertSame($expected, (new JmessageSender($this->createMock(FormDatabaseInterface::class)))->getDataAsString(self::labelled(['name' => 'Ann']), $type, '#'));
    }

    public function testJmessageSubjectAppendsFieldValues(): void
    {
        $subject = (new JmessageSender($this->createMock(FormDatabaseInterface::class)))->getSubject('Contact', self::labelled(['name' => 'Ann', 'email' => 'a@b.c']), 'name, missing');
        $this->assertSame('Contact - Ann', $subject);
    }

    public function testJmessagesAreStoredOncePerRecipient(): void
    {
        $db = $this->db();
        $db->expects($this->exactly(2))->method('insertObject')
            ->with('jos_messages', $this->callback(fn ($row) => 5 === $row->user_id_from && 'Contact' === $row->subject));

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
