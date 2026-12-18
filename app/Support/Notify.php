<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Notification;

class Notify
{
    /** Avisa en la campana del panel a todo usuario activo que tenga el permiso. */
    public static function staff(string $permission, string $title, string $message, string $url): void
    {
        $users = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->can($permission));

        Notification::send($users, new SystemNotification($title, $message, $url));
    }
}
