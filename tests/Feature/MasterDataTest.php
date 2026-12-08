<?php

namespace Tests\Feature;

use App\Models\{Department, Division};
use App\Models\Position;
use App\Models\User;
use App\Models\Worksite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
    }

    public function test_hr_can_create_department_position_and_worksite_with_audit(): void
    {
        $this->actingAs($this->hr());

        $division=Division::create(['name'=>'Infrastructure','is_active'=>true]);
        $this->post(route('departments.store'), [
            'division_id' => $division->id,
            'code' => 'OPS', 'name' => 'Operations', 'is_active' => '1',
        ])->assertRedirect(route('departments.index'));

        $department = Department::query()->where('code', 'OPS')->firstOrFail();
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'Operations']);

        $this->post(route('positions.store'), [
            'department_id' => $department->id, 'name' => 'Network Engineer', 'is_active' => '1',
        ])->assertRedirect(route('positions.index'));

        $this->assertDatabaseHas('positions', [
            'department_id' => $department->id,
            'name' => 'Network Engineer',
        ]);

        $this->post(route('worksites.store'), [
            'code' => 'SITE_JKT1', 'name' => 'Jakarta Office',
            'address' => 'Test-only fictional location',
            'latitude' => '-6.21462', 'longitude' => '106.84513',
            'geofence_radius_m' => 150, 'max_accuracy_m' => 100,
            'timezone' => 'Asia/Jakarta', 'is_active' => '1',
        ])->assertRedirect(route('worksites.index'));

        $site = Worksite::query()->where('code', 'SITE_JKT1')->firstOrFail();
        $this->assertDatabaseHas('worksites', ['id' => $site->id, 'geofence_radius_m' => 150]);
        $this->assertDatabaseCount('master_audit_logs', 3);
    }

    public function test_department_and_worksite_updates_write_audit_and_do_not_delete_records(): void
    {
        $this->actingAs($this->hr());
        $department = Department::query()->create(['code' => 'EXEC', 'name' => 'Executive Corporate']);
        $worksite = Worksite::query()->create([
            'code' => 'DC01', 'name' => 'Site One',
            'latitude' => -6.2, 'longitude' => 106.8,
            'geofence_radius_m' => 100, 'max_accuracy_m' => 100, 'timezone' => 'Asia/Jakarta',
        ]);

        $this->patch(route('departments.update', $department), [
            'division_id' => $department->division_id,
            'code' => 'EXEC', 'name' => 'Executive Corporate', 'is_active' => '0',
        ])->assertRedirect(route('departments.index'));

        $this->patch(route('worksites.update', $worksite), [
            'code' => 'DC01', 'name' => 'Site One',
            'latitude' => -6.2, 'longitude' => 106.8,
            'geofence_radius_m' => 150, 'max_accuracy_m' => 80,
            'timezone' => 'Asia/Jakarta', 'is_active' => '0',
        ])->assertRedirect(route('worksites.index'));

        $this->assertFalse($department->fresh()->is_active);
        $this->assertFalse($worksite->fresh()->is_active);
        $this->assertDatabaseCount('master_audit_logs', 2);
    }

    public function test_hr_cannot_save_invalid_coordinates_or_duplicate_department(): void
    {
        $this->actingAs($this->hr());
        Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);

        $this->post(route('departments.store'), [
            'division_id' => Department::where('code','OPS')->firstOrFail()->division_id,
            'code' => 'OPS', 'name' => 'Other Name', 'is_active' => '1',
        ])->assertSessionHasErrors('code');

        $this->post(route('worksites.store'), [
            'code' => 'DC02', 'name' => 'Invalid GPS',
            'latitude' => -100, 'longitude' => 200,
            'geofence_radius_m' => 150, 'max_accuracy_m' => 100,
            'timezone' => 'Asia/Jakarta', 'is_active' => '1',
        ])->assertSessionHasErrors(['latitude', 'longitude']);

        $this->assertDatabaseCount('worksites', 0);
    }

    public function test_executive_can_read_masters_but_cannot_edit_them(): void
    {
        $user = User::factory()->create(['role' => 'executive', 'is_active' => true]);
        $this->actingAs($user);

        $this->get(route('departments.index'))->assertOk();
        $this->get(route('positions.index'))->assertOk();
        $this->get(route('worksites.index'))->assertOk();
        $this->get(route('departments.create'))->assertForbidden();

        $this->post(route('departments.store'), [
            'code' => 'X', 'name' => 'Unauthorized', 'is_active' => '1',
        ])->assertForbidden();
        $this->assertDatabaseMissing('departments', ['code' => 'X']);
    }

    public function test_employee_and_team_lead_cannot_access_company_master_registry(): void
    {
        foreach (['employee', 'team_lead'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));

            $this->get(route('departments.index'))->assertForbidden();
            $this->get(route('positions.index'))->assertForbidden();
            $this->get(route('worksites.index'))->assertForbidden();
            $this->post(route('worksites.store'), [
                'code' => 'UNKNOWN', 'name' => 'Should Not Create',
            ])->assertForbidden();

            auth()->logout();
        }
    }

    public function test_position_must_belong_to_existing_active_department(): void
    {
        $this->actingAs($this->hr());
        $department = Department::query()->create([
            'code' => 'OLD', 'name' => 'Inactive Department', 'is_active' => false,
        ]);

        $this->post(route('positions.store'), [
            'department_id' => $department->id,
            'name' => 'Suspended Position',
            'is_active' => '1',
        ])->assertSessionHasErrors('department_id');

        $this->assertDatabaseCount('positions', 0);
    }
}
