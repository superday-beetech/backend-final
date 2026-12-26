<?php

declare(strict_types=1);

namespace Tests\Procurement;

use Modules\Core\Exceptions\DomainException;
use Modules\Procurement\Services\PurchaseOrderWorkflowDutyPolicy;
use PHPUnit\Framework\TestCase;

final class PurchaseOrderWorkflowDutyPolicyTest extends TestCase
{
    public function testDefaultLegacyWorkflowRemainsCompatibleWithSingleOperator(): void
    {
        PurchaseOrderWorkflowDutyPolicy::assertCanAct(
            ['id' => 10, 'created_by' => 7],
            ['workflow_config_id' => null, 'workflow_round' => 1, 'step_order' => 1],
            7
        );

        self::assertTrue(true);
    }

    public function testConfiguredWorkflowPreventsRequesterFromApprovingOwnOrder(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('pembuat Purchase Order tidak boleh');

        PurchaseOrderWorkflowDutyPolicy::assertCanAct(
            ['id' => 10, 'created_by' => 7],
            ['workflow_config_id' => 3, 'workflow_round' => 1, 'step_order' => 1],
            7
        );
    }

    public function testConfiguredWorkflowPreventsSameActorFromCompletingLaterStage(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('setiap tahap persetujuan');

        PurchaseOrderWorkflowDutyPolicy::assertCanAct(
            ['id' => 10, 'created_by' => 7],
            ['workflow_config_id' => 3, 'workflow_round' => 1, 'step_order' => 2],
            11,
            [11]
        );
    }

    public function testConfiguredWorkflowAllowsDifferentAuthorizedActor(): void
    {
        PurchaseOrderWorkflowDutyPolicy::assertCanAct(
            ['id' => 10, 'created_by' => 7],
            ['workflow_config_id' => 3, 'workflow_round' => 1, 'step_order' => 2],
            12,
            [11]
        );

        self::assertTrue(true);
    }
}
