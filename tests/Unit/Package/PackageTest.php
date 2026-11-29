<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Consistency checks between manifest, code, language files and media,
 * i.e. the things that break silently on install or update.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PackageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private static function manifest(): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::ROOT . '/mod_qlform.xml');
        self::assertInstanceOf(\SimpleXMLElement::class, $xml, 'mod_qlform.xml is not valid XML');

        return $xml;
    }

    private static function paramsFields(): \SimpleXMLElement
    {
        return self::manifest()->xpath('//config/fields[@name="params"]')[0];
    }

    /** @return array<string, string> */
    private static function ini(string $tag, string $file): array
    {
        $strings = parse_ini_file(self::ROOT . "/language/$tag/$tag.$file", false, INI_SCANNER_RAW);
        self::assertIsArray($strings, "$tag.$file is not a valid ini file");

        return $strings;
    }

    public function testManifestIsASiteModuleWithServiceProvider(): void
    {
        $xml = self::manifest();

        $this->assertSame('module', (string) $xml['type']);
        $this->assertSame('site', (string) $xml['client']);
        $this->assertSame('upgrade', (string) $xml['method']);
        $this->assertSame('QlformNamespace\Module\Qlform', (string) $xml->namespace);
        $this->assertSame('src', (string) $xml->namespace['path']);
        $this->assertSame('services', (string) $xml->xpath('//files/folder[@module="mod_qlform"]')[0]);
        $this->assertFileExists(self::ROOT . '/services/provider.php');
    }

    public function testLegacyEntryFilesAreGone(): void
    {
        foreach (['mod_qlform.php', 'helper.php', 'mod_qlform_require.php', 'helper', 'php/fields', 'php/rules', 'css', 'js'] as $legacy) {
            $this->assertFileDoesNotExist(self::ROOT . '/' . $legacy, "legacy J!5 file '$legacy' is back");
        }
        $this->assertEmpty(self::manifest()->xpath('//files/filename[@module]'), 'legacy <filename module="..."> entry point in manifest');
        $this->assertNull(self::paramsFields()['addfieldpath'], 'addfieldpath is legacy, use addfieldprefix');
        $this->assertNull(self::paramsFields()['addrulepath'], 'addrulepath is legacy, use addruleprefix');
    }

    /**
     * php/classes holds the user's activated custom classes. If the folder is dropped from
     * the manifest, Joomla's updater deletes it - and the user's code with it.
     */
    public function testCustomClassFolderStaysInPackage(): void
    {
        $folders = array_map('strval', self::manifest()->xpath('//files/folder'));
        $this->assertContains('php', $folders);
        foreach (['modQlformSomethingElse', 'modQlformSomethingCompletelyDifferent', 'modQlformValidation', 'modQlformPreprocessData'] as $class) {
            $this->assertFileExists(self::ROOT . "/php/classes/$class.php-rename-me-when-using-me");
        }
    }

    public function testEveryPackagedFileExists(): void
    {
        $xml = self::manifest();

        foreach ($xml->files->children() as $node) {
            $this->assertFileExists(self::ROOT . '/' . $node);
        }
        foreach ($xml->languages->language as $node) {
            $this->assertFileExists(self::ROOT . '/' . $node);
        }
        $mediaFolder = (string) $xml->media['folder'];
        $this->assertSame('mod_qlform', (string) $xml->media['destination']);
        foreach ($xml->media->children() as $node) {
            $this->assertDirectoryExists(self::ROOT . "/$mediaFolder/$node");
        }
    }

    /** WebAssetManager uses 'mod_qlform/qlform.css' => media/mod_qlform/css/qlform.css */
    public function testAssetsUsedByCodeAreShippedInMedia(): void
    {
        $this->assertFileExists(self::ROOT . '/media/css/qlform.css');
        $this->assertFileExists(self::ROOT . '/media/js/qlform.js');
    }

    public function testVersionMatchesUpdateFileAndTargetsJoomla5And6(): void
    {
        $version = (string) self::manifest()->version;
        $update = simplexml_load_file(self::ROOT . '/_jupdate/mod_qlform.xml');

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertContains($version, array_map('strval', $update->xpath('//update/version')), '_jupdate has no entry for ' . $version);
        $this->assertStringContainsString("/v$version.zip", (string) $update->xpath('//update/downloads/downloadurl')[0]);
        $this->assertSame('mod_qlform', (string) $update->update->element);
        $this->assertSame('module', (string) $update->update->type);

        $platform = (string) $update->xpath('//update/targetplatform/@version')[0];
        foreach (['6.0.0', '6.2.0', '5.4.5'] as $joomla) {
            $this->assertMatchesRegularExpression('#^' . $platform . '$#', $joomla, "update not offered to Joomla $joomla");
        }
        $this->assertDoesNotMatchRegularExpression('#^' . $platform . '$#', '4.4.13', 'Joomla 4 is not supported any more');
    }

    public function testParamNamesAreUnique(): void
    {
        $params = array_map('strval', self::manifest()->xpath('//config/fields[@name="params"]//field/@name'));

        $this->assertSame([], array_values(array_unique(array_diff_assoc($params, array_unique($params)))));
    }

    public function testCustomFieldTypesHaveClasses(): void
    {
        $prefix = (string) self::paramsFields()['addfieldprefix'];
        $core = ['text', 'textarea', 'spacer', 'radio', 'list', 'note', 'editor', 'color', 'email', 'extension', 'hidden',
            'integer', 'module', 'modulelayout', 'plugins', 'user'];

        foreach (self::manifest()->xpath('//config//field/@type') as $type) {
            $type = (string) $type;
            if (\in_array(strtolower($type), $core, true)) {
                continue;
            }
            $this->assertTrue(class_exists($prefix . '\\' . ucfirst($type) . 'Field'), "Field type '$type' has no class in $prefix");
        }
    }

    public function testValidationRulesHaveClasses(): void
    {
        $prefix = (string) self::paramsFields()['addruleprefix'];
        $core = ['email'];

        foreach (self::manifest()->xpath('//config//field/@validate') as $rule) {
            $rule = (string) $rule;
            if (\in_array($rule, $core, true)) {
                continue;
            }
            $this->assertTrue(class_exists($prefix . '\\' . ucfirst($rule) . 'Rule'), "Validation rule '$rule' has no class in $prefix");
        }
    }

    public function testDefaultFormXmlIsValid(): void
    {
        $default = (string) self::manifest()->xpath('//config//field[@name="xml"]')[0]['default'];
        $xml = simplexml_load_string(str_replace(['[', ']'], ['<', '>'], $default));

        $this->assertInstanceOf(\SimpleXMLElement::class, $xml);
        $this->assertNotEmpty($xml->xpath('//fieldset[@name]/field[@name="email"]'));
    }

    public static function languageProvider(): array
    {
        return [
            'en-GB ini' => ['en-GB', 'mod_qlform.ini'],
            'en-GB sys' => ['en-GB', 'mod_qlform.sys.ini'],
            'de-DE ini' => ['de-DE', 'mod_qlform.ini'],
            'de-DE sys' => ['de-DE', 'mod_qlform.sys.ini'],
        ];
    }

    #[DataProvider('languageProvider')]
    public function testLanguageFilesParse(string $tag, string $file): void
    {
        $this->assertNotEmpty(self::ini($tag, $file));
    }

    public static function translationProvider(): array
    {
        return [['en-GB'], ['de-DE']];
    }

    /** every MOD_QLFORM_* key used in php code (not in the manifest's long param list) must be translated */
    #[DataProvider('translationProvider')]
    public function testEveryLanguageKeyInCodeIsTranslated(string $tag): void
    {
        $strings = self::ini($tag, 'mod_qlform.ini');
        $files = array_merge(
            glob(self::ROOT . '/src/*/*.php'),
            glob(self::ROOT . '/tmpl/*.php'),
        );

        $missing = [];
        foreach ($files as $file) {
            // keys built dynamically, e.g. 'MOD_QLFORM_' . strtoupper(...) . '_LABEL', end with "_" and are skipped
            preg_match_all('/MOD_QLFORM_[A-Z0-9_]*[A-Z0-9]\b/', file_get_contents($file), $m);
            foreach ($m[0] as $key) {
                if (!isset($strings[$key])) {
                    $missing[$key] = basename($file);
                }
            }
        }

        $this->assertSame([], $missing, "Untranslated language keys ($tag)");
    }
}
