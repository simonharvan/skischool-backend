<?php

namespace Tests;

use App\Instructor;
use App\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Notification;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function adminHeaders(?User $user = null): array
    {
        $user = $user ?: User::factory()->create();

        return ['Authorization' => 'Bearer ' . auth('api')->login($user)];
    }

    protected function instructorHeaders(?Instructor $instructor = null): array
    {
        $instructor = $instructor ?: Instructor::factory()->create();

        return ['Authorization' => 'Bearer ' . auth('instructors')->login($instructor)];
    }
}
