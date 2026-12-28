<?php

test('a guest at the bare address ends at the login page', function () {
    $this->followingRedirects()->get('/')->assertOk()->assertSee('Log in');
});
