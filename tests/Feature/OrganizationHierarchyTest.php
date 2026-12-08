<?php
namespace Tests\Feature;

use App\Models\{Department,Division,Position,Employee,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganizationHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private function hr() { return User::factory()->create(['role'=>'hr_admin','is_active'=>true]); }

    public function test_division_department_position_flow_unique_names_and_audited_deletion(): void
    {
        $this->actingAs($this->hr());
        $division=Division::create(['name'=>'Infrastructure','is_active'=>true]);
        foreach (['Operations','Network'] as $name) {
            $this->post(route('departments.store'), [
                'division_id'=>$division->id,'code'=>strtoupper($name),'name'=>$name,'is_active'=>1
            ])->assertSessionHasNoErrors();
        }
        $departments=Department::where('division_id',$division->id)->get();
        foreach ($departments as $department) {
            $this->post(route('positions.store'), [
                'department_id'=>$department->id,'name'=>'Engineer','is_active'=>1
            ])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('positions',2);
        $position=Position::first();
        $this->assertSame($division->id,$position->division_id);
        $this->post(route('positions.store'), [
            'department_id'=>$position->department_id,'name'=>'Engineer','is_active'=>1
        ])->assertSessionHasErrors('name');

        $this->get(route('positions.index'))->assertOk()->assertSeeText('Infrastructure')
            ->assertSeeText('Network')->assertSeeText('Delete');
        $this->delete(route('divisions.destroy',$division))->assertSessionHasErrors('delete');
        $this->delete(route('departments.destroy',$position->department_id))->assertSessionHasErrors('delete');
        foreach (Position::all() as $p) $this->delete(route('positions.destroy',$p))->assertSessionHasNoErrors();
        foreach (Department::all() as $d) $this->delete(route('departments.destroy',$d))->assertSessionHasNoErrors();
        $this->delete(route('divisions.destroy',$division))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('departments',0);
        $this->assertDatabaseCount('divisions',0);
        $this->assertSame(5,DB::table('master_audit_logs')->where('action','deleted')->count());
    }

    public function test_used_positions_and_departments_cannot_be_deleted(): void
    {
        $this->actingAs($this->hr());
        $division=Division::create(['name'=>'Operations','is_active'=>true]);
        $department=Department::create(['division_id'=>$division->id,'code'=>'OPS','name'=>'Operations']);
        $other=Department::create(['division_id'=>$division->id,'code'=>'IT','name'=>'Technology']);
        $position=Position::create(['department_id'=>$department->id,'name'=>'Engineer']);
        $person=Employee::create(['employee_number'=>'E1','full_name'=>'Test Person',
            'work_email'=>'person@example.invalid','position_id'=>$position->id,'is_active'=>1]);

        $this->delete(route('positions.destroy',$position))->assertSessionHasErrors('delete');
        $this->delete(route('departments.destroy',$department))->assertSessionHasErrors('delete');
        $this->delete(route('divisions.destroy',$division))->assertSessionHasErrors('delete');
        $this->patch(route('positions.update',$position), [
            'department_id'=>$other->id,'name'=>'Engineer','is_active'=>1
        ])->assertSessionHasNoErrors();
        $this->assertSame($position->id,$person->fresh()->position_id);
        $this->assertEquals($other->id,$position->fresh()->department_id);
        $this->assertEquals($division->id,$position->fresh()->division_id);

        foreach (['executive','employee','team_lead'] as $role) {
            $this->actingAs(User::factory()->create(['role'=>$role,'is_active'=>true]));
            foreach (['positions.destroy'=>$position,'departments.destroy'=>$other,'divisions.destroy'=>$division] as $route=>$record)
                $this->delete(route($route,$record))->assertForbidden();
        }
    }

    public function test_legacy_direct_department_position_import_keeps_employee_position_id(): void
    {
        $department=Department::create(['code'=>'OLD','name'=>'Legacy department']);
        $position=Position::create(['department_id'=>$department->id,'name'=>'Legacy position','is_active'=>1]);
        $person=Employee::create(['employee_number'=>'L1','full_name'=>'Legacy Person',
            'work_email'=>'legacy@example.invalid','position_id'=>$position->id,'is_active'=>1]);

        $this->assertSame('General',$department->division->name);
        $this->assertSame($position->id,$person->fresh()->position_id);
        $this->assertEquals($department->division_id,$position->fresh()->division_id);
        $this->assertSame([],DB::select('PRAGMA foreign_key_check'));
    }
}
