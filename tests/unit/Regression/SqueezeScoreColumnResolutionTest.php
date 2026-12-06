<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use App\Libraries\MyMIInvestments;
use CodeIgniter\Database\MySQLi\Connection;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use UnexpectedValueException;

/**
 * The score column resolver must use only verified column names.
 * This test uses cached schema metadata and never opens a database connection.
 */
final class SqueezeScoreColumnResolutionTest extends CIUnitTestCase
{
    private function resolve(array $columns): string
    {
        $library = (new ReflectionClass(MyMIInvestments::class))->newInstanceWithoutConstructor();
        $property = new ReflectionProperty(MyMIInvestments::class, 'squeezeColumns');
        $property->setValue($library, $columns);

        $db = (new ReflectionClass(Connection::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(MyMIInvestments::class, 'resolveSqueezeScoreColumn');

        return $method->invoke($library, $db);
    }

    public function testVerifiedCurrentAndLegacyColumnsRetainPrecedence(): void
    {
        $this->assertSame('score_total', $this->resolve(['id', 'score_total', 'score', 'confidence_score']));
        $this->assertSame('score', $this->resolve(['id', 'score', 'confidence_score']));
        $this->assertSame('confidence_score', $this->resolve(['id', 'confidence_score']));
    }

    public function testIncompleteMetadataFailsBeforeAnUnsupportedColumnCanBeUsed(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->resolve(['id', 'as_of_datetime']);
    }

    public function testEmptyMetadataFailsBeforeAnUnsupportedColumnCanBeUsed(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->resolve([]);
    }
}
