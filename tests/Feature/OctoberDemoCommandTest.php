<?php

namespace Tests\Feature;

use App\Models\{AttendancePunch, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Artisan, DB, File, Hash};
use Tests\TestCase;

class OctoberDemoCommandTest extends TestCase
{
    private string $demoRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-31 12:00','Asia/Jakarta'));
        $this->demoRoot=sys_get_temp_dir().'/hrm-demo-command-'.bin2hex(random_bytes(8));
        mkdir($this->demoRoot.'/app/private/attendance',0700,true);
        mkdir($this->demoRoot.'/framework/views',0700,true);
        file_put_contents($this->demoRoot.'/app/private/attendance/old.jpg','old-evidence');
        touch($this->demoRoot.'/live.sqlite');
        $this->app->useStoragePath($this->demoRoot);
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>$this->demoRoot.'/live.sqlite',
            'database.connections.sqlite.foreign_key_constraints'=>true,
            'filesystems.disks.local.root'=>$this->demoRoot.'/app/private','filesystems.disks.local.driver'=>'local',
            'cache.default'=>'array','session.driver'=>'array','app.maintenance.driver'=>'file']);
        DB::purge('sqlite'); Artisan::call('migrate',['--force'=>true]);
    }
    protected function tearDown(): void
    {
        $this->travelBack(); DB::disconnect('sqlite');
        File::deleteDirectory($this->demoRoot);
        parent::tearDown();
    }
    private function admin(): User { return User::factory()->create(['role'=>'hr_admin','is_active'=>true]); }

    public function test_preview_and_maintenance_guard_do_not_modify_existing_data(): void
    {
        $admin=$this->admin(); $employee=User::factory()->create(['role'=>'employee']);
        $this->assertSame(0,Artisan::call('hrm:demo-reset'));
        $this->assertStringContainsString('Preview only',Artisan::output());
        $this->assertSame(1,Artisan::call('hrm:demo-reset',['--execute'=>true]));
        $this->assertStringContainsString('Maintenance mode',Artisan::output());
        $this->assertSame(2,User::count());
        $this->assertFileExists($this->demoRoot.'/app/private/attendance/old.jpg');
        $this->assertSame([],glob($this->demoRoot.'/backups/*'));
    }

    public function test_execute_verifies_backup_archives_photos_and_preserves_admin_password(): void
    {
        $admin=$this->admin(); $old=User::factory()->create(['role'=>'employee']); $hash=$admin->password;
        Artisan::call('down');
        $status=Artisan::call('hrm:demo-reset',['--execute'=>true]);
        $output=Artisan::output();
        $this->assertSame(0,$status,$output);
        $backup=glob($this->demoRoot.'/backups/demo-reset-*')[0];
        $pdo=new \PDO('sqlite:'.$backup.'/database.sqlite');
        $this->assertSame('ok',$pdo->query('PRAGMA integrity_check')->fetchColumn());
        $this->assertSame(2,(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $pdo=null;
        $this->assertSame('old-evidence',file_get_contents($backup.'/attendance/old.jpg'));
        $this->assertFileDoesNotExist($this->demoRoot.'/app/private/attendance/old.jpg');
        $this->assertSame($hash,$admin->fresh()->password);
        $this->assertDatabaseMissing('users',['id'=>$old->id]);
        $this->assertSame(7,User::count());
        $this->assertSame(1,preg_match('/NEW demo accounts password: (\S+)/',$output,$matches));
        $this->assertTrue(Hash::check($matches[1],User::where('email','tsabit@metrotech.id')->sole()->password));
        $this->assertSame(0600,fileperms($backup.'/demo-access.txt') & 0777);
        $this->assertSame(0600,fileperms($backup.'/database.sqlite') & 0777);
        $punch=AttendancePunch::firstOrFail();
        $path=$this->demoRoot.'/app/private/'.$punch->evidence_private_path;
        $this->assertSame('image/jpeg',getimagesize($path)['mime']);
        $this->assertSame($punch->evidence_sha256,hash_file('sha256',$path));
        $this->assertSame([],DB::select('PRAGMA foreign_key_check'));
        $this->assertTrue(app()->isDownForMaintenance());
    }

    public function test_seed_failure_rolls_back_the_reset_and_restores_original_evidence(): void
    {
        $admin=$this->admin(); $old=User::factory()->create(['role'=>'employee']);
        DB::statement("CREATE TRIGGER stop_demo_insert BEFORE INSERT ON users BEGIN SELECT RAISE(ABORT, 'injected demo failure'); END");
        Artisan::call('down');
        $this->assertSame(1,Artisan::call('hrm:demo-reset',['--execute'=>true]));
        $this->assertSame(2,User::count());
        $this->assertDatabaseHas('users',['id'=>$old->id,'email'=>$old->email]);
        $this->assertSame('old-evidence',file_get_contents($this->demoRoot.'/app/private/attendance/old.jpg'));
        $this->assertCount(1,glob($this->demoRoot.'/app/private/attendance/*'));
        $this->assertDatabaseCount('employees',0);
        $this->assertCount(1,glob($this->demoRoot.'/backups/demo-reset-*/database.sqlite'));
    }
}
