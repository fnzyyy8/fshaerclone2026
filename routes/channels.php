<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Project list changes. Every active user may listen: all roles pick projects in their forms.
Broadcast::channel('projects', function (User $user) {
    return $user->is_active;
});

Broadcast::channel('customers', function (User $user) {
    return $user->is_active
        && $user->hasAnyRole(['sk', 'sr', 'gas_in', 'cgp', 'admin', 'super_admin', 'tracer', 'customer_inputer']);
});
