<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class FeedbackModalTest extends TestCase {
    use RefreshDatabase, \Tests\Concerns\WorkflowFixtures;
    public function test_export_real_add_forms_for_browser_regressions(): void {
        $this->actingAs(\App\Models\User::factory()->create(['role'=>'hr_admin','is_active'=>true]));
        $employee = $this->person(1)['employee'];
        $employee->update(['ktp_number'=>'0000000000000123','phone_number'=>'080000000000']);
        $this->person(2);
        $dir=storage_path('framework/testing/payroll-preview');
        if (!is_dir($dir)) mkdir($dir,0770,true);
        foreach (['edit-profile'=>route('employees.edit',[$employee,'modal'=>1]),'profile'=>route('employees.create',['modal'=>1]),'employees'=>route('employees.index'),'host'=>route('departments.index'),'departments'=>route('departments.create',['modal'=>1]),'teams'=>route('teams.create',['modal'=>1]),'worksites'=>route('worksites.create',['modal'=>1])] as $name=>$url) {
            $response=$this->get($url)->assertOk();
            $html=$response->getContent();
            $html=preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',fn ($m)=>'<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>',$html);
            $html=preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~',fn ($m)=>'<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>',$html);
            $html=str_replace(asset('assets/metrotech-logo.png'), 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/metrotech-logo.png'))), $html);
            file_put_contents($dir.'/modal-'.$name.'.html',$html);
        }
    }
}
