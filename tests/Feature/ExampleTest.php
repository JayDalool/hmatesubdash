<?php

use App\Models\User;

it('opens the dashboard from the bare address', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/')->assertRedirect('/dashboard');
});
