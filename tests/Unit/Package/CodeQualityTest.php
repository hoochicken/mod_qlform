<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Static checks guarding the Joomla 6 migration:
 * no APIs that only exist via the compat plugin, PSR-4 layout, no BOMs.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class CodeQualityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';
    private const NAMESPACE = 'QlformNamespace\\Module\\Qlform\\Site\\';

    /** @return string[] all php files shipped with the module (incl. the custom class templates) */
    private static function shippedPhpFiles(): array
    {
        $files = [];
        foreach (['src', 'services', 'tmpl', 'php'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (preg_match('/\.php(-rename-me-when-using-me)?$/', $file->getFilename())) {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);
        return $files;
    }

    /** @return string[] class names under src/ derived from PSR-4 */
    private static function srcClasses(): array
    {
        $classes = [];
        foreach (self::shippedPhpFiles() as $file) {
            $relative = substr($file, strlen(self::ROOT . '/src/'));
            if (!str_contains($file, '/src/')) {
                continue;
            }
            $classes[$relative] = self::NAMESPACE . str_replace(['/', '.php'], ['\\', ''], $relative);
        }
        return $classes;
    }

    public static function legacyApiProvider(): array
    {
        return [
            'jimport' => ['/\bjimport\s*\(/'],
            'J3 class aliases (only via compat plugin)' => ['/\bJ(Factory|Text|Html|Form|FormField|FormRule|DatabaseDriver|Registry|Route|Uri|Table|Log|Version|Mail|Input)\b/'],
            'JConfig' => ['/\bnew\s+JConfig\b|\buse\s+JConfig\b/'],
            'Factory::getXxx deprecated, removed in 7.0' => ['/Factory::get(Config|Dbo|Document|User|Session|Language|Mailer)\s*\(/'],
            '$app->input (use getInput())' => ['/(\$app|getApplication\(\))->input\b/'],
            'Table::getInstance' => ['/Table::getInstance\s*\(/'],
            'getQuery(true) (use createQuery())' => ['/->getQuery\s*\(\s*true\s*\)/'],
            'Joomla\CMS\Filesystem (removed in J6)' => ['/Joomla\\\\CMS\\\\Filesystem\\\\/'],
            'global Factory import' => ['/^use\s+Factory;/m'],
            'header()/exit in module code' => ['/\bheader\s*\(\s*[\'"]location|^\s*exit\s*;/mi'],
        ];
    }

    #[DataProvider('legacyApiProvider')]
    public function testNoLegacyApi(string $pattern): void
    {
        $hits = [];
        foreach (self::shippedPhpFiles() as $file) {
            foreach (file($file) as $no => $line) {
                if (preg_match('#^\s*(//|\*|/\*)#', $line)) {
                    continue; // comments / docblocks
                }
                if (preg_match($pattern, $line)) {
                    $hits[] = basename($file) . ':' . ($no + 1) . ' ' . trim($line);
                }
            }
        }
        $this->assertSame([], $hits);
    }

    /** a BOM before "<?php namespace" is a fatal error */
    public function testNoByteOrderMarks(): void
    {
        $withBom = array_filter(self::shippedPhpFiles(), fn ($f) => str_starts_with(file_get_contents($f), "\xEF\xBB\xBF"));
        $this->assertSame([], array_map('basename', array_values($withBom)));
    }

    public function testEveryShippedFileHasJexecGuard(): void
    {
        $unguarded = [];
        foreach (self::shippedPhpFiles() as $file) {
            if (!preg_match("/defined\('_JEXEC'\)\s+or\s+die/", file_get_contents($file))) {
                $unguarded[] = basename($file);
            }
        }
        $this->assertSame([], $unguarded);
    }

    /** namespace + class name must match the path, or the autoloader does not find the class */
    public function testSrcFilesFollowPsr4(): void
    {
        foreach (self::srcClasses() as $relative => $class) {
            $code = file_get_contents(self::ROOT . '/src/' . $relative);
            $expectedNs = substr($class, 0, strrpos($class, '\\'));
            $shortName = substr($class, strrpos($class, '\\') + 1);

            $this->assertMatchesRegularExpression('/^namespace\s+' . preg_quote($expectedNs, '/') . ';/m', $code, "$relative: wrong namespace");
            $this->assertMatchesRegularExpression('/^((abstract|final)\s+)?(class|interface|trait|enum)\s+' . $shortName . '\b/m', $code, "$relative: class name differs from file name");
        }
    }

    /** loads every class: catches parse errors and fatal errors on the PHP version of the container */
    public function testEverySrcClassLoads(): void
    {
        foreach (self::srcClasses() as $relative => $class) {
            $this->assertTrue(class_exists($class) || interface_exists($class), "$class ($relative) can not be loaded");
        }
    }

    /** no implicit "public": every method declares its visibility */
    public function testEveryMethodHasExplicitVisibility(): void
    {
        $implicit = [];
        foreach (self::srcClasses() as $relative => $class) {
            foreach (file(self::ROOT . '/src/' . $relative) as $no => $line) {
                if (preg_match('/^\s*(static\s+|abstract\s+|final\s+)*function\s+\w+\s*\(/', $line)) {
                    $implicit[] = "$relative:" . ($no + 1) . ' ' . trim($line);
                }
            }
        }
        $this->assertSame([], $implicit);
    }

    /**
     * every method has a return type and typed parameters -
     * except parameters of overridden Joomla core methods, where the parent has no type (PHP forbids narrowing)
     */
    public function testEveryMethodIsTyped(): void
    {
        $untyped = [];
        foreach (self::srcClasses() as $class) {
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods() as $method) {
                // inherited, or from a (Joomla) trait
                if ($method->getDeclaringClass()->getName() !== $class || $method->getFileName() !== $reflection->getFileName()) {
                    continue;
                }
                $name = $reflection->getShortName() . '::' . $method->getName();
                if ('__construct' !== $method->getName() && !$method->hasReturnType()) {
                    $untyped[] = "$name(): no return type";
                }
                $parent = self::overriddenCoreMethod($method);
                foreach ($method->getParameters() as $i => $parameter) {
                    if ($parameter->hasType()) {
                        continue;
                    }
                    $parentParameter = $parent?->getParameters()[$i] ?? null;
                    if ($parentParameter && !$parentParameter->hasType()) {
                        continue;
                    }
                    $untyped[] = "$name(\${$parameter->getName()}): no type";
                }
            }
        }
        $this->assertSame([], $untyped);
    }

    private static function overriddenCoreMethod(\ReflectionMethod $method): ?\ReflectionMethod
    {
        $class = $method->getDeclaringClass();
        foreach (array_merge([$class->getParentClass() ?: null], $class->getInterfaces()) as $parent) {
            if ($parent && !str_starts_with($parent->getName(), 'QlformNamespace\\') && $parent->hasMethod($method->getName())) {
                return $parent->getMethod($method->getName());
            }
        }
        return null;
    }

    /** custom class templates must compile, the user just renames them */
    public function testCustomClassTemplatesCompile(): void
    {
        foreach (glob(self::ROOT . '/php/classes/*.php-rename-me-when-using-me') as $file) {
            $class = 'QlformNamespace\\Module\\Qlform\\Site\\Helper\\' . basename($file, '.php-rename-me-when-using-me');
            if (!class_exists($class, false)) {
                require_once $file;
            }
            $this->assertTrue(class_exists($class, false), basename($file));
        }
    }
}
