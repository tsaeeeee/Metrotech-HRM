<?php
namespace App\Jobs;
use App\Models\User;
use App\Domain\Notifications\WorkflowMail;
use App\Mail\WorkflowDigest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\{DB,Mail};

class SendWorkflowDigest implements ShouldQueue {
 public int $tries=1; public int $timeout=60; public bool $failOnTimeout=true;
 public function __construct(public int $userId,public string $topic){}
 public function handle(WorkflowMail $access): void {
  if (!config('workflow_mail.enabled')) {
   DB::table('workflow_mail')->where('user_id',$this->userId)->where('topic',$this->topic)->where('status','pending')->update(['status'=>'skipped','updated_at'=>now()]); return;
  }
  $user=User::find($this->userId);
  // Claim pending rows atomically; a crash after this point requires manual SMTP reconciliation.
  $ids=DB::transaction(function() use($user,$access){
   $rows=DB::table('workflow_mail')->where('user_id',$this->userId)->where('topic',$this->topic)->where('status','pending')->orderBy('id')->get();
   $ids=[];
   foreach($rows as $row){
    $allowed=$user && filter_var($user->email,FILTER_VALIDATE_EMAIL) && $access->allowed($user,$row->source,$row->record_id,$row->action,$row->audience);
    $won=DB::table('workflow_mail')->where('id',$row->id)->where('status','pending')->update(['status'=>$allowed?'sending':'skipped','updated_at'=>now()]);
    if($won && $allowed) $ids[]=$row->id;
   }
   return $ids;
  },3);
  if (!$ids) return;
  try {
   \App\Mail\HrmMailer::configure('workflow');
   Mail::mailer('workflow')->to($user->email)->send(new WorkflowDigest($this->topic,$user->hasRole('employee') ? 'tasks.index' : 'approvals.index'));
   DB::table('workflow_mail')->whereIn('id',$ids)->where('status','sending')->update(['status'=>'sent','updated_at'=>now()]);
  } catch (\Throwable) {
   DB::table('workflow_mail')->whereIn('id',$ids)->where('status','sending')->update(['status'=>'uncertain','updated_at'=>now()]);
  }
 }
}
