<?php

namespace App\Console\Commands;

use App\Domain\Attendance\AttendanceEvidence;
use App\Models\AttendancePunch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAttendanceEvidence extends Command
{
    protected $signature = 'hrm:prune-attendance-evidence {--dry-run : Count eligible evidence without deleting}';
    protected $description = 'Delete private attendance photos older than 30 days, retaining metadata and audit hashes.';

    public function handle(AttendanceEvidence $evidence): int
    {
        if (!$this->option('dry-run')) {
            $lock = \Illuminate\Support\Facades\Cache::lock('attendance:prune-photos', 1800);
            if (!$lock->get()) return self::SUCCESS;
        }
        try {
            return $this->prune($evidence);
        } finally {
            if (isset($lock)) $lock->release();
        }
    }

    private function prune(AttendanceEvidence $evidence): int
    {
        $cutoff = now('UTC')->subDays(30);
        $count = 0;

        AttendancePunch::query()
            ->where('recorded_at_utc', '<', $cutoff)
            ->where('evidence_type', 'photo')->where('evidence_private_path', 'like', 'attendance/%')
            ->orderBy('id')->chunkById(100, function ($punches) use ($evidence, &$count): void {
                foreach ($punches as $punch) {
                    if (!$this->option('dry-run')) {
                        // Deletion is idempotent; if DB update fails, next run can repeat.
                        $evidence->delete($punch->evidence_private_path);
                        DB::table('attendance_punches')->where('id', $punch->id)
                            ->update(['evidence_private_path' => 'expired']);
                    }
                    $count++;
                }
            });

        $this->info($this->option('dry-run')
            ? "Eligible photos for deletion: $count"
            : "Private photos pruned: $count");

        return self::SUCCESS;
    }
}
