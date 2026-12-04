<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * 2026-12-04 completeness audit: three services implemented interfaces that
 * never existed and threw "Not implemented" from every method. Every class
 * under app/Services must name only interfaces and parents that exist.
 *
 * @internal
 */
final class ServicesLoadableTest extends CIUnitTestCase
{
    public function testServiceInterfacesAndParentsExist(): void
    {
        $missing = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Services', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (! preg_match('/^namespace\s+([^;]+);/m', $src, $ns)) {
                continue;
            }
            $uses = [];
            preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $src, $u, PREG_SET_ORDER);
            foreach ($u as $m) {
                $alias = $m[2] ?? '';
                $uses[$alias !== '' ? $alias : substr(strrchr('\\' . $m[1], '\\'), 1)] = $m[1];
            }
            if (! preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+\w+(?:\s+extends\s+([\w\\\\]+))?(?:\s+implements\s+([\w\\\\,\s]+?))?\s*\{/m', $src, $c)) {
                continue;
            }
            $names = array_filter(array_merge([$c[1] ?? ''], array_map('trim', explode(',', $c[2] ?? ''))));
            foreach ($names as $name) {
                $fq = str_starts_with($name, '\\') ? ltrim($name, '\\') : ($uses[strtok($name, '\\')] ?? null);
                if ($fq !== null && str_contains($name, '\\') && ! str_starts_with($name, '\\')) {
                    $fq .= substr($name, strpos($name, '\\'));
                }
                $fq ??= trim($ns[1]) . '\\' . $name;
                if (! class_exists($fq) && ! interface_exists($fq)) {
                    $missing[] = str_replace(ROOTPATH, '', $file->getPathname()) . ': ' . $fq;
                }
            }
        }

        $this->assertSame([], $missing, "Service classes that cannot load:\n" . implode("\n", $missing));
    }
}
