<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function __construct(private Google2FA $totp) {}

    /** Login step two. */
    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('two_factor.user')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = User::find($request->session()->get('two_factor.user'));
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('login');
        }
        $request->validate(['code' => ['required', 'string', 'max:40']]);
        $code = preg_replace('/\s+/', '', (string) $request->input('code'));
        $ok = preg_match('/^\d{6}$/', $code) && $this->totp->verifyKey($user->two_factor_secret, $code);
        if (! $ok) {
            $codes = $user->two_factor_recovery_codes ?? [];
            foreach ($codes as $i => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($codes[$i]);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                    $ok = true;
                    break;
                }
            }
        }
        if (! $ok) {
            throw ValidationException::withMessages(['code' => __('The code is not valid.')]);
        }
        Auth::login($user, (bool) $request->session()->pull('two_factor.remember'));
        $request->session()->forget('two_factor.user');
        $request->session()->regenerate();

        return redirect()->intended(route('staff.dashboard'));
    }

    /** Staff security page: enrol / view state. */
    public function show(Request $request): View
    {
        $user = $request->user();
        $qr = null;
        $secret = null;
        if (! $user->hasTwoFactorEnabled()) {
            $secret = $request->session()->get('two_factor.pending_secret') ?? $this->totp->generateSecretKey(32);
            $request->session()->put('two_factor.pending_secret', $secret);
            $uri = $this->totp->getQRCodeUrl(config('sendian.company_name'), $user->email, $secret);
            $qr = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);
            $qr = trim(substr($qr, strpos($qr, "\n") + 1));
        }

        return view('staff.two-factor', ['qr' => $qr, 'secret' => $secret, 'enabled' => $user->hasTwoFactorEnabled(), 'recoveryCodes' => $request->session()->get('two_factor.codes')]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get('two_factor.pending_secret');
        $request->validate(['code' => ['required', 'digits:6']]);
        if (! $secret || ! $this->totp->verifyKey($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('The code is not valid.')]);
        }
        $plain = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $plain),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('two_factor.pending_secret');
        Audit::log('staff.two_factor_enabled', $user);

        return redirect()->route('staff.two-factor.show')->with('two_factor.codes', $plain)->with('status', __('Two-factor authentication is on.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Audit::log('staff.two_factor_disabled', $user);

        return redirect()->route('staff.two-factor.show')->with('status', __('Two-factor authentication is off.'));
    }
}
