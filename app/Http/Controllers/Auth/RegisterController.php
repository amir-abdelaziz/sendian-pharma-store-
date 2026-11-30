<?php

namespace App\Http\Controllers\Auth;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Services\OnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['documentTypes' => DocumentType::cases()]);
    }

    public function store(Request $request, OnboardingService $onboarding): RedirectResponse
    {
        $docMax = (int) config('sendian.uploads.document_max_kb');
        $rules = [
            'pharmacy_name' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-\s]{6,40}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'address_line' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'delivery_notes' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('sendian.uploads.logo_max_kb')],
        ];
        foreach (DocumentType::cases() as $type) {
            $rules['documents.'.$type->value] = ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.$docMax];
        }
        $attributes = ['logo' => __('Pharmacy logo')];
        foreach (DocumentType::cases() as $type) {
            $attributes['documents.'.$type->value] = $type->label();
        }
        $data = $request->validate($rules, [], $attributes);

        $user = $onboarding->register($data, $request->file('documents'), $request->file('logo'));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('pharmacy.status')->with('status', __('Your application was received and is pending review.'));
    }
}
