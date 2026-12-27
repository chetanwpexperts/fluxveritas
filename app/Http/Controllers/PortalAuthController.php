<?php
namespace App\Http\Controllers;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
class PortalAuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'organization' => ['required','string','max:150'],
            'name' => ['required','string','max:150'],
            'email' => ['required','email','max:255','unique:users,email',\App\Portal\EmailPolicy::rule()],
            'password' => ['required','confirmed','max:72',Password::min(12)],
        ]);
        $user = DB::transaction(function () use ($data) {
            $org = Organization::create([
                'name'=>$data['organization'],
                'slug'=>Str::limit(Str::slug($data['organization']) ?: 'organization', 100, '').'-'.Str::uuid(),
            ]);
            $user = new User(['name'=>$data['name'],'email'=>$data['email'],'password'=>$data['password']]);
            $user->organization_id = $org->id;
            $user->role = 'owner';
            $user->is_active = true;
            $user->save();
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('dashboard');
    }
    public function login(Request $request)
    {
        $data = $request->validate(['email'=>['required','email','max:255'],'password'=>['required','string','max:4096']]);
        if (!Auth::validate($data + ['is_active'=>true])) {
            return back()->withErrors(['email'=>'Invalid credentials.'])->onlyInput('email');
        }
        $user = Auth::getLastAttempted();
        $request->session()->regenerate();
        if (\App\Portal\TwoFactor::enabled($user)) {
            // Password is right; the session is signed in only after the authenticator code.
            $request->session()->put('two_factor_login', ['id'=>$user->id,'at'=>time(),'tries'=>0]);
            return redirect()->route('two-factor.challenge');
        }
        Auth::login($user);
        return redirect()->intended(route('dashboard'));
    }
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
