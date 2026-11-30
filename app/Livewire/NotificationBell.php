<?php

namespace App\Livewire;

use App\Models\StaffNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class NotificationBell extends Component
{
    public function render(): View
    {
        $user = Auth::user();
        $count = $user?->isStaff()
            ? StaffNotification::whereNull('read_at')->whereIn('permission', $user->staff_role?->permissions() ?? [])->count()
            : 0;

        return view('livewire.notification-bell', ['count' => $count]);
    }
}
