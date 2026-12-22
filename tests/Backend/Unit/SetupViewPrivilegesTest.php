<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Rights\SetupViewPrivileges;
use PHPUnit\Framework\TestCase;

final class SetupViewPrivilegesTest extends TestCase
{
    public function testRoleWithoutKeyGetsNothing(): void
    {
        self::assertSame([], SetupViewPrivileges::missing(['ld_vectura.viewer']));
    }

    public function testRoleWithKeyGetsAllReads(): void
    {
        $missing = SetupViewPrivileges::missing(['ld_vectura.setup_view']);
        self::assertTrue(\in_array('ld_vectura_zone:read', $missing, true));
        self::assertTrue(\in_array('sales_channel:read', $missing, true));
        self::assertSame(SetupViewPrivileges::privileges(), $missing);
    }

    public function testCompleteRoleStaysUnchanged(): void
    {
        self::assertSame([], SetupViewPrivileges::missing(['ld_vectura.setup_view', ...SetupViewPrivileges::privileges()]));
    }

    public function testListensToRoleWritten(): void
    {
        self::assertSame(['acl_role.written' => 'onRoleWritten'], \Lohndruckerei\Vectura\Service\Rights\SetupViewPrivilegeSubscriber::getSubscribedEvents());
    }
}
