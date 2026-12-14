<?php

declare(strict_types=1);

namespace Tests\Inventory;

use InvalidArgumentException;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InventoryTransferPayloadTest extends TestCase
{
    public function testNullableBatchIdAcceptsNullForUntrackedProducts(): void
    {
        $validator = $this->validator();

        $this->assertNull($validator->parseBatchId(null));
    }

    public function testNullableBatchIdAcceptsPositiveBatchIdentifiers(): void
    {
        $validator = $this->validator();

        $this->assertSame(27, $validator->parseBatchId(27));
        $this->assertSame(27, $validator->parseBatchId('27'));
    }

    #[DataProvider('invalidBatchIds')]
    public function testNullableBatchIdRejectsZeroAndInvalidIdentifiers(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->validator()->parseBatchId($value);
    }

    public static function invalidBatchIds(): array
    {
        return [
            'zero sentinel is forbidden' => [0],
            'string zero sentinel is forbidden' => ['0'],
            'negative value' => [-1],
            'boolean' => [false],
            'fraction' => [1.5],
            'non-numeric string' => ['batch-1'],
        ];
    }

    private function validator(): object
    {
        return new class {
            use InventoryValidationHelpers;

            public function parseBatchId(mixed $value): ?int
            {
                return $this->nullablePositiveInteger($value, 'Batch');
            }
        };
    }
}
