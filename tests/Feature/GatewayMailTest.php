<?php
namespace Tests\Feature;

use App\Mail\{HrmMailer, PayslipMail, WorkflowDigest};
use App\Mail\Transport\EmsGatewayTransport;
use App\Domain\Notifications\WorkflowMail;
use App\Domain\Payroll\{PayrollManager, PayslipDelivery};
use App\Jobs\SendWorkflowDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\{Factory, ConnectionException};
use Illuminate\Support\Facades\{Http, Mail, DB};
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class GatewayMailTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    private const URL = 'https://script.google.com/macros/s/test-deployment/exec';
    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default'=>'gateway','mail.mailers.gateway.endpoint'=>self::URL,'mail.mailers.gateway.secret'=>'test-secret-only']);
        Http::preventStrayRequests();
    }
    private function message(): Email
    {
        return (new Email)->from('noreply@metrotech.id')->to('employee@example.test')->subject('Metrotech HRM test')->text('Test text')->html('<p>Test HTML</p>');
    }
    private function transport(): EmsGatewayTransport { return new EmsGatewayTransport(self::URL,'test-secret-only'); }

    public function test_gateway_matches_ems_contract_and_preserves_pdf_bytes(): void
    {
        Http::fake([self::URL=>Http::response(['ok'=>true])]);
        $pdf="%PDF-1.7\n\x00\xff\nProtected synthetic data";
        Mail::mailer('gateway')->to('employee@example.test')->send(new PayslipMail('2026-10',$pdf,'PRF-TEST','test-pdf-password'));
        Http::assertSentCount(1);
        Http::assertSent(function($request) use($pdf){
            $body=$request->data();
            $this->assertSame(['secret','to','cc','subject','text','html','attachments'],array_keys($body));
            $this->assertSame('test-secret-only',$body['secret']);
            $this->assertSame('employee@example.test',$body['to']);
            $this->assertSame('',$body['cc']);
            $this->assertStringContainsString('Metrotech HRM',$body['html']);
            $this->assertStringContainsString('October 2026',$body['html']);
            $this->assertStringContainsString('test-pdf-password',$body['html']);
            $this->assertStringContainsString('test-pdf-password',$body['text']);
            $this->assertStringNotContainsString('test-pdf-password',$body['subject']);
            $this->assertStringContainsString(route('payroll.index',['period'=>'2026-10']),$body['html']);
            $this->assertSame('PRF-TEST.pdf',$body['attachments'][0]['filename']);
            $this->assertSame('application/pdf',$body['attachments'][0]['mimeType']);
            $this->assertSame($pdf,base64_decode($body['attachments'][0]['base64'],true));
            return $request->method()==='POST' && $request->url()===self::URL;
        });
    }
    public function test_apps_script_redirect_reads_result_without_resending_payload(): void
    {
        $result='https://script.googleusercontent.com/macros/echo?user_content_key=synthetic';
        Http::fake([self::URL=>Http::response('',302,['Location'=>$result]),$result=>Http::response(['ok'=>true])]);
        $this->transport()->send($this->message());
        Http::assertSentCount(2);
        $requests=Http::recorded();
        $this->assertSame('POST',$requests[0][0]->method());
        $this->assertSame('GET',$requests[1][0]->method());
        $this->assertSame('',$requests[1][0]->body());
        $this->assertStringNotContainsString('test-secret-only',$requests[1][0]->url());
    }
    public function test_redirects_to_other_hosts_never_receive_secret_or_pdf(): void
    {
        Http::fake([self::URL=>Http::response('',302,['Location'=>'https://example.test/collect'])]);
        try { $this->transport()->send($this->message());$this->fail('Unexpected redirect accepted'); }
        catch(TransportException $e){$this->assertNull($e->getPrevious());}
        Http::assertSentCount(1);
    }
    public function test_invalid_config_and_multiple_recipients_do_not_send(): void
    {
        Http::fake();
        foreach(['http://script.google.com/macros/s/id/exec','https://script.google.com','https://example.test/macros/s/id/exec','https://script.google.com/macros/s/id/exec?secret=x'] as $url){
            try{(new EmsGatewayTransport($url,'test-secret-only'))->send($this->message());$this->fail('Invalid URL accepted');}
            catch(TransportException $e){$this->assertStringNotContainsString('test-secret-only',$e->getMessage());}
        }
        foreach([$this->message()->cc('other@example.test'),$this->message()->bcc('other@example.test'),$this->message()->addTo('other@example.test')] as $message){
            try{$this->transport()->send($message);$this->fail('Multiple recipients accepted');}
            catch(TransportException $e){$this->assertStringContainsString('one recipient',$e->getMessage());}
        }
        Http::assertNothingSent();
    }
    public function test_failed_or_ambiguous_responses_are_sanitized_and_never_retried(): void
    {
        foreach([['ok'=>false,'error'=>'private-provider-secret'],['ok'=>'true'],'<html>private-provider-secret</html>',null] as $body){
            Http::swap(new Factory);Http::preventStrayRequests();$attempts=0;
            Http::fake(function()use($body,&$attempts){
                $attempts++;
                if($body===null) throw new ConnectionException('private-provider-secret');
                return Http::response($body);
            });
            try{$this->transport()->send($this->message());$this->fail('Bad response accepted');}
            catch(TransportException $e){
                $this->assertStringNotContainsString('private-provider-secret',$e->getMessage());
                $this->assertStringNotContainsString('test-secret-only',$e->getMessage());
                $this->assertNull($e->getPrevious());
            }
            $this->assertSame(1,$attempts);
        }
    }
    public function test_workflow_worker_uses_gateway_and_replay_sends_nothing(): void
    {
        config(['workflow_mail.enabled'=>true]);
        Http::fake([self::URL=>Http::response(['ok'=>true])]);
        $s=$this->person();$this->actingAs($this->role('hr_admin'));
        \App\Support\MasterAudit::record($this->shift($s),'created');
        $job=new SendWorkflowDigest($s['user']->id,'schedule');
        $job->handle(app(WorkflowMail::class));$job->handle(app(WorkflowMail::class));
        Http::assertSentCount(1);
        Http::assertSent(fn($r)=>$r['to']===$s['user']->email && $r['attachments']===[]);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['user']->id,'status'=>'sent']);
    }
    public function test_gateway_failure_keeps_workflow_uncertain_without_replay(): void
    {
        config(['workflow_mail.enabled'=>true]);
        Http::fake([self::URL=>Http::response(['ok'=>false])]);
        $s=$this->person();$this->actingAs($this->role('hr_admin'));
        \App\Support\MasterAudit::record($this->shift($s),'created');
        $job=new SendWorkflowDigest($s['user']->id,'schedule');
        $job->handle(app(WorkflowMail::class));$job->handle(app(WorkflowMail::class));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['user']->id,'status'=>'uncertain']);
    }
    public function test_paid_payslip_uses_gateway_with_an_encrypted_pdf(): void
    {
        config(['payroll.email_enabled'=>true]);Http::fake([self::URL=>Http::response(['ok'=>true])]);
        $s=$this->person();$hr=$this->role('hr_admin');$executive=$this->role('executive');$manager=app(PayrollManager::class);
        $entry=$manager->create($hr,['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>7000000]]]);
        foreach([[$hr,'submit',[]],[$executive,'approve',[]],[$hr,'paid',['payment_date'=>now('Asia/Jakarta')->toDateString(),'payment_reference'=>'TEST','payment_confirmed'=>1]]] as [$actor,$action,$extra]){
            $manager->transition($actor,$entry,['action'=>$action,'version'=>$entry->fresh()->version,...$extra]);$entry->refresh();
        }
        app(PayslipDelivery::class)->send($hr,$entry,['version'=>$entry->version]);
        Http::assertSentCount(1);
        Http::assertSent(function($request)use($entry,$s){
            $pdf=base64_decode($request['attachments'][0]['base64'],true);
            $this->assertStringStartsWith('%PDF-',$pdf);
            $this->assertStringContainsString('/Encrypt',$pdf);
            $this->assertStringContainsString($entry->payload['pdf_password'],$request['html']);
            $this->assertStringContainsString($entry->payload['pdf_password'],$request['text']);
            $this->assertLessThan(strpos($request['html'],'>PDF password</td>'),strpos($request['html'],$entry->reference));
            return $request['to']===$s['employee']->work_email;
        });
        $this->assertSame('sent',$entry->fresh()->delivery_status);
    }
    public function test_configuration_check_never_sends_until_recipient_is_explicit(): void
    {
        Http::fake([self::URL=>Http::response(['ok'=>true])]);
        $this->artisan('hrm:mail-check')->assertSuccessful();Http::assertNothingSent();
        $this->artisan('hrm:mail-check',['--to'=>'employee@example.test'])->assertSuccessful();Http::assertSentCount(1);
        Http::assertSent(function($request){
            $this->assertStringContainsString('Your HRM Email Is Connected',$request['html']);
            $this->assertStringContainsString(route('login'),$request['html']);
            $this->assertStringContainsString('No employee or payroll data is included.',$request['text']);
            $this->assertSame([],$request['attachments']);
            return $request['to']==='employee@example.test';
        });
    }
    public function test_styled_workflow_emails_keep_the_correct_action_destination(): void
    {
        Http::fake([self::URL=>Http::response(['ok'=>true])]);
        foreach(['schedule'=>'my.schedule','payroll'=>'payroll.index','results'=>'dashboard','review'=>'approvals.index'] as $topic=>$route){
            Mail::mailer('gateway')->to('employee@example.test')->send(new WorkflowDigest($topic));
            $request=Http::recorded()->last()[0];
            $this->assertStringContainsString(route($route),$request['html']);
            $this->assertStringContainsString('Human Resource Management System',$request['html']);
            $this->assertSame([],$request['attachments']);
        }
        Http::assertSentCount(4);
    }
    public function test_smtp_installations_keep_dedicated_smtp_transport(): void
    {
        config(['mail.default'=>'smtp']);HrmMailer::configure('payroll');
        $this->assertSame('smtp',config('mail.mailers.payroll.transport'));
    }
}
