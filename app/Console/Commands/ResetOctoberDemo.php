<?php

namespace App\Console\Commands;

use App\Domain\Maintenance\{OctoberDemoData, ResetHrmData};
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ResetOctoberDemo extends Command
{
    protected $signature = 'hrm:demo-reset {--execute : Back up, clear non-admin data, and install the October 2026 demo}';
    protected $description = 'Preview the October demo reset; apply using deploy/demo-reset.sh --execute.';

    public function handle(ResetHrmData $reset, OctoberDemoData $demo): int
    {
        $backup=null; $evidence=null; $photo=null; $archived=false; $committed=false; $createdEvidence=false;
        try {
            $preview=$reset->inspect();
            $demo->preflight();
            $this->table(['Preserved HR/Admin ID','Email','Active'], $preview['admins']->map(fn($u)=>[$u->id,$u->email,$u->is_active ? 'yes' : 'no'])->all());
            $this->table(['Existing data to clear','Rows'], collect($preview['counts'])->map(fn($count,$table)=>[$table,$count])->values()->all());
            $this->table(['Demo login','Role','Employee ID'],array_map(fn($a)=>[$a['email'],$a['role'],$a['number'] ?? '—'],OctoberDemoData::ACCOUNTS));
            if (!$this->option('execute')) {
                $this->info('Preview only. Nothing changed. Use bash deploy/demo-reset.sh --execute to apply.');
                return self::SUCCESS;
            }
            if (!app()->isDownForMaintenance()) throw new RuntimeException('Maintenance mode is required. Use deploy/demo-reset.sh --execute.');
            if (DB::connection()->transactionLevel()!==0) throw new RuntimeException('Cannot back up inside a database transaction.');
            $root=rtrim((string)config('filesystems.disks.local.root'),'/');
            if (config('filesystems.disks.local.driver')!=='local' || !$root || realpath($root)!==realpath(storage_path('app/private'))) {
                throw new RuntimeException('Unexpected private storage configuration; nothing changed.');
            }
            $evidence=$root.'/attendance';
            if (is_link($evidence) || (file_exists($evidence) && !is_dir($evidence))) throw new RuntimeException('Unexpected attendance evidence path.');
            $oldMask=umask(0077);
            try {
                $backup=storage_path('backups/demo-reset-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)));
                if (!mkdir($backup,0700,true)) throw new RuntimeException('Cannot create private backup directory.');
                $database=$backup.'/database.sqlite'; $pdo=DB::connection()->getPdo();
                $pdo->exec('VACUUM INTO '.$pdo->quote($database)); chmod($database,0600);
                $check=new \PDO('sqlite:'.$database);
                if ($check->query('PRAGMA integrity_check')->fetchColumn()!=='ok') throw new RuntimeException('Backup integrity check failed.');
                $check=null;
                $manifest=['scenario'=>'October 2026 demo','created_at'=>now()->toIso8601String(),
                    'admin_ids'=>$preview['admins']->pluck('id')->all(),'previous_counts'=>$preview['counts']];
                $this->writePrivate($backup.'/manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
                $password='Demo!'.bin2hex(random_bytes(12));
                $access="October 2026 DEMO accounts\nPassword for NEW demo accounts only: {$password}\n\n";
                foreach (OctoberDemoData::ACCOUNTS as $account) $access.=$account['email'].' | '.$account['role'].' | '.($account['number'] ?? '-')."\n";
                $access.="\nExisting HR/Admin passwords are unchanged. No mail is sent by this reset.\n";
                $this->writePrivate($backup.'/demo-access.txt',$access);
                $this->info('Verified backup: '.$backup);
                if (is_dir($evidence)) {
                    if (!rename($evidence,$backup.'/attendance')) throw new RuntimeException('Cannot archive attendance evidence. Database unchanged.');
                    $archived=true;
                }
                if (!mkdir($evidence,0700)) throw new RuntimeException('Cannot create demo evidence directory.');
                $createdEvidence=true;
                $relative='attendance/demo-'.bin2hex(random_bytes(8)).'.jpg'; $photo=$root.'/'.$relative;
                $image=imagecreatetruecolor(640,360);
                try {
                    $navy=imagecolorallocate($image,23,43,70); $white=imagecolorallocate($image,255,255,255);
                    imagefill($image,0,0,$navy);
                    imagestring($image,5,38,100,'METROTECH HRM - DEMO EVIDENCE',$white);
                    imagestring($image,4,38,150,'October 2026 presentation data',$white);
                    imagestring($image,4,38,190,'Synthetic image and GPS. Not a real attendance capture.',$white);
                    if (!imagejpeg($image,$photo,85)) throw new RuntimeException('Cannot generate demo attendance evidence.');
                } finally { imagedestroy($image); }
                chmod($photo,0600);
                $hash=hash_file('sha256',$photo);
                $result=DB::transaction(function () use ($reset,$demo,$password,$relative,$hash) {
                    $reset->clear();
                    $admin=User::where('role','hr_admin')->where('is_active',true)->orderBy('id')->firstOrFail();
                    return $demo->seed($admin,$password,$relative,$hash);
                });
                $committed=true;
            } finally { umask($oldMask); }

            $this->info('October demo ready. Existing HR/Admin accounts and passwords preserved.');
            $this->line("Employees: {$result['employees']} | Shifts: {$result['shifts']} | Attendance sessions: {$result['sessions']} | Punches: {$result['punches']}");
            $this->table(['Employee','Payroll reference','Status','Net pay (IDR)'],array_map(fn($p)=>[$p['employee'],$p['reference'],$p['status'],number_format($p['net'])],$result['payrolls']));
            $this->line('NEW demo accounts password: '.$password);
            $this->line('Private credential copy: '.$backup.'/demo-access.txt');
            $this->line('No emails sent. Only tsabit@metrotech.id is a real demo inbox; other demo addresses are intentionally non-deliverable.');
            return self::SUCCESS;
        } catch (Throwable $error) {
            if (!$committed) {
                if ($photo && is_file($photo)) unlink($photo);
                if ($createdEvidence && is_dir($evidence)) @rmdir($evidence);
                if ($archived && !rename($backup.'/attendance',$evidence)) {
                    $this->error('Restore evidence manually from '.$backup.'/attendance before restarting HRM.');
                }
            }
            $this->error($error instanceof \Illuminate\Validation\ValidationException
                ? implode(' ', $error->validator->errors()->all())
                : ($error instanceof RuntimeException && !($error instanceof \Illuminate\Database\QueryException)
                    ? $error->getMessage() : 'Demo reset failed ('.get_class($error).'). Database transaction was not partially applied.'));
            return self::FAILURE;
        }
    }

    private function writePrivate(string $path, string $contents): void
    {
        if (file_put_contents($path,$contents)===false) throw new RuntimeException('Cannot write private reset metadata.');
        chmod($path,0600);
    }
}
