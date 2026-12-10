<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
return new class extends Migration {
    public function up(): void {
        Schema::table('payroll_entries', function (Blueprint $t) {
            $t->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['team_id','status']);
        });
        DB::table('payroll_entries')->where('status','!=','draft')->orderBy('id')->chunkById(200,function ($rows) {
            foreach ($rows as $row) {
                $team = DB::table('team_memberships')->where('employee_id',$row->employee_id)->whereNull('ended_at')->value('team_id');
                DB::table('payroll_entries')->where('id',$row->id)->update(['team_id'=>$team,'submitted_by'=>$row->created_by]);
            }
        });
    }
    public function down(): void {
        Schema::table('payroll_entries', function (Blueprint $t) {
            $t->dropIndex(['team_id','status']);
            $t->dropConstrainedForeignId('team_id');
            $t->dropConstrainedForeignId('submitted_by');
        });
    }
};
