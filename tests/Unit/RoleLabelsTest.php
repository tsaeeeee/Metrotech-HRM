<?php

namespace Tests\Unit;

use App\Support\Roles;
use PHPUnit\Framework\TestCase;

class RoleLabelsTest extends TestCase
{
    public function test_supported_roles_have_distinct_labels(): void
    {
        $roles = Roles::all();

        $this->assertCount(4, $roles);
        $this->assertCount(count($roles), array_unique($roles));

        foreach ($roles as $role) {
            $this->assertNotSame('Unknown role', Roles::label($role));
        }
    }
}
