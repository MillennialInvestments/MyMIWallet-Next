<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * BOOT FAILURE "Call to a member function getCoinValue() on null"
 * (/Features/MyMI-Gold, 2026-12-04): the controllers declare $MyMIGoldModel,
 * so BaseController::__get() never runs for it, and its assignment had been
 * commented out as "replaced by BaseController getter" though no such getter
 * exists. A declared property that is used must be assigned.
 *
 * @internal
 */
final class DeclaredModelPropertiesAssignedTest extends CIUnitTestCase
{
    /** @return iterable<string, array{string}> */
    public static function goldControllers(): iterable
    {
        yield 'HowItWorks' => ['Modules/Blog/Controllers/HowItWorks.php'];
        yield 'EarningsController' => ['Modules/Blog/Controllers/EarningsController.php'];
        yield 'FeaturesController' => ['Modules/Advertise/Controllers/FeaturesController.php'];
    }

    /**
     * @dataProvider goldControllers
     */
    public function testGoldModelIsAssignedWhereItIsUsed(string $file): void
    {
        $src = (string) file_get_contents(APPPATH . $file);
        $this->assertStringContainsString('$this->MyMIGoldModel->getCoinValue()', $src);
        $this->assertMatchesRegularExpression('/^\s+\$this->MyMIGoldModel\s*=\s*new MyMIGoldModel\(\);/m', $src);
    }

    public function testBaseControllerHasNoGoldModelGetterToRelyOn(): void
    {
        // If a getter is ever added, the assignments above may be dropped again.
        $src = (string) file_get_contents(APPPATH . 'Controllers/BaseController.php');
        $this->assertStringNotContainsString('function getMyMIGoldModel', $src);
    }
}
