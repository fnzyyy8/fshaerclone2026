<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('customers', function (User $user) {
    return $user->is_active
        && $user->hasAnyRole(['sk', 'sr', 'gas_in', 'cgp', 'admin', 'super_admin', 'tracer', 'customer_inputer']);
});
