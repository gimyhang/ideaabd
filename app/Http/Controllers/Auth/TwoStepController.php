<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AdminAccessService;
use App\Services\BarcodeService;
use App\Support\OtpGuard;
use App\Support\SafeRedirect;
use App\Support\TwoStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoStepController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! TwoStep::on($user) || TwoStep::passed($request, $user)) {
            return redirect()->to($user->isAdmin() ? route('admin.dashboard') : route('home'));
        }

        return view('auth.two-step');
    }

    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|max:20'], ['code.required' => 'কোডটি লিখুন।']);
        $user = $request->user();
        if (! TwoStep::on($user)) {
            return redirect()->route('home');
        }
        if (! TwoStep::accept($user, $data['code'])) {
            $why = OtpGuard::locked('two-step', (string) $user->id) ? 'অনেকবার ভুল কোড দেওয়া হয়েছে। ১৫ মিনিট পরে চেষ্টা করুন।' : 'কোডটি মেলেনি। অ্যাপের এখনকার কোডটি লিখুন।';

            return back()->withErrors(['code' => $why]);
        }
        $to = SafeRedirect::sanitize($request->session()->pull('url.intended'), $user->isAdmin() ? route('admin.dashboard') : route('home'));
        $request->session()->regenerate();
        $request->session()->put(TwoStep::SESSION_KEY, $user->id);
        $answer = redirect()->to($to);

        return $request->boolean('trust') ? $answer->withCookie(TwoStep::trustCookie($user)) : $answer;
    }

    /** Password first; then the key and its QR are shown until a code from the app proves it was saved. */
    public function start(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|current_password'], ['password.*' => 'এখনকার পাসওয়ার্ড মেলেনি।']);
        abort_if(TwoStep::on($request->user()), 409);
        $request->session()->put('two_step_new', TwoStep::newSecret());

        return $this->back();
    }

    public function confirm(Request $request, AdminAccessService $log): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:20']);
        $secret = (string) $request->session()->get('two_step_new');
        if ($secret === '' || TwoStep::match($secret, (string) $request->input('code')) === null) {
            return $this->back()->with('error', 'কোডটি মেলেনি। ফোনের সময় ঠিক আছে কি না দেখে নতুন কোডটি লিখুন।');
        }
        $user = $request->user();
        $codes = TwoStep::switchOn($user, $secret);
        $request->session()->forget('two_step_new');
        $request->session()->put(TwoStep::SESSION_KEY, $user->id);
        $log->log('two_step_on', "'{$user->name}' দুই ধাপে লগইন চালু করেছেন", 'user', $user->id);

        return $this->back()->with('two_step_codes', $codes)->with('success', 'দুই ধাপে লগইন চালু হয়েছে। নিচের বাড়তি কোডগুলো এখনই লিখে রাখুন।');
    }

    public function off(Request $request, AdminAccessService $log): RedirectResponse
    {
        $request->validate(['password' => 'required|current_password'], ['password.*' => 'এখনকার পাসওয়ার্ড মেলেনি।']);
        $user = $request->user();
        TwoStep::switchOff($user);
        $log->log('two_step_off', "'{$user->name}' দুই ধাপে লগইন বন্ধ করেছেন", 'user', $user->id);

        return $this->back()->with('success', 'দুই ধাপে লগইন বন্ধ হয়েছে।');
    }

    public static function qr(string $uri): string
    {
        return BarcodeService::generateQrCodeSvg($uri, 200);
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('admin.profile') . '#security');
    }
}
