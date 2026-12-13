<?php

namespace App\Console\Commands;

use App\Models\{Department, Employee, Position, Team, User};
use App\Support\{EmployeeProfile, MasterAudit};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Validator};

final class ImportEmployeeProfiles extends Command
{
    protected $signature = 'hrm:import-employees
        {--map=* : Source title=Division|Department|Position|Team (empty team allowed)}
        {--create-positions : Create missing positions only under the specified active department}
        {--expect= : Require this many rows}
        {--apply : Commit after checking the entire batch; default is a rollback preview}';

    protected $description = 'Read employee profiles from stdin (10-column TSV or Markdown); never provision accounts or send invitations';

    public function handle(): int
    {
        try {
            $counts = $this->import(file_get_contents('php://stdin'), $this->option('map'),
                (bool) $this->option('create-positions'), (int) $this->option('expect'), (bool) $this->option('apply'));
        } catch (\DomainException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (\Throwable $e) {
            // Do not print or log SQL bindings, input rows or personal details.
            $this->error('Import failed ('.class_basename($e).'). Check the schema and master data.');
            return self::FAILURE;
        }

        $this->info(($this->option('apply') ? 'Committed' : 'Preview only').": {$counts['new']} new, {$counts['existing']} unchanged, {$counts['positions']} new positions. No logins or invitations created.");
        return self::SUCCESS;
    }

    public function import(string $input, array $maps, bool $createPositions, int $expected, bool $apply): array
    {
        $assignments = [];
        foreach ($maps as $map) {
            [$title, $target] = array_pad(explode('=', $map, 2), 2, '');
            $parts = array_map('trim', explode('|', $target));
            if (count($parts) !== 4 || in_array('', array_slice($parts, 0, 3), true) || !$title || isset($assignments[$title])) {
                throw new \DomainException('Invalid or duplicate title mapping.');
            }
            $assignments[$title] = $parts;
        }

        $rows = $this->rows($input);
        if (!$rows || ($expected && count($rows) !== $expected)) {
            throw new \DomainException('Unexpected employee count: '.count($rows).'. Check the pasted table.');
        }

        DB::beginTransaction();
        try {
            $counts = ['new'=>0, 'existing'=>0, 'positions'=>0];
            $seen = [];
            foreach ($rows as $i => $row) {
                $at = 'Row '.($i + 1).': ';
                [, $number, $name, $title, $ktp, $year, $phone, $emergency, $email, $region] = $row;
                $number = strtoupper($number);
                $email = strtolower($email);
                $title = preg_replace('/\s+/', ' ', preg_replace('~<br\s*/?>~i', ' ', $title));
                if (!isset($assignments[$title])) throw new \DomainException($at.'unmapped position.');
                [$division, $department, $position, $teamName] = $assignments[$title];

                [$contact, $emergencyPhone] = array_pad(preg_split('/\s+[-–—]\s+/u', $emergency, 2), 2, '');
                $data = array_map(fn ($value) => $value === '' ? null : $value, [
                    'employee_number'=>$number, 'full_name'=>$name, 'work_email'=>$email,
                    'ktp_number'=>$ktp, 'joining_year'=>$year, 'phone_number'=>$phone,
                    'emergency_contact'=>$contact, 'emergency_phone'=>$emergencyPhone, 'region'=>$region,
                ]);
                $validator = Validator::make($data, [
                    ...EmployeeProfile::rules(),
                    'employee_number'=>['required','max:32','regex:/^[A-Z0-9_-]+$/'],
                    'full_name'=>['required','min:2','max:120'],
                    'work_email'=>['required','email','max:255'],
                ]);
                if ($validator->fails()) throw new \DomainException($at.'check '.implode(', ', $validator->errors()->keys()));
                foreach (['employee_number','work_email','ktp_number'] as $key) {
                    if ($data[$key] === null) continue;
                    if (isset($seen[$key][$data[$key]])) throw new \DomainException($at.'duplicate '.$key);
                    $seen[$key][$data[$key]] = true;
                }

                $dept = Department::where('name', $department)->where('is_active', true)
                    ->whereHas('division', fn ($q) => $q->where('name', $division)->where('is_active', true))->first();
                if (!$dept) throw new \DomainException($at.'check division and department.');
                $job = Position::where('department_id', $dept->id)->whereRaw('lower(name) = lower(?)', [$position])->first();
                if (!$job && $createPositions && mb_strlen($position) >= 2 && mb_strlen($position) <= 120) {
                    $job = Position::create(['name'=>$position, 'department_id'=>$dept->id, 'is_active'=>true]);
                    MasterAudit::record($job, 'created');
                    $counts['positions']++;
                }
                if (!$job?->is_active || $job->division_id != $dept->division_id) {
                    throw new \DomainException($at.'check position.');
                }
                $team = null;
                if ($teamName !== '') {
                    $teams = Team::where('name', $teamName)->where('is_active', true)->get();
                    if ($teams->count() !== 1) throw new \DomainException($at.'team missing or ambiguous.');
                    $team = $teams->first();
                }

                $data['position_id'] = $job->id;
                $matches = Employee::whereRaw('upper(employee_number) = ?', [$number])
                    ->orWhereRaw('lower(work_email) = ?', [$email])->get();
                if (User::whereRaw('lower(email) = ?', [$email])->exists() || $matches->count() > 1) {
                    throw new \DomainException($at.'existing login or identity conflict.');
                }
                if ($existing = $matches->first()) {
                    if (!$existing->activation_deferred || !$existing->is_active || $existing->user_id ||
                        $existing->currentMembership?->team_id != $team?->id) {
                        throw new \DomainException($at.'profile or team conflict.');
                    }
                    foreach ($data as $key => $value) {
                        if ((string) $existing->$key !== (string) $value) {
                            throw new \DomainException($at.'existing profile differs: '.$key);
                        }
                    }
                    $counts['existing']++;
                    continue;
                }
                $employee = new Employee([...$data, 'is_active'=>true]);
                $employee->activation_deferred = true;
                $employee->save();
                MasterAudit::record($employee, 'created');
                if ($team) {
                    $membership = $employee->memberships()->create(['team_id'=>$team->id,'started_at'=>now()]);
                    MasterAudit::record($membership, 'created');
                }
                $counts['new']++;
            }

            if ($apply) DB::commit();
            else DB::rollBack();
            return $counts;
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }
    }

    private function rows(string $input): array
    {
        $input = trim(str_replace(["\r\n", "\r"], "\n", $input), " \n");
        $markdown = str_starts_with($input, '|');
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, $input);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, $markdown ? '|' : "\t", '"', '')) !== false) {
            if ($row === [null]) continue;
            if ($markdown) {
                if (trim((string) $row[0]) !== '' || trim((string) end($row)) !== '') {
                    throw new \DomainException('Incomplete Markdown table.');
                }
                $row = array_slice($row, 1, -1);
            }
            $row = array_map(fn ($v) => trim((string) $v), $row);
            if (count($row) !== 10) throw new \DomainException('Expected 10 columns per row.');
            if (!$rows && (strtolower(trim($row[0], '*. ')) === 'no' || preg_match('/^:?-+:?$/', $row[0]))) continue;
            if (!ctype_digit($row[0])) throw new \DomainException('Expected a numeric first column.');
            $rows[] = $row;
        }
        fclose($stream);
        return $rows;
    }
}
