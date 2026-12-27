<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
final class AccountSecurityController extends Controller {
    public function notice(Request $request){
        return view('portal.account-security',['verified'=>$request->user()->hasVerifiedEmail()]);
    }
    public function resend(Request $request){
        if(!$request->user()->hasVerifiedEmail()){
            try{$request->user()->sendEmailVerificationNotification();}
            catch(\Throwable){return back()->with('status','Unable to send verification email. Contact support.');}
        }
        return back()->with('status','If verification is needed, a link has been sent.');
    }
    public function verify(EmailVerificationRequest $request){
        $request->fulfill();
        $user=$request->user();
        if($user->role==='owner'&&\App\Portal\LaunchOffer::request((int)$user->organization_id,$user->email)){
            \App\Portal\PlatformAdmin::notifyOfferRequest((int)$user->organization_id);
            return redirect()->route('account.security')->with('status','Email verified. Your launch offer request is in: we check each request and usually confirm within a day.');
        }
        return redirect()->route('account.security')->with('status','Email verified.');
    }
    public function forgot(Request $request){
        $data=$request->validate(['email'=>['required','email','max:255']]);
        try{Password::sendResetLink(['email'=>$data['email'],'is_active'=>true]);}catch(\Throwable){}
        return back()->with('status','If an eligible account exists, a reset link has been sent.');
    }
    public function resetForm(Request $request,string $token){
        return response()->view('portal.password-reset',['token'=>$token,'email'=>$request->query('email','')])
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function reset(Request $request){
        $data=$request->validate(['token'=>['required','string','max:255'],'email'=>['required','email','max:255'],
            'password'=>['required','confirmed','max:72',PasswordRule::min(12)]]);
        $status=Password::reset($data+['is_active'=>true],function(User $user,string $password){
            $user->forceFill(['password'=>$password,'remember_token'=>Str::random(60)])->save();
            $this->revokeDatabaseSessions($user->id);
            event(new PasswordReset($user));
        });
        if($status!==Password::PASSWORD_RESET){return back()->withErrors(['email'=>'Reset link is invalid or expired.'])->onlyInput('email');}
        return redirect()->route('login')->with('status','Password reset. Sign in with your new password.');
    }
    private function revokeDatabaseSessions(int $userId): void{
        if(config('session.driver')==='database'){
            DB::connection(config('session.connection'))->table(config('session.table','sessions'))->where('user_id',$userId)->delete();
        }
    }
    public function revoke(Request $request){
        $request->validate(['current_password'=>['required','current_password']]);
        abort_unless(config('session.driver')==='database',503,'Session revocation requires database sessions.');
        $user=$request->user();
        $user->setRememberToken(Str::random(60));$user->save();
        $this->revokeDatabaseSessions($user->id);
        Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();
        return redirect()->route('login')->with('status','All database sessions revoked. Sign in again.');
    }
}
