<?php

namespace App\Jobs;

use App\Mail\{AccountActivation, HrmMailer};
use App\Models\EmployeeAccessInvitation;
use Illuminate\Contracts\Queue\{ShouldQueue, ShouldBeEncrypted};
use Illuminate\Support\Facades\{DB, Mail};

class SendActivationEmail implements ShouldQueue, ShouldBeEncrypted
{
    public int $tries = 1;
    public int $timeout = 60;
    public bool $failOnTimeout = true;

    public function __construct(public int $userId, public string $token, public string $email) {}

    public function handle(): void
    {
        $hash = hash('sha256', $this->token);
        $invite = DB::transaction(function () use ($hash) {
            $invite = EmployeeAccessInvitation::with('user.employee')->where('user_id', $this->userId)
                ->where('token_hash', $hash)->lockForUpdate()->first();
            if (!$invite || $invite->delivery_status !== 'queued') return null;
            $user = $invite->user;
            if ($invite->used_at || $invite->expires_at->isPast() || !$user || $user->is_active
                || !$user->employee?->is_active || $user->email !== $this->email) {
                $invite->update(['delivery_status'=>'skipped', 'delivery_updated_at'=>now()]);
                return null;
            }
            if (!in_array(config('mail.default'), ['gateway', 'smtp'], true)) {
                $invite->update(['delivery_status'=>'configuration_required', 'delivery_updated_at'=>now()]);
                return null;
            }
            $invite->update(['delivery_status'=>'sending', 'delivery_updated_at'=>now()]);
            return $invite;
        });
        if (!$invite) return;
        $status = 'sent';
        try {
            HrmMailer::configure('account-activation');
            Mail::mailer('account-activation')->to($this->email)->send(new AccountActivation(
                $invite->user->name, route('access.activate.show', ['token'=>$this->token])));
        } catch (\Throwable) {
            // A timeout may occur after Gmail accepted the message. Do not blindly retry.
            $status = 'uncertain';
        }
        EmployeeAccessInvitation::where('user_id', $this->userId)->where('token_hash', $hash)
            ->where('delivery_status', 'sending')->update(['delivery_status'=>$status, 'delivery_updated_at'=>now()]);
    }
    public function failed(?\Throwable $error): void
    {
        EmployeeAccessInvitation::where('user_id', $this->userId)->where('token_hash', hash('sha256', $this->token))
            ->whereIn('delivery_status', ['queued', 'sending'])
            ->update(['delivery_status'=>'uncertain', 'delivery_updated_at'=>now()]);
    }

}
