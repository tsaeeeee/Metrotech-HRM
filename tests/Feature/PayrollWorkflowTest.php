<?php
namespace Tests\Feature;

use App\Domain\Payroll\{PayrollManager, PayslipPdf};
use App\Mail\PayslipMail;
use App\Models\{PayrollEntry, WeeklyTimesheet};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use Symfony\Component\Process\Process;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class PayrollWorkflowTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    private function draft(array $person, $hr = null): PayrollEntry
    {
        return app(PayrollManager::class)->create($hr ?? $this->role('hr_admin'), ['employee_id'=>$person['employee']->id,'period'=>'2026-10',
            'lines'=>[['kind'=>'income','label'=>'Basic salary','amount'=>7000000],['kind'=>'income','label'=>'Allowance','amount'=>500000],['kind'=>'deduction','label'=>'Agreed deduction','amount'=>100000]]]);
    }
    private function action($actor, PayrollEntry $entry, string $action, array $extra = [])
    {
        return $this->actingAs($actor)->post(route('payroll.transition',$entry),[...['version'=>$entry->fresh()->version,'action'=>$action],...$extra]);
    }
    private function paid(array $person): array
    {
        $hr=$this->role('hr_admin'); $exec=$person['lead']; $entry=$this->draft($person,$hr);
        $this->action($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->action($exec,$entry,'approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->action($hr,$entry,'paid',['payment_date'=>now('Asia/Jakarta')->toDateString(),'payment_reference'=>'BANK-TEST-001','payment_confirmed'=>1])->assertSessionHasNoErrors();
        return [$entry->fresh(),$hr,$exec];
    }
    public function test_full_flow_keeps_amounts_encrypted_and_releases_only_paid_slip(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$s['lead'];
        $this->actingAs($hr)->post(route('payroll.store'),['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Basic salary','amount'=>7000000]]])->assertRedirect();
        $entry=PayrollEntry::firstOrFail();
        $this->assertSame(7000000,$entry->payload['net']);
        $raw=DB::table('payroll_entries')->value('payload');
        $this->assertStringNotContainsString('7000000',$raw);
        $this->assertStringNotContainsString('Basic salary',$raw);
        $this->assertStringNotContainsString('payload',$entry->toJson());
        $this->actingAs($s['user'])->get(route('payroll.show',$entry))->assertNotFound();
        $this->action($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->action($exec,$entry,'approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->get(route('payroll.download',$entry))->assertNotFound();
        $this->action($hr,$entry,'paid',['payment_date'=>now('Asia/Jakarta')->toDateString(),'payment_reference'=>'BANK-001','payment_confirmed'=>1])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame('paid',$entry->status);
        $this->actingAs($s['user'])->get(route('payroll.show',$entry))->assertOk()->assertSeeText('7.000.000')->assertSeeText($entry->payload['pdf_password'])->assertDontSeeText('BANK-001')->assertDontSeeText('History');
        $this->get(route('payroll.index',['period'=>'2026-10']))->assertOk()->assertSeeText('7.000.000');
        $this->assertSame(4,$entry->events()->count());
    }
    public function test_employee_and_unassigned_leader_cannot_access_other_payroll_or_mutate(): void
    {
        $a=$this->person(); $b=$this->person(2); [$entry]=$this->paid($a);
        foreach ([$b['user'],$b['lead']] as $actor) {
            $this->actingAs($actor)->get(route('payroll.index',['period'=>'2026-10']))->assertOk()->assertDontSeeText('7.400.000');
            $this->get(route('payroll.show',$entry))->assertNotFound();
            $this->get(route('payroll.download',$entry))->assertNotFound();
            $this->get(route('payroll.create'))->assertForbidden();
            $this->get(route('payroll.edit',$entry))->assertForbidden();
            $this->patch(route('payroll.update',$entry),[])->assertForbidden();
            $this->post(route('payroll.store'),[])->assertForbidden();
            $this->post(route('payroll.transition',$entry),['action'=>'approve','version'=>$entry->fresh()->version])->assertForbidden();
            $this->post(route('payroll.email',$entry),[])->assertForbidden();
            $this->post(route('payroll.email.confirm',$entry),[])->assertForbidden();
        }
        $a['user']->update(['role'=>'team_lead']);
        $this->actingAs($a['user'])->get(route('payroll.show',$entry))->assertOk();
        $a['user']->update(['is_active'=>false]);
        $this->get(route('payroll.show',$entry))->assertForbidden();
    }
    public function test_all_executives_can_view_but_cannot_approve_edit_pay_or_send(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr); $exec=$this->role('executive');
        $this->actingAs($exec)->get(route('payroll.show',$entry))->assertOk()->assertSeeText('7.400.000');
        $this->post(route('payroll.store'),[])->assertForbidden();
        $this->get(route('payroll.edit',$entry))->assertForbidden();
        $this->action($hr,$entry,'approve')->assertForbidden();
        $this->action($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->action($exec,$entry,'approve')->assertForbidden();
        $this->action($s['lead'],$entry,'approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->action($exec,$entry,'paid',['payment_date'=>now()->toDateString(),'payment_reference'=>'x','payment_confirmed'=>1])->assertForbidden();
        $this->actingAs($exec)->post(route('payroll.email',$entry),[])->assertForbidden();
        $this->actingAs($this->role('executive'))->get(route('payroll.show',$entry))->assertOk();
    }
    public function test_stale_submission_cannot_overwrite_or_duplicate_approval(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr); $old=$entry->version;
        $this->action($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->actingAs($hr)->patch(route('payroll.update',$entry),['version'=>$old,'lines'=>[['kind'=>'income','label'=>'Changed','amount'=>1]]])->assertSessionHasErrors('payroll');
        $exec=$s['lead']; $version=$entry->fresh()->version;
        $this->action($exec,$entry,'approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($exec)->post(route('payroll.transition',$entry),['action'=>'approve','version'=>$version])->assertSessionHasErrors('payroll');
        $this->assertSame(7400000,$entry->fresh()->payload['net']);
        $this->assertSame(3,$entry->events()->count());
    }
    public function test_self_approval_is_denied_even_after_role_change(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr);
        $this->action($hr,$entry,'submit'); $hr->update(['role'=>'team_lead']); $hr->leadTeams()->attach($s['team']);
        $this->action($hr,$entry,'approve')->assertForbidden();
        $s['user']->update(['role'=>'team_lead']); $s['user']->leadTeams()->attach($s['team']);
        $this->action($s['user'],$entry,'approve')->assertForbidden();
        $this->assertSame('submitted',$entry->fresh()->status);
    }
    public function test_return_requires_reason_and_a_new_approval_after_edit(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$s['lead']; $entry=$this->draft($s,$hr);
        $this->action($hr,$entry,'submit');
        $this->action($exec,$entry,'return')->assertSessionHasErrors('note');
        $this->action($exec,$entry,'return',['note'=>'Correct allowance'])->assertSessionHasNoErrors();
        $this->actingAs($hr)->patch(route('payroll.update',$entry),['version'=>$entry->fresh()->version,'lines'=>[['kind'=>'income','label'=>'Salary','amount'=>8000000]]])->assertSessionHasNoErrors();
        $this->assertSame(8000000,$entry->fresh()->payload['net']);
        $this->action($hr,$entry,'paid',['payment_date'=>now()->toDateString(),'payment_reference'=>'x','payment_confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->assertStringNotContainsString('Correct allowance',DB::table('payroll_events')->where('action','return')->value('note'));
    }
    public function test_amounts_duplicate_month_and_unconfirmed_payment_are_rejected(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin');
        foreach ([0,-1,'1.5',1000000000] as $amount) $this->actingAs($hr)->post(route('payroll.store'),['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>$amount]]])->assertSessionHasErrors('lines.0.amount');
        $this->post(route('payroll.store'),['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>1],['kind'=>'deduction','label'=>'Deduction','amount'=>2]]])->assertSessionHasErrors('payroll');
        $this->assertSame(0,PayrollEntry::count());
        $this->assertNull(session()->get('_old_input.lines'));
        $entry=$this->draft($s,$hr);
        $this->post(route('payroll.store'),['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>5]]])->assertSessionHasErrors('payroll');
        $this->action($hr,$entry,'submit'); $this->action($s['lead'],$entry,'approve');
        $this->action($hr,$entry,'paid',['payment_date'=>now()->toDateString(),'payment_reference'=>'x'])->assertSessionHasErrors('payment_confirmed');
        $this->action($hr,$entry,'paid',['payment_date'=>now('Asia/Jakarta')->addDay()->toDateString(),'payment_reference'=>'x','payment_confirmed'=>1])->assertSessionHasErrors('payment_date');
        $this->assertSame('approved',$entry->fresh()->status);
        $this->assertNull(session()->get('_old_input.lines'));
    }
    public function test_paid_record_is_immutable_and_void_requires_fresh_approval(): void
    {
        $s=$this->person(); [$entry,$hr]=$this->paid($s);
        foreach (['void','withdraw','reopen','submit'] as $action) $this->action($hr,$entry,$action,['note'=>'Test'])->assertSessionHasErrors('payroll');
        $this->actingAs($hr)->patch(route('payroll.update',$entry),['version'=>$entry->fresh()->version,'lines'=>[['kind'=>'income','label'=>'Changed','amount'=>1]]])->assertSessionHasErrors('payroll');
        $this->assertSame('paid',$entry->fresh()->status);
        $b=$this->person(2); $second=$this->draft($b,$hr);
        $this->action($hr,$second,'submit'); $this->action($b['lead'],$second,'approve');
        $this->action($hr,$second,'void',['note'=>'Wrong amount'])->assertSessionHasNoErrors();
        $this->action($hr,$second,'reopen',['note'=>'Correct amount'])->assertSessionHasNoErrors();
        $this->assertSame('draft',$second->fresh()->status); $this->assertNull($second->fresh()->approved_at);
    }
    public function test_payroll_submission_does_not_depend_on_retired_timesheets(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr);
        $sheet=WeeklyTimesheet::create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,'week_start'=>'2026-09-28','status'=>'approved','version'=>3,'source_hash'=>str_repeat('a',64),'snapshot'=>[
            ['date'=>'2026-09-30','shift_id'=>1,'minutes'=>600],['date'=>'2026-10-01','shift_id'=>2,'minutes'=>300,'correction'=>['minutes'=>480]]]]);
        WeeklyTimesheet::create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,'week_start'=>'2026-10-05','status'=>'pending','version'=>1,'source_hash'=>str_repeat('a',64),'snapshot'=>[['date'=>'2026-10-05','shift_id'=>3,'minutes'=>600]]]);
        $this->action($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('timesheets',$entry->fresh()->payload);
        $this->assertArrayNotHasKey('timesheets',$entry->fresh()->payload);
        $sheet->update(['status'=>'reopened']);
        $this->assertArrayNotHasKey('timesheets',$entry->fresh()->payload);
        $this->assertSame(7400000,$entry->fresh()->payload['net']);
    }
    public function test_pdf_requires_password_is_aes256_and_is_available_only_to_owner_and_managers(): void
    {
        $s=$this->person(); [$entry,$hr,$exec]=$this->paid($s);
        $file=tmpfile(); $path=stream_get_meta_data($file)['uri'];
        try {
            $response=$this->actingAs($s['user'])->get(route('payroll.download',$entry))->assertOk()->assertHeader('Content-Type','application/pdf');
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
            fwrite($file,$response->getContent());
            $check=new Process([config('payroll.qpdf'),'--requires-password',$path]); $check->run(); $this->assertSame(0,$check->getExitCode());
            $check=new Process([config('payroll.qpdf'),'@-']); $check->setInput("--password=".$entry->payload['pdf_password']."\n--show-encryption\n$path\n"); $check->run();
            $this->assertSame(0,$check->getExitCode()); $this->assertStringContainsString('AESv3',$check->getOutput());
            $check=new Process([config('payroll.qpdf'),'@-']); $check->setInput("--password=".$entry->payload['pdf_password']."\n--check\n$path\n"); $check->run(); $this->assertSame(0,$check->getExitCode(),$check->getErrorOutput());
            foreach ([$hr,$exec] as $actor) {
                $this->actingAs($actor)->get(route('payroll.show',$entry))->assertOk()
                    ->assertDontSee($entry->payload['pdf_password'],false)->assertDontSeeText('PDF password');
            }
        } finally { fclose($file); }
    }
    public function test_email_only_after_paid_through_opted_in_smtp_and_sent_once(): void
    {
        Mail::fake(); $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr);
        config(['payroll.email_enabled'=>true]);
        $this->actingAs($hr)->post(route('payroll.email',$entry),['version'=>$entry->version])->assertSessionHasErrors('payroll'); Mail::assertNothingSent();
        $this->action($hr,$entry,'submit'); $this->action($s['lead'],$entry,'approve');
        $this->action($hr,$entry,'paid',['payment_date'=>now()->toDateString(),'payment_reference'=>'test','payment_confirmed'=>1]);
        config(['payroll.email_enabled'=>false]);
        $this->post(route('payroll.email',$entry),['version'=>$entry->fresh()->version])->assertSessionHasErrors('payroll'); Mail::assertNothingSent();
        config(['payroll.email_enabled'=>true]);
        $this->post(route('payroll.email',$entry),['version'=>$entry->fresh()->version])->assertSessionHasNoErrors();
        $this->assertSame('sent',$entry->fresh()->delivery_status);
        Mail::assertSent(PayslipMail::class,fn ($mail)=>$mail->hasTo($s['employee']->work_email) && $mail->mailer==='payroll');
        $this->actingAs($hr)->get(route('payroll.show',$entry))->assertOk()->assertDontSee($entry->fresh()->payload['pdf_password'],false);
        $this->post(route('payroll.email',$entry),['version'=>$entry->fresh()->version])->assertSessionHasErrors('payroll');
        Mail::assertSentCount(1);
    }
    public function test_uncertain_email_requires_manual_verification_and_can_be_reconciled(): void
    {
        $s=$this->person(); [$entry,$hr]=$this->paid($s); config(['payroll.email_enabled'=>true]);
        Mail::shouldReceive('mailer')->with('payroll')->once()->andThrow(new \RuntimeException('SMTP private diagnostic'));
        $response=$this->actingAs($hr)->post(route('payroll.email',$entry),['version'=>$entry->version])->assertSessionHasErrors('payroll');
        $this->assertSame('uncertain',$entry->fresh()->delivery_status);
        $this->assertStringNotContainsString('private diagnostic',json_encode(session('errors')->all()));
        $this->post(route('payroll.email',$entry),['version'=>$entry->fresh()->version])->assertSessionHasErrors('payroll');
        $this->post(route('payroll.email.confirm',$entry),['version'=>$entry->fresh()->version,'note'=>'Checked mail server'])->assertSessionHasErrors('payroll');
        $this->travel(6)->minutes();
        $this->post(route('payroll.email.confirm',$entry),['version'=>$entry->fresh()->version,'note'=>'Checked mail server'])->assertSessionHasNoErrors();
        $this->assertSame('sent',$entry->fresh()->delivery_status);
    }
    public function test_payroll_pages_render_compact_forms_and_private_headers(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr);
        $this->actingAs($hr)->get(route('payroll.create'))->assertOk()->assertSee('data-payroll-editor')->assertSee('value="Basic salary"',false);
        $this->get(route('payroll.edit',$entry))->assertOk()->assertSee('value="Allowance"',false);
        $response=$this->get(route('payroll.index',['period'=>'2026-10']))->assertOk()->assertSeeText($s['employee']->full_name)->assertSeeText('NIK WF1');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->get(route('payroll.show',$entry))->assertOk()->assertSeeText('Submit for approval');
    }
    public function test_long_unicode_slip_paginates_and_views_render_in_each_workflow_state(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$s['lead'];
        $s['employee']->update(['full_name'=>'Éka Pratama — Payroll Preview']);
        $lines=[];
        for ($i=0;$i<40;$i++) $lines[]=['kind'=>$i<30 ? 'income' : 'deduction','label'=>'Component '.($i+1).' · Approved monthly adjustment with a long readable description','amount'=>100000];
        $entry=app(PayrollManager::class)->create($hr,['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>$lines]);
        $this->actingAs($hr);
        $this->preview('form',$this->get(route('payroll.edit',$entry))->assertOk()->getContent());
        $this->preview('index',$this->get(route('payroll.index',['period'=>'2026-10']))->assertOk()->getContent());
        $this->action($hr,$entry,'submit');
        $this->actingAs($exec);
        $this->preview('review',$this->get(route('payroll.show',$entry))->assertOk()->assertSeeText('Approve payroll')->getContent());
        $this->action($exec,$entry,'approve');
        $this->actingAs($hr);
        $this->get(route('payroll.show',$entry))->assertOk()->assertSeeText('Confirm payment');
        $this->action($hr,$entry,'paid',['payment_date'=>now('Asia/Jakarta')->toDateString(),'payment_reference'=>'PREVIEW-ONLY','payment_confirmed'=>1]);
        $this->actingAs($s['user']);
        $this->preview('slip',$this->get(route('payroll.show',$entry))->assertOk()->getContent());
        $entry->refresh();
        $file=tmpfile(); $path=stream_get_meta_data($file)['uri'];
        try {
            fwrite($file,app(PayslipPdf::class)->generate($entry));
            $process=new Process([config('payroll.qpdf'),'@-']);
            $process->setInput('--password='.$entry->payload['pdf_password']."\n--show-npages\n$path\n"); $process->run();
            $this->assertSame(0,$process->getExitCode());
            $this->assertGreaterThan(1,(int) trim($process->getOutput()));
            $process=new Process([config('payroll.qpdf'),'@-']);
            $process->setInput('--password='.$entry->payload['pdf_password']."\n--decrypt\n$path\n-\n"); $process->mustRun();
            $plain=tmpfile();
            try {
                fwrite($plain,$process->getOutput());
                $extract=new Process(['pdftotext','-layout',stream_get_meta_data($plain)['uri'],'-']); $extract->mustRun();
                $text=$extract->getOutput();
                for ($i=0;$i<40;$i++) $this->assertMatchesRegularExpression('/Component '.($i+1).'\\b/',$text);
                $this->assertSame(1,substr_count($text,'NET PAY'));
                $this->assertStringContainsString('IDR 2,000,000',$text);
            } finally { fclose($plain); }
            if ($dir=getenv('PAYROLL_PREVIEW_DIR')) {
                $process=new Process([config('payroll.qpdf'),'@-']);
                $process->setInput('--password='.$entry->payload['pdf_password']."\n--decrypt\n$path\n-\n"); $process->run();
                $this->assertSame(0,$process->getExitCode());
                file_put_contents($dir.'/synthetic-slip.pdf',$process->getOutput());
            }
        } finally { fclose($file); }
    }
    public function test_prf_reference_template_attachment_and_approval_snapshots_are_consistent(): void
    {
        $s=$this->person(); [$entry,$hr,$exec]=$this->paid($s);
        $reference='PRF-'.$entry->created_at->copy()->setTimezone('Asia/Jakarta')->format('Y-md').'-'.str_pad((string)$entry->id,4,'0',STR_PAD_LEFT);
        $this->assertSame($reference,$entry->reference);
        $this->assertSame('Operations',$entry->payload['department']);
        $this->assertSame($hr->name,$entry->payload['form_actors']['prepared']['name']);
        $this->assertSame($hr->name,$entry->payload['form_actors']['reviewed']['name']);
        $this->assertSame($exec->name,$entry->payload['form_actors']['approved']['name']);
        $originalApprover=$exec->name;
        $exec->update(['name'=>'Renamed after approval']);
        $s['employee']->update(['full_name'=>'Renamed employee']);
        $this->assertSame($originalApprover,$entry->fresh()->payload['form_actors']['approved']['name']);
        $response=$this->actingAs($s['user'])->get(route('payroll.download',$entry))->assertOk();
        $response->assertHeader('Content-Disposition','attachment; filename="'.$reference.'.pdf"');
        $pdf=$response->getContent();
        $mail=(new PayslipMail($entry->period,$pdf,$reference,$entry->payload['pdf_password']))->build();
        $this->preview('email-message',$mail->render());
        $this->assertSame($reference.' · Payslip · October 2026',$mail->subject);
        $this->assertTrue($mail->hasFrom('noreply@metrotech.id'));
        $this->assertTrue($mail->hasAttachedData($pdf,$reference.'.pdf',['mime'=>'application/pdf']));
        $this->assertStringContainsString($reference,$mail->render());
        $this->assertStringContainsString($entry->payload['pdf_password'],$mail->render());
        $this->assertStringNotContainsString($entry->payload['pdf_password'],$mail->subject);
        $this->assertStringNotContainsString('The password is not included',$mail->render());
        $input=tmpfile(); $output=tmpfile();
        try {
            fwrite($input,$pdf); $path=stream_get_meta_data($input)['uri']; $out=stream_get_meta_data($output)['uri'];
            $process=new Process([config('payroll.qpdf'),'@-']);
            $process->setInput('--password='.$entry->payload['pdf_password']."\n--decrypt\n$path\n-\n"); $process->run();
            $this->assertSame(0,$process->getExitCode());
            fwrite($output,$process->getOutput());
            if ($dir=getenv('PAYROLL_PREVIEW_DIR')) {
                if (!is_dir($dir)) mkdir($dir,0700,true);
                file_put_contents($dir.'/synthetic-prf.pdf',$process->getOutput());
            }
            $text=new Process(['pdftotext','-layout',$out,'-']); $text->mustRun(); $text=$text->getOutput();
            foreach (['PAYSLIP','Issued Date','Payment Date','Payroll Period','EARNINGS','DEDUCTIONS','Total Earnings','Total Deductions','NET PAY',$reference,'EMPLOYEE INFORMATION','Operations','IDR 7,400,000','-100,000'] as $expected) $this->assertStringContainsString($expected,$text);
            foreach (['SLIP GAJI','Salary Component','Prepared By','Reviewed By','Approved By',$originalApprover,'PAYROLL REQUEST FORM','Request Date','Purpose of Payment','ERF-2026','tsabit.personal','Renamed after approval','Renamed employee',$entry->payload['pdf_password']] as $absent) $this->assertStringNotContainsString($absent,$text);
        } finally { fclose($input); fclose($output); }
        $this->assertSame($reference,$entry->fresh()->reference);
    }

    public function test_prf_reference_uses_jakarta_creation_date_and_stays_after_edit(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-24T18:00:00Z'));
        $s=$this->person(); $hr=$this->role('hr_admin'); $entry=$this->draft($s,$hr);
        $this->assertSame('PRF-2026-1025-'.str_pad((string)$entry->id,4,'0',STR_PAD_LEFT),$entry->reference);
        $reference=$entry->reference;
        $this->travel(2)->days();
        $this->actingAs($hr)->patch(route('payroll.update',$entry),['version'=>$entry->version,'lines'=>[['kind'=>'income','label'=>'Updated salary','amount'=>8000000]]])->assertSessionHasNoErrors();
        $this->assertSame($reference,$entry->fresh()->reference);
        $this->assertSame($hr->name,$entry->fresh()->payload['form_actors']['prepared']['name']);
        $this->travelBack();
    }

    private function batchPreview($hr, string $period = '2026-10'): string
    {
        return $this->actingAs($hr)->get(route('payroll.email.preview', ['period'=>$period]))
            ->assertOk()->viewData('token');
    }
    private function drainPayslipQueue(): void
    {
        while ($job = \Illuminate\Support\Facades\Queue::connection('payroll')->pop('payroll')) {
            $job->fire(); $job->delete();
        }
    }
    public function test_batch_queues_separate_private_slips_once_using_frozen_recipients(): void
    {
        Mail::fake(); config(['payroll.email_enabled'=>true]);
        $a=$this->person(101); $b=$this->person(102);
        [$one,$hr]=$this->paid($a); [$two]=$this->paid($b);
        $original=$a['employee']->work_email;
        $a['employee']->update(['work_email'=>'changed@example.invalid']);
        $page=$this->actingAs($hr)->get(route('payroll.email.preview',['period'=>'2026-10']))->assertOk()
            ->assertSeeText($original)->assertDontSeeText('changed@example.invalid');
        $this->preview('email-batch',$page->getContent());
        $token=$page->viewData('token');
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('jobs',2); Mail::assertNothingSent();
        $this->assertSame('queued',$one->fresh()->delivery_status);
        $jobs=DB::table('jobs')->pluck('payload')->implode(' ');
        foreach ([$original,$b['employee']->work_email,$one->payload['pdf_password'],'Basic salary'] as $secret) $this->assertStringNotContainsString($secret,$jobs);
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->post(route('payroll.email',$one),['version'=>$one->fresh()->version,'retry_confirmed'=>1,'note'=>'Cannot bypass queue'])->assertSessionHasErrors('payroll');
        $this->assertDatabaseCount('jobs',2);
        $replay=new \App\Jobs\SendPayslip($one->id,$hr->id,$one->fresh()->version);
        $this->drainPayslipQueue();
        $replay->handle(app(\App\Domain\Payroll\PayslipDelivery::class));
        Mail::assertSentCount(2);
        foreach ([[$one,$original],[$two,$b['employee']->work_email]] as [$entry,$email]) {
            $this->assertSame('sent',$entry->fresh()->delivery_status);
            Mail::assertSent(PayslipMail::class,function ($mail) use ($entry,$email,$one,$two) {
                if (!$mail->hasTo($email)) return false;
                $mail->build();
                $this->assertSame('Metrotech HRM',$mail->from[0]['name']);
                $this->assertStringContainsString($entry->payload['pdf_password'],$mail->render());
                $other=$entry->id===$one->id ? $two : $one;
                $this->assertStringNotContainsString($other->payload['pdf_password'],$mail->render());
                return $mail->hasTo($email) && count($mail->to)===1 && !$mail->cc && !$mail->bcc
                    && $mail->hasFrom('noreply@metrotech.id') && $mail->reference===$entry->reference
                    && $mail->rawAttachments[0]['name']===$entry->reference.'.pdf';
            });
        }
        $this->assertDatabaseCount('jobs',0);
        $this->assertCount(0,$this->get(route('payroll.email.preview',['period'=>'2026-10']))->viewData('entries'));
    }
    public function test_batch_only_includes_paid_approved_ready_records_in_selected_month(): void
    {
        $hr=$this->role('hr_admin');
        foreach (['ready','sent','sending','uncertain','queued'] as $i=>$state) {
            [$entry]=$this->paid($this->person(110+$i)); $entry->update(['delivery_status'=>$state]);
        }
        [$other]=$this->paid($this->person(120)); $other->update(['period'=>'2026-09']);
        $draftPerson=$this->person(121); $draft=$this->draft($draftPerson,$hr);
        $this->action($hr,$draft,'submit'); $this->action($draftPerson['lead'],$draft,'approve');
        $page=$this->actingAs($hr)->get(route('payroll.email.preview',['period'=>'2026-10']))->assertOk();
        $this->assertCount(1,$page->viewData('entries'));
        $this->assertSame('ready',$page->viewData('entries')->sole()->delivery_status);
        $this->get(route('payroll.email.preview',['period'=>'all']))->assertSessionHasErrors('period');
    }
    public function test_batch_access_confirmation_token_expiry_and_mail_opt_in_are_enforced(): void
    {
        Mail::fake(); [$entry,$hr]=$this->paid($this->person(130));
        $token=$this->batchPreview($hr);
        foreach (['employee','team_lead','executive'] as $role) {
            $this->actingAs($this->role($role))->get(route('payroll.email.preview',['period'=>'2026-10']))->assertForbidden();
            $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertForbidden();
        }
        $this->actingAs($hr)->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasErrors('payroll');
        config(['payroll.email_enabled'=>true]);
        $this->post(route('payroll.email.batch'),['token'=>$token])->assertSessionHasErrors('confirmed');
        $this->post(route('payroll.email.batch'),['token'=>'tampered','confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->actingAs($this->role('hr_admin'))->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->travel(31)->minutes();
        $this->actingAs($hr)->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->travelBack();
        $this->assertDatabaseCount('jobs',0); Mail::assertNothingSent();
    }
    public function test_stale_batch_rolls_back_all_claims_jobs_and_audits(): void
    {
        config(['payroll.email_enabled'=>true]);
        [$one,$hr]=$this->paid($this->person(140)); [$two]=$this->paid($this->person(141));
        $token=$this->batchPreview($hr);
        $two->increment('version');
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasErrors('payroll');
        $this->assertDatabaseCount('jobs',0);
        $this->assertSame('ready',$one->fresh()->delivery_status);
        $this->assertSame($one->version,$one->fresh()->version);
        $this->assertDatabaseMissing('payroll_events',['action'=>'email_queued']);
    }
    public function test_worker_rechecks_hr_access_and_mail_switch_before_sending(): void
    {
        Mail::fake(); config(['payroll.email_enabled'=>true]);
        [$entry,$hr]=$this->paid($this->person(150));
        $token=$this->batchPreview($hr);
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasNoErrors();
        $hr->update(['is_active'=>false]);
        $this->drainPayslipQueue();
        $this->assertSame('ready',$entry->fresh()->delivery_status); Mail::assertNothingSent();
        $hr->update(['is_active'=>true]);
        $token=$this->batchPreview($hr);
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasNoErrors();
        config(['payroll.email_enabled'=>false]);
        $this->drainPayslipQueue();
        $this->assertSame('ready',$entry->fresh()->delivery_status); Mail::assertNothingSent();
    }
    public function test_worker_preserves_uncertain_delivery_without_automatic_retry(): void
    {
        config(['payroll.email_enabled'=>true]);
        [$entry,$hr]=$this->paid($this->person(160));
        $token=$this->batchPreview($hr);
        $this->post(route('payroll.email.batch'),['token'=>$token,'confirmed'=>1])->assertSessionHasNoErrors();
        $replay=new \App\Jobs\SendPayslip($entry->id,$hr->id,$entry->fresh()->version);
        Mail::shouldReceive('mailer')->with('payroll')->once()->andThrow(new \RuntimeException('SMTP secret diagnostic'));
        $this->drainPayslipQueue();
        $this->assertSame('uncertain',$entry->fresh()->delivery_status);
        $replay->handle(app(\App\Domain\Payroll\PayslipDelivery::class));
        $this->assertDatabaseCount('jobs',0);
        $this->assertStringNotContainsString('SMTP secret diagnostic',$entry->events()->get()->toJson());
        $this->assertCount(0,$this->actingAs($hr)->get(route('payroll.email.preview',['period'=>'2026-10']))->viewData('entries'));
    }

    public function test_failed_duplicate_job_does_not_release_an_in_progress_smtp_claim(): void
    {
        [$entry,$hr]=$this->paid($this->person(170));
        $version=$entry->version;
        $entry->update(['delivery_status'=>'sending','delivery_started_at'=>now(),'version'=>$version+1]);
        $job=new \App\Jobs\SendPayslip($entry->id,$hr->id,$version);
        $job->failed(new \RuntimeException('Duplicate worker expired'));
        $this->assertSame('sending',$entry->fresh()->delivery_status);
        $this->assertSame($version+1,$entry->fresh()->version);
    }

    private function preview(string $name, string $html): void
    {
        $dir=getenv('PAYROLL_PREVIEW_DIR');
        if (!$dir) return;
        if (!is_dir($dir)) mkdir($dir,0700,true);
        // Self-contained test-only HTML; no live employee data or application credentials.
        $html=preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',fn ($m)=>'<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>',$html);
        $html=preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~',fn ($m)=>'<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>',$html);
        $html=preg_replace_callback('~src="[^"]*/assets/([^"]+\.png)"~',fn ($m)=>'src="data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/'.$m[1]))).'"',$html);
        file_put_contents($dir.'/'.$name.'.html',$html);
    }

}
