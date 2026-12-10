<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class WorkflowDigest extends Mailable {
 public function __construct(public string $topic,public string $taskRoute='approvals.index'){}
 public function build(): static {
  [$heading,$summary,$route]=match($this->topic){
   'schedule'=>['Your schedule has been updated','HR/Admin has set or changed your schedule. Open My Schedule to check your latest shifts, days off and on-call assignments.','my.schedule'],
   'payroll'=>['Payroll update','There are updates to payroll submissions or approval decisions. Open Payroll to check the current status and any action required.','payroll.index'],
   'results'=>['Your request has an update','There are updates to your leave or attendance request. Sign in to check the decision or any correction requested.','dashboard'],
   'coverage'=>['Leave backup required','A leave request would leave a required roster day without coverage. Open All requests, choose Leave, and nominate an available standby backup.','approvals.index'],
   'monitoring'=>['Request status update','Requests have been submitted or updated. Your Executive access is view only: follow progress and decision history in All requests.','approvals.index'],
   default=>['Requests awaiting your review','There are requests ready for your review or approval. Open Task Review to check the latest queue.',$this->taskRoute],
  };
  $actionLabel=match($this->topic){
   'schedule'=>'Open My Schedule',
   'payroll'=>'Open Payroll',
   'results'=>'Open HRM',
   default=>'Open Task Review',
  };
  $routeParams=in_array($this->topic,['monitoring','coverage'],true) ? ['tab'=>'all'] : [];
  return $this->from('noreply@metrotech.id','Metrotech HRM')->subject('Metrotech HRM · '.$heading)
   ->view('mail.workflow',compact('heading','summary','route','actionLabel','routeParams'));
 }
}
