<?php

namespace Tests\Unit;

use App\Services\CustomerIsolationReconciler;
use PHPUnit\Framework\TestCase;

class CustomerIsolationReconcilerDecisionTest extends TestCase
{
    public function test_restore_applied_when_profile_is_normal(): void
    {
        $this->assertSame('applied', CustomerIsolationReconciler::decide('restore', 'Bronze', 'Bronze', 'NUNGGAK'));
    }

    public function test_restore_not_applied_when_profile_still_isolated(): void
    {
        $this->assertSame('not_applied', CustomerIsolationReconciler::decide('restore', 'NUNGGAK', 'Bronze', 'NUNGGAK'));
    }

    public function test_isolate_applied_when_profile_is_isolation(): void
    {
        $this->assertSame('applied', CustomerIsolationReconciler::decide('isolate', 'NUNGGAK', 'Bronze', 'NUNGGAK'));
    }

    public function test_isolate_not_applied_when_profile_still_normal(): void
    {
        $this->assertSame('not_applied', CustomerIsolationReconciler::decide('isolate', 'Bronze', 'Bronze', 'NUNGGAK'));
    }

    public function test_unknown_profile_or_bad_mapping_stays_unknown(): void
    {
        $this->assertSame('unknown', CustomerIsolationReconciler::decide('restore', 'Silver', 'Bronze', 'NUNGGAK'));
        $this->assertSame('unknown', CustomerIsolationReconciler::decide('restore', 'Bronze', 'Bronze', 'Bronze'));
        $this->assertSame('unknown', CustomerIsolationReconciler::decide('restore', 'Bronze', '', 'NUNGGAK'));
    }
}
