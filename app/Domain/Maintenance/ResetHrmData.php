<?php

namespace App\Domain\Maintenance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ResetHrmData
{
    // Children first: keep foreign-key enforcement enabled throughout the reset.
    public const TABLES = [
        'calendar_events', 'calendar_notes', 'calendar_connections', 'calendar_holidays', 'calendar_holiday_syncs',
        'workflow_mail', 'jobs', 'job_batches', 'failed_jobs',
        'attendance_activities','attendance_cases','payroll_events', 'payroll_entries', 'workflow_events', 'timesheet_corrections',
        'weekly_timesheets', 'leave_backups', 'leave_requests', 'leave_allowances', 'leave_case_allowances',
        'attendance_face_verifications', 'employee_face_profiles', 'attendance_punches', 'attendance_sessions', 'roster_day_marks', 'shift_assignments',
        'team_memberships', 'team_lead_assignments', 'employee_access_invitations',
        'dashboard_notes', 'master_audit_logs', 'employees', 'teams', 'shift_templates',
        'worksites', 'positions', 'departments', 'divisions', 'sessions', 'password_reset_tokens',
        'cache', 'cache_locks',
    ];

    public function inspect(): array
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('This reset supports the isolated HRM SQLite database only.');
        }
        $tables = array_column(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
        $unknown = array_diff($tables, [...self::TABLES, 'users', 'migrations']);
        if ($unknown) throw new RuntimeException('Unrecognized tables; reset stopped: '.implode(', ', $unknown));
        if (!in_array('users', $tables, true) || !Schema::hasColumn('users', 'role')) {
            throw new RuntimeException('HRM user schema is missing. Nothing changed.');
        }
        $admins = DB::table('users')->where('role', 'hr_admin')->orderBy('id')->get(['id', 'email', 'is_active']);
        if (!$admins->contains(fn ($admin) => (bool) $admin->is_active)) {
            throw new RuntimeException('At least one active HR/Admin must exist. Nothing changed.');
        }
        $counts = [];
        foreach (self::TABLES as $table) {
            if (in_array($table, $tables, true)) $counts[$table] = DB::table($table)->count();
        }
        $counts['users (non-admin)'] = DB::table('users')->where('role', '!=', 'hr_admin')->count();
        return ['admins' => $admins, 'counts' => $counts];
    }

    public function clear(): void
    {
        DB::transaction(function (): void {
            $before = $this->inspect();
            foreach (self::TABLES as $table) {
                if (array_key_exists($table, $before['counts'])) DB::table($table)->delete();
            }
            DB::table('users')->where('role', '!=', 'hr_admin')->delete();
            // Passwords and IDs remain unchanged; invalidate old remember-me cookies.
            DB::table('users')->where('role', 'hr_admin')->update(['remember_token' => null]);
            $after = $this->inspect();
            if (array_sum($after['counts']) !== 0 || $after['admins']->pluck('id')->all() !== $before['admins']->pluck('id')->all()) {
                throw new RuntimeException('Reset verification failed; database changes rolled back.');
            }
            if (DB::select('PRAGMA foreign_key_check')) throw new RuntimeException('Foreign-key verification failed.');
            // Do not recycle IDs: old links and captured job payloads must not refer to new records.
        });
    }
}

