<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccessAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Mail, Password};
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['q'=>['nullable','string','max:120']]);
        $users=User::query()->when($data['q'] ?? null,fn ($q,$term)=>$q->where(fn ($q)=>$q->where('name','like','%'.$term.'%')->orWhere('email','like','%'.$term.'%')))
            ->orderBy('name')->paginate(20)->withQueryString();
        return response()->view('access.passwords',compact('users'))->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function issue(Request $request, User $user)
    {
        $data=$request->validate(['current_password'=>['required','current_password'],'send_email'=>['nullable','boolean']]);
        // The existing password is never revealed or replaced by a shared default.
        $token=Password::broker()->createToken($user);
        $url=route('password.reset',['token'=>$token,'email'=>$user->email]);
        AccessAudit::record($user,'password_reset_requested');
        $message='Reset link created. It expires in 60 minutes and replaces previous reset links.';
        if ($data['send_email'] ?? false) {
            try {
                \App\Mail\HrmMailer::configure('account-reset');
                Mail::mailer('account-reset')->to($user->email)->send(new \App\Mail\AccountPasswordReset($user->name,$url));
                $message.=' Reset email sent.';
            } catch (\Throwable $e) {
                $message.=' Email delivery could not be confirmed. Check the inbox before retrying, or share this link privately.';
            }
        }
        return redirect()->route('access.passwords')->with('success',$message)->with('password_reset_url',$url)
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function show(Request $request, string $token)
    {
        $data=$request->validate(['email'=>['required','email','max:255']]);
        $user=User::where('email',$data['email'])->first();
        abort_unless($user && Password::broker()->tokenExists($user,$token),404);
        return response()->view('auth.reset-password',['email'=>$data['email'],'token'=>$token])
            ->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
    }
    public function reset(Request $request)
    {
        $data=$request->validate(['email'=>['required','email','max:255'],'token'=>['required','string','max:255'],
            'password'=>['required','confirmed',PasswordRule::min(12)->mixedCase()->numbers()]]);
        DB::transaction(function () use ($data) {
            $user=User::where('email',$data['email'])->lockForUpdate()->first();
            if (!$user || !Password::broker()->tokenExists($user,$data['token']))
                throw ValidationException::withMessages(['email'=>'This reset link is invalid or expired. Ask HR for a new link.']);
            $user->password=$data['password']; $user->remember_token=null; $user->save();
            DB::table('sessions')->where('user_id',$user->id)->delete();
            DB::table('employee_access_invitations')->where('user_id',$user->id)->update(['used_at'=>now()]);
            Password::broker()->deleteToken($user);
            AccessAudit::record($user,'password_reset_completed');
        });
        // Never sign the recipient in under another user's existing browser session.
        if ($request->user() && strcasecmp($request->user()->email,$data['email'])===0) {
            \Illuminate\Support\Facades\Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        }
        return redirect()->route('login')->with('success','Password updated. Sign in with your new password. Disabled accounts remain disabled.');
    }
}
