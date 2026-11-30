<x-layouts.staff :title="__('Team')">
    <x-page-header :title="__('Team')" :subtitle="__('Staff accounts and their roles. Each role only sees and changes what it is responsible for.')" />
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @foreach ($users as $member)
                <form method="POST" action="{{ route('staff.settings.staff.update', $member) }}" class="card card-body">
                    @csrf @method('PUT')
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-40 flex-1"><p class="font-semibold text-navy-900">{{ $member->name }}</p><p class="text-sm text-slate-600"><x-ltr>{{ $member->email }}</x-ltr></p>
                            <p class="mt-1 text-xs">@if ($member->hasTwoFactorEnabled())<x-badge tone="emerald">{{ __('Two-factor on') }}</x-badge>@else<x-badge tone="amber">{{ __('Two-factor not set up') }}</x-badge>@endif</p></div>
                        <div><label class="field-label" for="role-{{ $member->id }}">{{ __('Role') }}</label><select id="role-{{ $member->id }}" name="staff_role" class="input">@foreach ($roles as $role)<option value="{{ $role->value }}" @selected($member->staff_role === $role)>{{ $role->label() }}</option>@endforeach</select></div>
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="checkbox" @checked($member->is_active)> {{ __('Active') }}</label>
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="reset_two_factor" value="1" class="checkbox"> {{ __('Reset two-factor') }}</label>
                        <button class="btn btn-secondary">{{ __('Save') }}<span class="sr-only"> {{ $member->name }}</span></button>
                    </div>
                </form>
            @endforeach
        </div>
        <form method="POST" action="{{ route('staff.settings.staff.store') }}" class="card card-body h-fit space-y-3" novalidate>
            @csrf
            <h2 class="card-title">{{ __('Add staff member') }}</h2>
            <x-field name="name" :label="__('Name')" required id="new-staff-name" />
            <x-field name="email" type="email" :label="__('Email address')" required ltr id="new-staff-email" />
            <x-field name="staff_role" as="select" :label="__('Role')" required :options="\App\Enums\StaffRole::options()" id="new-staff-role" />
            <x-field name="password" type="password" :label="__('Temporary password')" required ltr autocomplete="new-password" id="new-staff-password" :hint="__('At least 10 characters, with letters and numbers.')" />
            <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required ltr autocomplete="new-password" id="new-staff-password2" />
            <button class="btn btn-primary">{{ __('Create staff account') }}</button>
        </form>
    </div>
</x-layouts.staff>
