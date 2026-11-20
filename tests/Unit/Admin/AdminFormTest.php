<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * The module's backend form: the manifest <config> loaded into a Joomla Form,
 * like Joomla does when editing / saving the module.
 * Proves that custom fields and rules resolve via addfieldprefix / addruleprefix.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Admin;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use QlformNamespace\Module\Qlform\Site\Field\AdminStyleField;
use QlformNamespace\Module\Qlform\Site\Field\FileuploadField;
use QlformNamespace\Module\Qlform\Site\Field\FunctionalityField;
use QlformNamespace\Module\Qlform\Site\Field\XmlField;
use QlformNamespace\Module\Qlform\Site\Rule\JmessageRule;
use QlformNamespace\Module\Qlform\Site\Rule\JmessagesubjectRule;
use QlformNamespace\Module\Qlform\Site\Rule\SendcopyRule;
use QlformNamespace\Module\Qlform\Site\Rule\XmlRule;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(XmlField::class)]
#[CoversClass(AdminStyleField::class)]
#[CoversClass(FunctionalityField::class)]
#[CoversClass(FileuploadField::class)]
#[CoversClass(XmlRule::class)]
#[CoversClass(SendcopyRule::class)]
#[CoversClass(JmessageRule::class)]
#[CoversClass(JmessagesubjectRule::class)]
final class AdminFormTest extends QlformTestCase
{
    /** error messages of the last validation */
    private array $formErrors = [];

    protected function setUp(): void
    {
        parent::setUp();
        // fileupload field looks up the uploader plugin
        Factory::getContainer()->set(DatabaseInterface::class, $this->db());
    }

    private function adminForm(array $params = []): Form
    {
        $manifest = file_get_contents(__DIR__ . '/../../../mod_qlform.xml');
        preg_match('#<config>(.*)</config>#s', $manifest, $m);

        // core field types needing the full CMS (database, cache, ACL) are not ours to test: use text instead
        $config = preg_replace('/type="(user|module|extension|plugins|modulelayout|editor)"/', 'type="text"', $m[1]);

        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_modules.module.qlform', ['control' => 'jform']);
        $this->assertTrue($form->load('<form>' . $config . '</form>'), 'manifest <config> does not load as form');
        $form->bind(['params' => $params]);

        return $form;
    }

    /** all params with their manifest defaults plus the required recipient, i.e. what a freshly created module saves */
    private function defaults(): array
    {
        $defaults = [];
        foreach ($this->adminForm()->getGroup('params') as $field) {
            $defaults[$field->fieldname] = (string) $field->getAttribute('default', '');
        }
        // required, without default: the admin has to enter it
        $defaults['emailrecipient'] = 'office@example.org';
        return $defaults;
    }

    private function validate(array $params): bool
    {
        $form = $this->adminForm($params);
        $data = ['params' => $params];
        $valid = true === $form->validate($form->filter($data), null);
        $this->formErrors = array_map(fn ($e) => $e->getMessage(), $form->getErrors());
        return $valid;
    }

    public static function customFieldProvider(): array
    {
        return [
            'adminStyle' => ['adminStyle', AdminStyleField::class],
            'functionality' => ['functionality', FunctionalityField::class],
            'xml' => ['xml', XmlField::class],
            'fileuploadFileupload' => ['fileupload', FileuploadField::class],
        ];
    }

    #[DataProvider('customFieldProvider')]
    public function testCustomFieldResolvesViaPrefix(string $type, string $class): void
    {
        $fields = array_filter($this->adminForm()->getGroup('params'), fn ($field) => strtolower($field->type) === strtolower($type));

        $this->assertCount(1, $fields, "no field of type $type");
        $this->assertInstanceOf($class, reset($fields));
    }

    public function testUploadFolderIsCreatedOnSave(): void
    {
        $folder = sys_get_temp_dir() . '/qlform-upload-' . uniqid();
        $this->assertTrue($this->validate(['fileupload_enabled' => 1, 'fileupload_destination' => $folder] + $this->defaults()));
        $this->assertDirectoryExists($folder);
        rmdir($folder);

        $this->assertTrue($this->validate(['fileupload_enabled' => 0, 'fileupload_destination' => '/proc/not/possible'] + $this->defaults()), 'no folder check when upload is off');
    }

