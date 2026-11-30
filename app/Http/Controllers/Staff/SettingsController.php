<?php

namespace App\Http\Controllers\Staff;

use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function payment(Settings $settings): View
    {
        return view('staff.settings.payment', ['payment' => $settings->get(Settings::PAYMENT), 'catalog' => $settings->get(Settings::CATALOG), 'complete' => $settings->bankDetailsComplete($settings->get(Settings::PAYMENT)['bank'])]);
    }

    public function updatePayment(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'bank_transfer_enabled' => ['nullable', 'boolean'],
            'cod_enabled' => ['nullable', 'boolean'],
            'bank.beneficiary_name' => ['nullable', 'string', 'max:150'],
            'bank.bank_name' => ['nullable', 'string', 'max:150'],
            'bank.account_number' => ['nullable', 'string', 'max:60', 'regex:/^[0-9A-Za-z\- ]*$/'],
            'bank.iban' => ['nullable', 'string', 'max:42', 'regex:/^[A-Za-z]{2}[0-9A-Za-z ]{10,40}$/'],
            'bank.swift' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{8}([A-Za-z0-9]{3})?$/'],
            'bank.instructions' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'bank.beneficiary_name' => __('Beneficiary name'), 'bank.bank_name' => __('Bank name'), 'bank.account_number' => __('Account number'),
            'bank.iban' => __('IBAN'), 'bank.swift' => __('SWIFT / BIC'), 'bank.instructions' => __('Payment instructions'),
        ]);
        $bank = array_map(fn ($v) => trim((string) $v), ($data['bank'] ?? []) + ['beneficiary_name' => '', 'bank_name' => '', 'account_number' => '', 'iban' => '', 'swift' => '', 'instructions' => '']);
        $bank['iban'] = strtoupper(str_replace(' ', '', $bank['iban']));
        $bank['swift'] = strtoupper($bank['swift']);
        $enableBank = $request->boolean('bank_transfer_enabled');
        if ($enableBank && ! $settings->bankDetailsComplete($bank)) {
            throw ValidationException::withMessages(['bank_transfer_enabled' => __('Enter the beneficiary name, bank name and account number before enabling bank transfer.')]);
        }
        $settings->put(Settings::PAYMENT, ['bank_transfer_enabled' => $enableBank, 'cod_enabled' => $request->boolean('cod_enabled'), 'bank' => $bank]);

        return redirect()->route('staff.settings.payment')->with('status', __('Payment settings were saved.'));
    }

    public function updateCatalog(Request $request, Settings $settings): RedirectResponse
    {
        $settings->put(Settings::CATALOG, ['show_original_price' => $request->boolean('show_original_price')]);

        return redirect()->route('staff.settings.payment')->with('status', __('Catalog settings were saved.'));
    }

    public function audit(Request $request): View
    {
        $f = $request->validate(['action' => ['nullable', 'string', 'max:80'], 'actor' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $logs = AuditLog::query()->with('actor:id,name')
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], $v).'%'))
            ->when($f['actor'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')->paginate(30)->withQueryString();

        return view('staff.settings.audit', ['logs' => $logs, 'filters' => $f, 'actors' => User::where('type', 'staff')->orderBy('name')->get(['id', 'name'])]);
    }

    public function staff(): View
    {
        return view('staff.settings.staff', ['users' => User::where('type', 'staff')->orderBy('name')->get(), 'roles' => StaffRole::cases()]);
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'lowercase', 'max:255', 'unique:users,email'],
            'staff_role' => ['required', Rule::enum(StaffRole::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $user = User::create($data + ['type' => 'staff', 'email_verified_at' => now(), 'locale' => app()->getLocale()]);
        Audit::log('staff.created', $user, null, ['email' => $user->email, 'role' => $user->staff_role->value]);

        return redirect()->route('staff.settings.staff')->with('status', __('The staff account was created.'));
    }

    public function updateStaff(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(['staff_role' => ['required', Rule::enum(StaffRole::class)], 'is_active' => ['nullable', 'boolean'], 'reset_two_factor' => ['nullable', 'boolean']]);
        $active = $request->boolean('is_active');
        if ($user->is($request->user()) && (! $active || $data['staff_role'] !== 'admin')) {
            throw ValidationException::withMessages(['staff_role' => __('You cannot remove your own administrator access.')]);
        }
        $before = ['role' => $user->staff_role->value, 'is_active' => $user->is_active];
        $user->forceFill(['staff_role' => $data['staff_role'], 'is_active' => $active]);
        if ($request->boolean('reset_two_factor')) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
        }
        if (! $active) {
            $user->forceFill(['remember_token' => Str::random(60)]);
        }
        $user->save();
        Audit::log('staff.updated', $user, $before, ['role' => $user->staff_role->value, 'is_active' => $user->is_active, 'two_factor_reset' => $request->boolean('reset_two_factor')]);

        return redirect()->route('staff.settings.staff')->with('status', __('The staff account was updated.'));
    }
}
