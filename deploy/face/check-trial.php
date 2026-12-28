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
    $phase = 'profile query';
    $profiles = Illuminate\Support\Facades\DB::table('employee_face_profiles')
        ->limit(2)->get(['employee_id', 'user_id', 'enrolled_at']);
    if ($profiles->count() !== 1) {
        stopTrial('expected one pilot profile');
    }
    $profile = $profiles->first();
    if (!$profile->enrolled_at) {
        stopTrial('enrollment incomplete');
    }
    if ($account !== $profile->employee_id.':'.$profile->user_id) {
        stopTrial('configured account differs from enrolled profile');
    }
    $phase = 'employee query';
    $person = App\Models\Employee::find($profile->employee_id);
    if (!$person?->is_active || !App\Domain\Attendance\FacePilot::trialAccount($person)) {
        stopTrial('inactive or unlinked employee');
    }
    $phase = 'user query';
    $user = $person->user;
    if (!$user?->is_active || (string) $user->id !== (string) $profile->user_id
        || !$person->work_email || $user->email !== $person->work_email
        || !in_array($user->role, ['employee', 'team_lead'], true)) {
        stopTrial('user status, link, email or role mismatch');
    }
    if (!$app['router']->has('face.trial')) {
        stopTrial('trial route missing');
    }
    echo "\nHRM_TRIAL_VERIFIED\n";
} catch (Throwable $error) {
    stopTrial($phase.' / '.get_class($error));
}