    public function testRecipientIsRequired(): void
    {
        $this->assertFalse($this->validate(['emailrecipient' => ''] + $this->defaults()));
        $this->assertContains('JLIB_FORM_VALIDATE_FIELD_REQUIRED', $this->formErrors);
    }

    public function testDefaultSettingsCanBeSaved(): void
    {
        $this->assertTrue($this->validate($this->defaults()), 'saving a new module with defaults fails: ' . json_encode([$this->enqueued, $this->formErrors]));
    }

    public function testInvalidXmlIsRejected(): void
    {
        $params = ['xml' => '[form][fieldset name="a"][field name="x"][/fieldset][/form]'] + $this->defaults();

        $this->assertFalse($this->validate($params));
        $this->assertSame('MOD_QLFORM_MSG_XMLINVALID', $this->enqueued[0][0]);
    }

    public function testSendcopyFieldMustExistInForm(): void
    {
        $base = ['todoSendcopy' => 1, 'sendcopyfieldname' => 'email'] + $this->defaults();
        $this->assertTrue($this->validate($base));

        $this->assertFalse($this->validate(['sendcopyfieldname' => 'mail_address'] + $base));
        $this->assertContains('MOD_QLFORM_MSG_SENDCOPYFIELDNAME', array_column($this->enqueued, 0));
    }

    public function testJmessageNeedsSenderAndRecipient(): void
    {
        $this->assertFalse($this->validate(['todoJmessage' => 1, 'jmessagesender' => '', 'jmessagerecipient' => ''] + $this->defaults()));
        $this->assertTrue($this->validate(['todoJmessage' => 1, 'jmessagesender' => '1', 'jmessagerecipient' => '2'] + $this->defaults()));
    }

    public function testJmessageSubjectFieldsMustExistInForm(): void
    {
        $this->assertTrue($this->validate(['jmessagesubject2' => 'name, email'] + $this->defaults()));
        $this->assertFalse($this->validate(['jmessagesubject2' => 'name, phone'] + $this->defaults()));
    }

    public function testXmlFieldEscapesValue(): void
    {
        $form = $this->adminForm(['xml' => '[form]</textarea><script>x</script>[/form]']);
        $input = $form->getField('xml', 'params')->input;

        $this->assertStringContainsString('&lt;/textarea&gt;&lt;script&gt;', $input);
        $this->assertSame(1, substr_count($input, '</textarea>'));
    }

    public function testFunctionalityFieldListsUsedFunctionsAndMissingFiles(): void
    {
        $form = $this->adminForm(['todoEmail' => 1, 'todoSomethingElse' => 1, 'validate' => 1]);
        $html = $form->getField('functionality', 'params')->input;

        $this->assertStringContainsString('MOD_QLFORM_FUNCTIONALITY_USAGES', $html);
        $this->assertSame([['MOD_QLFORM_MSG_FUNCTIONALITY_FILESNEEDED', 'error']], $this->enqueued, 'missing php/classes/modQlformSomethingElse.php');
    }

    public function testFunctionalityFieldWithNothingUsed(): void
    {
        $this->assertSame('MOD_QLFORM_FUNCTIONALITY_UNUSED', $this->adminForm(['validate' => 0])->getField('functionality', 'params')->input);
    }

    public function testFileuploadFieldWarnsAboutMissingPlugin(): void
    {
        $this->adminForm(['fileupload_enabled' => 0])->getField('fileuploadFileupload', 'params')->input;
        $this->assertSame([], $this->enqueued, 'no checks when upload is disabled');

        $this->adminForm(['fileupload_enabled' => 1])->getField('fileuploadFileupload', 'params')->input;
        $this->assertContains(['MOD_QLFORM_MSG_PLGQLFORMREQUIRED', 'warning'], $this->enqueued);
    }
}
