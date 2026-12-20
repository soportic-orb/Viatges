<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testNumeroAmbComaDecimal(): void
    {
        $v = Validator::make(['x' => '6,5'], ['x' => 'required|numeric|min_value:1|max_value:40']);
        self::assertFalse($v->fails());
        self::assertSame('6.5', $v->validated()['x']);
    }

    public function testRangsNumerics(): void
    {
        self::assertArrayHasKey('x', Validator::make(['x' => '0.5'], ['x' => 'numeric|min_value:1'])->errors());
        self::assertArrayHasKey('x', Validator::make(['x' => '41'], ['x' => 'numeric|max_value:40'])->errors());
        self::assertArrayHasKey('x', Validator::make(['x' => 'molt'], ['x' => 'numeric'])->errors());
        self::assertArrayHasKey('x', Validator::make(['x' => '13'], ['x' => 'int|max_value:12'])->errors());
    }

    public function testDates(): void
    {
        self::assertFalse(Validator::make(['d' => '2027-02-28'], ['d' => 'date'])->fails());
        self::assertTrue(Validator::make(['d' => '2027-02-30'], ['d' => 'date'])->fails());
        self::assertTrue(Validator::make(['d' => '28/02/2027'], ['d' => 'date'])->fails());
    }

    public function testCampsOpcionalsBuitsSonNull(): void
    {
        $v = Validator::make(['x' => ''], ['x' => 'numeric|min_value:1']);
        self::assertFalse($v->fails());
        self::assertNull($v->validated()['x']);
    }
}
