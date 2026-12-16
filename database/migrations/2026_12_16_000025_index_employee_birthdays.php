<?php

use App\Domain\Calendar\Birthdays;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('birthday_token', 64)->nullable()->index();
            $table->boolean('share_birthday')->default(true);
        });

        DB::table('employees')->select('id', 'ktp_number')->whereNotNull('ktp_number')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    try {
                        $token = Birthdays::token(Crypt::decryptString($row->ktp_number));
                    } catch (DecryptException) {
                        continue; // A damaged legacy value must not block the rest of the directory.
                    }
                    if ($token !== null) {
                        DB::table('employees')->where('id', $row->id)->update(['birthday_token' => $token]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['birthday_token']);
            $table->dropColumn(['birthday_token', 'share_birthday']);
        });
    }
};
