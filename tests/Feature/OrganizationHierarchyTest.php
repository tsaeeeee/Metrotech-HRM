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
    public function test_hierarchy_creation_scoped_names_and_unused_deletion_with_audit(): void {
        $this->actingAs($this->hr());
        $dept=Department::create(['code'=>'OPS','name'=>'Operations']);
        foreach (['Infrastructure','Support'] as $name) $this->post(route('divisions.store'),['department_id'=>$dept->id,'name'=>$name,'is_active'=>1])->assertSessionHasNoErrors();
        foreach (Division::all() as $division) $this->post(route('positions.store'),['division_id'=>$division->id,'name'=>'Engineer','is_active'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('positions',2);
        $position=Position::first();
        $this->post(route('positions.store'),['division_id'=>$position->division_id,'name'=>'Engineer','is_active'=>1])->assertSessionHasErrors('name');
        $this->get(route('positions.index'))->assertOk()->assertSeeText('Infrastructure')->assertSeeText('Support')->assertSeeText('Delete');
        $this->delete(route('departments.destroy',$dept))->assertSessionHasErrors('delete');
        $this->delete(route('divisions.destroy',$position->division_id))->assertSessionHasErrors('delete');
        foreach (Position::all() as $p) $this->delete(route('positions.destroy',$p))->assertSessionHasNoErrors();
        foreach (Division::all() as $d) $this->delete(route('divisions.destroy',$d))->assertSessionHasNoErrors();
        $this->delete(route('departments.destroy',$dept))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('departments',0);
        $this->assertSame(5,DB::table('master_audit_logs')->where('action','deleted')->count());
    }
    public function test_used_positions_and_divisions_cannot_be_deleted_or_reparented(): void {
        $this->actingAs($this->hr());
        $dept=Department::create(['code'=>'OPS','name'=>'Operations']);
        $other=Department::create(['code'=>'IT','name'=>'Technology']);
        $position=Position::create(['department_id'=>$dept->id,'name'=>'Engineer']);
        $person=Employee::create(['employee_number'=>'E1','full_name'=>'Test Person','work_email'=>'person@example.invalid','position_id'=>$position->id,'is_active'=>1]);
        $this->delete(route('positions.destroy',$position))->assertSessionHasErrors('delete');
        $this->patch(route('divisions.update',$position->division_id),['department_id'=>$other->id,'name'=>'General','is_active'=>1])->assertSessionHasErrors('department_id');
        $this->assertSame($position->id,$person->fresh()->position_id);
        $this->assertEquals($dept->id,$position->fresh()->department_id);
        foreach (['executive','employee','team_lead'] as $role) {
            $this->actingAs(User::factory()->create(['role'=>$role,'is_active'=>true]));
            foreach (['positions.destroy'=>$position,'divisions.destroy'=>$position->division,'departments.destroy'=>$dept] as $route=>$record) $this->delete(route($route,$record))->assertForbidden();
        }
    }
    public function test_migration_backfills_without_changing_employee_position_ids(): void {
        $migration=require database_path('migrations/2026_12_08_000018_add_organization_divisions.php');
        $migration->down();
        $dept=Department::create(['code'=>'OLD','name'=>'Legacy department']);
        $id=DB::table('positions')->insertGetId(['department_id'=>$dept->id,'name'=>'Legacy position','is_active'=>1]);
        $employee=Employee::create(['employee_number'=>'L1','full_name'=>'Legacy Person','work_email'=>'legacy@example.invalid','position_id'=>$id,'is_active'=>1]);
        $migration->up();
        $this->assertSame($id,$employee->fresh()->position_id);
        $position=Position::findOrFail($id);
        $this->assertSame('General',$position->division->name);
        $this->assertEquals($dept->id,$position->division->department_id);
        $this->assertSame([],DB::select('PRAGMA foreign_key_check'));
    }
}
