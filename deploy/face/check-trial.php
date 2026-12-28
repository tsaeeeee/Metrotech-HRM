<?php

// Read-only, run from the Laravel root. Never return identity data or exception messages.
function stopTrial(string $reason): never
{
    file_put_contents('php://stderr', "Pilot check failed ($reason)\n");
    exit(1);
}

$phase = 'bootstrap';
try {
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    if (!$app->environment('local') || !config('attendance.face_pilot')) {
        stopTrial('pilot disabled or wrong environment');
    }
    $account = getenv('HRM_FACE_TRIAL_ACCOUNT');
    if (!is_string($account) || !preg_match('/^[1-9][0-9]*:[1-9][0-9]*$/D', $account)
        || config('attendance.face_trial_account') !== $account) {
        stopTrial('trial configuration missing or stale');
    }
    // End pilot deletes the profile. Verify the configured pair independently of enrollment.
    [$employeeId, $userId] = explode(':', $account);
    $phase = 'employee query';
    $person = App\Models\Employee::find($employeeId);
    if (!$person?->is_active || !App\Domain\Attendance\FacePilot::trialAccount($person)) {
        stopTrial('inactive or unlinked employee');
    }
    $phase = 'user query';
    $user = $person->user;
    if (!$user?->is_active || (string) $user->id !== $userId
        || !$person->work_email || $user->email !== $person->work_email
        || !in_array($user->role, ['employee', 'team_lead'], true)) {
        stopTrial('user status, link, email or role mismatch');
    }
    if (!$app['router']->has('face.trial')) {
        stopTrial('trial route missing');
    }
    $phase = 'profile query';
    $profiles = Illuminate\Support\Facades\DB::table('employee_face_profiles')
        ->limit(2)->get(['employee_id', 'user_id', 'enrolled_at', 'authorized_until']);
    if ($profiles->count() > 1) {
        stopTrial('multiple pilot profiles');
    }
    $profile = $profiles->first();
    if ($profile && ($employeeId !== (string) $profile->employee_id || $userId !== (string) $profile->user_id)) {
        stopTrial('profile belongs to a different account');
    }
    $state = match (true) {
        !$profile => 'EMPTY',
        $profile->enrolled_at !== null => 'ENROLLED',
        $profile->authorized_until > now()->toDateTimeString() => 'PENDING',
        default => 'EXPIRED',
    };
    echo "\nHRM_TRIAL_VERIFIED $state\n";
} catch (Throwable $error) {
    stopTrial($phase.' / '.get_class($error));
}
