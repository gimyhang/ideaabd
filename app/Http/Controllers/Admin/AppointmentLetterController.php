<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppointmentLetter;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\Appointment;
use App\Support\SellerProfile;
use Illuminate\Http\Request;

/** Appointment letters of sales representatives. It sets out pay, so only the administrator may open it. */
class AppointmentLetterController extends Controller
{
    public function edit(User $user)
    {
        $this->authorizeFor($user);

        return view('admin.registrations.appointment', ['user' => $user, 'data' => Appointment::dataFor($user),
            'saved' => AppointmentLetter::where('user_id', $user->id)->exists()]);
    }

    public function save(Request $request, User $user)
    {
        $this->authorizeFor($user);

        $bangla = array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9));
        foreach (['year', 'salary', 'commission_percent', 'arrive_minutes'] as $key) {
            if (is_string($value = $request->input($key))) {
                $request->merge([$key => str_replace([',', '৳', '%', ' '], '', strtr($value, $bangla))]);
            }
        }

        $data = $request->validate([
            'year'               => ['required', 'digits:4'],
            'publisher'          => ['required', 'string', 'max:150'],
            'letter_date'        => ['required', 'date'],
            'name'               => ['required', 'string', 'max:150'],
            'guardian'           => ['nullable', 'string', 'max:250'],
            'address'            => ['nullable', 'string', 'max:500'],
            'phone'              => ['nullable', 'string', 'max:25'],
            'salutation'         => ['required', 'in:জনাব,জনাবা,জনাব/জনাবা'],
            'start_date'         => ['required', 'date'],
            'end_date'           => ['required', 'date', 'after_or_equal:start_date'],
            'salary'             => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'timing'             => ['required', 'in:' . implode(',', array_keys(Appointment::TIMINGS))],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'target'             => ['nullable', 'string', 'max:250'],
            'allowance'          => ['nullable', 'string', 'max:300'],
            'arrive_minutes'     => ['nullable', 'integer', 'min:0', 'max:600'],
            'signatory'          => ['nullable', 'string', 'max:150'],
            'signatory_title'    => ['nullable', 'string', 'max:150'],
            'clauses'            => ['nullable', 'string', 'max:6000'],
            'duties'             => ['nullable', 'string', 'max:6000'],
            'terms'              => ['nullable', 'string', 'max:6000'],
        ], [
            'required'                => ':attribute দিন।',
            'end_date.after_or_equal' => 'শেষের তারিখ শুরুর তারিখের আগে হতে পারে না।',
            'numeric'                 => ':attribute সংখ্যায় লিখুন।',
        ], [
            'year' => 'সাল', 'publisher' => 'প্রকাশনীর নাম', 'letter_date' => 'পত্রের তারিখ', 'name' => 'প্রার্থীর নাম',
            'start_date' => 'শুরুর তারিখ', 'end_date' => 'শেষের তারিখ', 'salary' => 'সম্মানী', 'commission_percent' => 'কমিশনের হার',
        ]);

        // emptied wording goes back to the default
        $default = Appointment::defaultWording();
        foreach (array_keys(Appointment::WORDING) as $key) {
            $data[$key] = filled($data[$key] ?? null) ? $data[$key] : $default[$key];
        }
        $data = array_map(fn ($value) => $value ?? '', $data);

        AppointmentLetter::updateOrCreate(['user_id' => $user->id], ['data' => $data, 'updated_by' => auth()->id()]);
        if ($request->boolean('make_default')) {
            AppointmentLetter::updateOrCreate(['user_id' => null], [
                'data' => array_intersect_key($data, Appointment::WORDING), 'updated_by' => auth()->id(),
            ]);
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return $request->input('then') === 'print'
            ? redirect()->route('admin.registrations.appointment-print', $user)
            : redirect()->route('admin.registrations.appointment', $user)->with('success', 'নিয়োগপত্র সংরক্ষণ করা হয়েছে।');
    }

    public function print(User $user)
    {
        $this->authorizeFor($user);

        return response()->view('admin.registrations.appointment-print', ['user' => $user, 'data' => Appointment::dataFor($user)], 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeFor(User $user): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($user->role === User::ROLE_SELLER || $user->reg_type === 'seller', 404);
        // a shop or company is not an employee
        abort_if(SellerProfile::type(is_array($user->reg_data) ? $user->reg_data : []) === 'business', 404);
    }
}
