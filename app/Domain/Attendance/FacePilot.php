<?php

namespace App\Domain\Attendance;

use App\Models\Employee;
use App\Models\ShiftAssignment;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FacePilot
{
    private const MODEL = 'sface-2021dec-yunet-2023mar-v1';
    private const LOG = 'attendance_face_verifications';

    public static function profile(?Employee $person): ?object
    {
        if (!config('attendance.face_pilot') || !$person?->is_active) return null;
        return DB::table('employee_face_profiles')->where('employee_id', $person->id)
            ->where('user_id', $person->user_id)->first(['id', 'enrolled_at', 'authorized_until']);
    }

    public static function active(?Employee $person): bool
    {
        return self::profile($person)?->enrolled_at !== null;
    }

    public static function trialAccount(?Employee $person): bool
    {
        return app()->environment('local', 'testing') && config('attendance.face_pilot')
            && $person?->is_active && $person->user_id
            && config('attendance.face_trial_account') === ($person->id.':'.$person->user_id);
    }

    private function cipher(): Encrypter
    {
        $key = base64_decode((string) config('attendance.face_key'), true);
        if (!$key || strlen($key) !== 32) $this->fail('Face pilot key unavailable. Contact HR.');
        return new Encrypter($key, 'AES-256-GCM');
    }

    public function issue(Request $request, Employee $person, string $purpose, ?ShiftAssignment $shift): array
    {
        $profile = self::profile($person);
        abort_unless($profile && $person->user_id === $request->user()->id, 403);
        if ($purpose === 'enroll') {
            abort_if($profile->enrolled_at || $profile->authorized_until <= now()->toDateTimeString(), 403);
        } elseif ($purpose === 'trial') {
            abort_unless(self::trialAccount($person) && $profile->enrolled_at && !$shift, 403);
        } else {
            abort_unless($profile->enrolled_at && $shift && $shift->employee_id === $person->id, 403);
            $this->checkWindow($person, $shift, $purpose);
        }
        $this->cipher();
        $threshold = config('attendance.face_threshold');
        if ($threshold < 0.36 || $threshold > 1) $this->fail('Invalid face threshold. Contact HR.');
        $id = (string) Str::uuid();
        if ($purpose === 'enroll') {
            $poses = 'C';
            for ($i = 0; $i < 3; $i++) $poses .= random_int(0, 1) ? 'LC' : 'RC';
        } else {
            // Seven identity samples, three guided positions. Randomize the blink as well as the tilt.
            $side = random_int(0, 1) ? 'LL' : 'RR';
            $poses = random_int(0, 1) ? 'CBC'.$side.'CC' : 'CC'.$side.'CBC';
        }
        $agent = $request->userAgent() ?? '';
        DB::table(self::LOG)->insert([
            'id'=>$id, 'user_id'=>$person->user_id, 'employee_id'=>$person->id, 'profile_id'=>$profile->id,
            'purpose'=>$purpose, 'shift_assignment_id'=>$shift?->id, 'poses'=>$poses,
            'session_hash'=>hash('sha256', $request->session()->getId()), 'expires_at'=>now()->addSeconds(60),
            'model_version'=>self::MODEL, 'threshold'=>$threshold, 'created_at'=>now(), 'updated_at'=>now(),
            'device_info'=>str_contains($agent, 'Android') ? 'Android' : (preg_match('/iPhone|iPad/', $agent) ? 'iOS' : 'Other'),
        ]);
        // Keep the original seven enrollment positions in the existing audit column.
        return ['id'=>$id, 'poses'=>self::sequence($purpose, $poses)];
    }

    private static function sequence(string $purpose, string $poses): string
    {
        return $purpose === 'enroll' ? 'CB'.$poses : $poses;
    }

    private function checkWindow(Employee $person, ShiftAssignment $shift, string $purpose): void
    {
        $now = now('UTC');
        $session = \App\Models\AttendanceSession::where('shift_assignment_id', $shift->id)->first();
        if (!$shift->matchesActiveTeam($person->currentMembership()->with('team')->first()?->team)
            || $shift->status !== 'scheduled'
            || ($purpose === 'in' && ($session || $now->lt($shift->starts_at_utc->subHour()) || $now->gt($shift->clockInDeadline())))
            || ($purpose === 'out' && ($session?->status !== 'open' || $now->gt($shift->clockOutDeadline())))) {
            $this->fail('Shift unavailable. Return to My Attendance to check the roster or request a correction.');
        }
    }

    public function verify(Request $request, Employee $person, string $purpose, ?ShiftAssignment $shift): string
    {
        $data = $request->validate([
            'challenge'=>['required','uuid'], 'frames'=>['required','array','list','size:'.($purpose === 'enroll' ? 9 : 7)],
            'frames.*'=>['required','file','mimes:jpg,jpeg','max:290','dimensions:min_width=200,min_height=200,max_width=960,max_height=960'],
        ]);
        $profile = self::profile($person);
        abort_unless($profile && $person->user_id === $request->user()->id, 403);
        if ($purpose === 'trial') {
            abort_unless(self::trialAccount($person) && $profile->enrolled_at && !$shift, 403);
        }
        if ($shift) $this->checkWindow($person, $shift, $purpose);
        $id = $data['challenge'];
        $claimed = DB::table(self::LOG)->where('id', $id)->where('profile_id', $profile->id)
            ->where('user_id', $person->user_id)->where('employee_id', $person->id)
            ->where('session_hash', hash('sha256', $request->session()->getId()))
            ->where('purpose', $purpose)->where('shift_assignment_id', $shift?->id)
            ->where('model_version', self::MODEL)->whereNull('consumed_at')->where('expires_at','>',now())
            ->update(['consumed_at'=>now(), 'session_hash'=>null, 'result'=>'processing']);
        if (!$claimed) $this->fail('Expired or invalid face check. Try again.');
        $attempt = DB::table(self::LOG)->find($id);
        $log = DB::table(self::LOG)->where('id',$id);
        try {
            $client = Http::connectTimeout(2)->timeout(12)->withoutRedirecting()->withHeaders(['X-Poses'=>self::sequence($purpose, $attempt->poses)]);
            foreach ($data['frames'] as $i=>$file) {
                $client->attach('frame'.$i, file_get_contents($file->getRealPath()), 'frame.jpg');
            }
            $response = $client->post('http://face:8090/verify');
            if ($response->status() === 422) {
                $log->update(['result'=>'retry', 'liveness_passed'=>false]);
                $this->fail('Use even lighting, keep one face in view and follow each tilt. Try again or contact HR.');
            }
            $vectors = $response->json('vectors');
            if (!$response->ok() || $response->json('model') !== self::MODEL || !is_array($vectors)
                || !array_is_list($vectors) || count($vectors) !== count($data['frames']) || $response->json('screened') !== true) throw new \UnexpectedValueException();
            $vectors = array_map($this->unit(...), $vectors);
            $cipher = $this->cipher();
            $enroll = $purpose === 'enroll';
            if ($enroll) {
                $reference = $vectors[2];
            } else {
                $stored = DB::table('employee_face_profiles')->where('id',$profile->id)
                    ->where('model_version', self::MODEL)->value('embedding_encrypted');
                $reference = $this->unit(array_values(unpack('g*', $cipher->decryptString($stored))));
            }
            $score = 1.0;
            foreach ($vectors as $vector) {
                $score = min($score, array_sum(array_map(fn ($x,$y) => $x*$y, $reference, $vector)));
            }
            $log->update(['similarity_score'=>$score,'liveness_passed'=>true,'verified_at'=>now(),'result'=>'mismatch']);
            if ($score < max($attempt->threshold, config('attendance.face_threshold'))) {
                $this->fail('Face not matched. Try again or ask HR for assistance.');
            }
            if ($enroll) {
                $mean = $this->unit(array_map(fn (...$parts) => array_sum($parts), ...array_slice($vectors, 2)));
                DB::transaction(function () use ($profile,$cipher,$mean,$log,$attempt,$person) {
                    $saved = DB::table('employee_face_profiles')->where('id',$profile->id)
                        ->where('user_id',$person->user_id)->whereNull('enrolled_at')->where('authorized_until','>',now())
                        ->update(['enrolled_at'=>now(),'model_version'=>self::MODEL,'updated_at'=>now(),
                            'embedding_encrypted'=>$cipher->encryptString(pack('g*', ...$mean))]);
                    if (!$saved || $attempt->expires_at <= now()->toDateTimeString()) $this->fail('Enrollment expired. Contact HR.');
                    $log->update(['result'=>'enrolled']);
                });
            } elseif ($purpose === 'trial') {
                if ($attempt->expires_at <= now()->toDateTimeString() || self::profile($person)?->id !== $profile->id) {
                    $log->update(['result'=>'expired']);
                    $this->fail('Test expired. Start a new test.');
                }
                $log->update(['result'=>'trial_passed']);
            } else {
                $log->update(['result'=>'verified']);
            }
            return $id;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $log->update(['result'=>'unavailable']);
            $this->fail('Face service unavailable. Retry or contact HR to end the pilot and use photo attendance.');
        }
    }

    // Called inside AttendanceRecorder's transaction after the normal shift and GPS checks.
    public static function link(string $id, Employee $person, int $shift, string $type, int $punch): void
    {
        $ok = DB::table(self::LOG)->where('id',$id)->where('profile_id',self::profile($person)?->id)
            ->where('employee_id',$person->id)->where('user_id',$person->user_id)
            ->where('shift_assignment_id',$shift)->where('purpose',$type)->where('result','verified')
            ->where('expires_at','>',now())->whereNull('attendance_punch_id')
            ->update(['attendance_punch_id'=>$punch,'result'=>'recorded','updated_at'=>now()]);
        if (!$ok) throw ValidationException::withMessages(['face'=>'Face check changed. Please retry.']);
    }

    private function unit(array $vector): array
    {
        if (count($vector) !== 128 || !array_is_list($vector)) throw new \UnexpectedValueException();
        $sum = 0;
        foreach ($vector as $x) {
            if ((!is_float($x) && !is_int($x)) || !is_finite($x)) throw new \UnexpectedValueException();
            $sum += $x*$x;
        }
        if ($sum < 1e-10 || !is_finite($sum)) throw new \UnexpectedValueException();
        return array_map(fn ($x) => $x/sqrt($sum), $vector);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['face'=>$message]);
    }
}
