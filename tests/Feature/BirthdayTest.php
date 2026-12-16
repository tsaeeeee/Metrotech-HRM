<?php

namespace Tests\Feature;

use App\Domain\Calendar\Birthdays;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class BirthdayTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 17:01:00', 'UTC'));
    }

    public function test_same_day_colleagues_and_first_visit_only_even_when_browsing_other_months(): void
    {
        $me = $this->person();
        $other = $this->person(2);
        $me['user']->update(['name' => 'Ari Sample']);
        $me['employee']->update(['ktp_number' => '0000001612900001']);
        $other['employee']->update(['ktp_number' => '0000005612950002', 'full_name' => 'Rina Sample']);
        $this->assertArrayNotHasKey('birthday_token', $me['employee']->toArray());
        $response = $this->actingAs($me['user'])->get(route('dashboard.employee'))->assertOk()
            ->assertSeeText('Happy birthday, Ari!')->assertSee('birthday-flight')->assertSee('birthday-agenda')
            ->assertSeeText('Rina Sample')->assertDontSee('0000001612900001')->assertDontSee('0000005612950002')
            ->assertDontSee($me['employee']->birthday_token);
        $this->get(route('dashboard.employee', ['month'=>'2027-01']))->assertOk()
            ->assertSee('birthday-hero')->assertDontSee('birthday-flight')->assertSeeText('Rina Sample')
            ->assertDontSee('birthday-agenda');
        $this->actingAs($other['user'])->get(route('dashboard.employee'))->assertOk()->assertSee('birthday-flight');
        $this->actingAs($this->role('hr_admin'))->get(route('dashboard.hr'))->assertOk()
            ->assertDontSee('birthday-hero')->assertSeeText('Birthdays today')->assertSeeText('Rina Sample');
        $this->assertDatabaseCount('calendar_notes', 0);
        $this->assertDatabaseCount('workflow_mail', 0);
        $this->travel(1)->day();
        $this->actingAs($me['user'])->get(route('dashboard.employee'))
            ->assertDontSee('birthday-hero')->assertDontSee('birthday-notice');
        $this->travelTo(CarbonImmutable::parse('2027-12-16 09:00:00', 'Asia/Jakarta'));
        $this->get(route('dashboard.employee'))->assertSee('birthday-flight');

        if ($dir = env('PAYROLL_PREVIEW_DIR')) {
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $html = preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',
                fn($m) => '<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>', $response->getContent());
            $html = preg_replace('~<script\b.*?</script>~s', '', $html);
            $html = preg_replace_callback('~src="[^"]*/assets/([^"?]+\.png)"~',
                fn($m) => 'src="data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/'.$m[1]))).'"', $html);
            file_put_contents($dir.'/birthday.html', $html);
        }
    }

    public function test_hr_admin_can_preview_own_birthday_without_changing_employee_or_notification_data(): void
    {
        $hr = $this->role('hr_admin');
        $this->actingAs($hr);

        $preview = $this->get(route('dashboard.hr', ['birthday_preview'=>1]))->assertOk()
            ->assertSeeText('Happy birthday')
            ->assertSee('birthday-flight')
            ->assertSee('birthday-hero')
            ->assertSeeText('Birthday preview')
            ->assertSee('birthday-dot')
            ->assertSeeText('Preview calendar')
            ->assertSeeText('Exit preview');
        $this->assertDatabaseCount('calendar_notes', 0);
        $this->assertDatabaseCount('workflow_mail', 0);
        $this->assertDatabaseCount('employees', 0);
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has('birthday:'.$hr->id.':2026-12-16'));

        // A preview can be replayed, but must not consume the real once-per-day cache.
        $this->get(route('dashboard.hr', ['birthday_preview'=>1]))->assertOk()->assertSee('birthday-flight');
        $this->get(route('dashboard.hr'))->assertOk()
            ->assertDontSee('birthday-hero')
            ->assertDontSeeText('Birthday preview')
            ->assertDontSee('birthday-flight');

        $this->get(route('calendar.index', ['birthday_preview'=>1]))->assertOk()
            ->assertSeeText('Birthday preview')->assertSee('birthday-dot')
            ->assertSeeText('Birthday')->assertSeeText('You');
        $this->getJson(route('calendar.panel', ['month'=>'2026-12', 'day'=>'2026-12-16',
            'calendar_context'=>'calendar', 'birthday_preview'=>1]))
            ->assertOk()->assertSee('birthday-dot')->assertSee('Birthday');

        // Navigating to a different month does not fabricate a birthday there.
        $this->get(route('calendar.index', ['month'=>'2027-01', 'birthday_preview'=>1]))
            ->assertOk()->assertDontSee('birthday-dot');
        $this->get(route('calendar.index'))->assertOk()
            ->assertDontSeeText('Birthday preview')->assertDontSee('birthday-dot');
    }

    public function test_birthday_preview_follows_each_users_own_dashboard_without_granting_hr_access(): void
    {
        $employee = $this->person();
        $actors = [
            $employee['user'],
            $this->role('team_lead'),
            $this->role('executive'),
            $this->role('hr_admin'),
        ];
        $this->assertDatabaseCount('workflow_mail', 0);

        foreach ($actors as $user) {
            $this->actingAs($user);

            // /dashboard is safe for every role: never assume the user has HR access.
            $this->get(route('dashboard', ['birthday_preview'=>1]))
                ->assertRedirect(route($user->dashboardRoute(), ['birthday_preview'=>1]));
            $this->get(route($user->dashboardRoute(), ['birthday_preview'=>1]))
                ->assertOk()->assertSee('birthday-hero')
                ->assertSee('birthday-flight')->assertSeeText('Birthday preview')
                ->assertSeeText('Exit preview');
            $this->get(route('calendar.index', ['birthday_preview'=>1]))
                ->assertOk()->assertSeeText('Birthday preview')->assertSee('birthday-dot');
            $this->getJson(route('calendar.panel', ['birthday_preview'=>1]))
                ->assertOk()->assertSee('birthday-dot');
            $this->assertFalse(\Illuminate\Support\Facades\Cache::has(
                'birthday:'.$user->id.':2026-12-16'
            ));

            // A bare dashboard URL exits preview. Ordinary HR role ACL remains intact.
            $this->get(route($user->dashboardRoute()))->assertOk()
                ->assertDontSeeText('Birthday preview')->assertDontSee('birthday-flight');
            if ($user->role !== 'hr_admin') {
                $this->get(route('dashboard.hr', ['birthday_preview'=>1]))->assertForbidden();
            }
        }
        $this->assertDatabaseCount('workflow_mail', 0);
        $this->assertDatabaseCount('calendar_notes', 0);
    }

    public function test_visibility_is_per_employee_and_not_a_google_note(): void
    {
        $person = $this->person();
        $person['employee']->update(['ktp_number' => '0000001612950001']);
        $url = route('calendar.panel', ['month'=>'2026-12', 'day'=>'2026-12-16']);
        $peer = $this->role('employee');
        $this->actingAs($peer)->getJson($url)->assertOk()->assertSee('Workflow Person 1')->assertSee('birthday-dot');
        $this->patch(route('calendar.birthday'), ['share_birthday'=>0,'employee_id'=>$person['employee']->id])->assertNotFound();
        $this->actingAs($person['user'])->patch(route('calendar.birthday'), ['share_birthday'=>0])->assertRedirect();
        $this->get(route('dashboard.employee'))->assertSee('birthday-hero');
        $this->actingAs($peer)->getJson($url)->assertDontSee('Workflow Person 1')->assertDontSee('birthday-dot');
        $this->get(route('dashboard.employee'))->assertDontSee('birthday-notice');
        $this->actingAs($person['user'])->patch(route('calendar.birthday'), ['share_birthday'=>1])->assertRedirect();
        $this->actingAs($peer)->get(route('calendar.index'))->assertSeeText('Workflow Person 1');
        $person['user']->update(['is_active'=>false]);
        $this->getJson($url)->assertDontSee('Workflow Person 1');
        $person['user']->update(['is_active'=>true]);
        $person['employee']->update(['is_active'=>false]);
        $this->getJson($url)->assertDontSee('Workflow Person 1');
        $this->assertDatabaseCount('calendar_notes', 0);
    }

    public function test_legacy_encrypted_data_replacement_removal_and_leap_years(): void
    {
        $person = $this->person();
        $employee = $person['employee'];
        $migration = require database_path('migrations/2026_12_16_000025_index_employee_birthdays.php');
        $migration->down();
        DB::table('employees')->where('id',$employee->id)->update(['ktp_number'=>encrypt('0000006902000001', false)]);
        $migration->up();
        $this->assertNotNull($employee->refresh()->birthday_token);
        $this->actingAs($person['user'])->get(route('calendar.index', ['month'=>'2028-02','day'=>'2028-02-29']))
            ->assertOk()->assertSee('birthday-agenda')->assertDontSeeText('No notes or events for this date.');
        $this->get(route('calendar.index', ['month'=>'2027-02']))->assertDontSee('birthday-agenda')->assertDontSee('birthday-dot');
        $employee->update(['ktp_number'=>'0000001612900001']);
        $this->get(route('dashboard.employee'))->assertSee('birthday-hero');
        $employee->update(['ktp_number'=>null]);
        $this->get(route('dashboard.employee'))->assertDontSee('birthday-hero');
        foreach (['1234','0000003104000001','0000004012900001','0000002902010001','0000007212900001'] as $value) {
            $this->assertNull(Birthdays::token($value));
        }
    }
}
