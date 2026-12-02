<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * BOOT FAILURE on /My-Bets/Value-Finder (form test 2026-12-02):
 * SportsController did `new SportsValueFinderService(...)` without a `use`,
 * so PHP looked for App\Modules\Sports\Controllers\SportsValueFinderService.
 * Every short class name the controller instantiates or calls statically must
 * resolve to a class that exists.
 *
 * @internal
 */
final class SportsControllerClassResolutionTest extends CIUnitTestCase
{
    public function testEveryShortClassNameResolves(): void
    {
        $file   = APPPATH . 'Modules/Sports/Controllers/SportsController.php';
        $source = (string) file_get_contents($file);

        $imports = [];
        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?;/m', $source, $m, PREG_SET_ORDER);
        foreach ($m as $use) {
            $short           = $use[2] ?? '';
            $short           = $short !== '' ? $short : substr((string) strrchr('\\' . $use[1], '\\'), 1);
            $imports[$short] = $use[1];
        }

        preg_match_all('/(?:new\s+|\b)([A-Z][A-Za-z0-9_]*)(?:\s*\(|::)/', $source, $refs);
        $skip = ['self', 'static', 'parent'];
        $missing = [];
        foreach (array_unique($refs[1]) as $name) {
            if (in_array($name, $skip, true) || ! preg_match('/(?:new\s+' . $name . '\b|(?<![\\\\\w])' . $name . '::)/', $source)) {
                continue;
            }
            $fqcn = $imports[$name] ?? 'App\\Modules\\Sports\\Controllers\\' . $name;
            if (! class_exists($fqcn) && ! class_exists($name)) {
                $missing[] = $name . ' -> ' . $fqcn;
            }
        }

        $this->assertSame([], $missing, 'Unresolved class names in SportsController');
    }

    /**
     * After the import fix, /My-Bets/Value-Finder still threw "Argument #1 ($db)
     * must be of type BaseConnection": the controller passed $this->db, a
     * property it never sets. Every other service here gets db_connect().
     */
    public function testControllerDoesNotUseAnUnsetDbProperty(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/Sports/Controllers/SportsController.php');

        if (preg_match('/\\$this->db\\b/', $source) !== 1) {
            $this->assertTrue(true);

            return;
        }

        $controller = new \ReflectionClass(\App\Modules\Sports\Controllers\SportsController::class);
        $this->assertTrue($controller->hasProperty('db'), 'SportsController uses $this->db but declares no $db property');
    }
}
