<?php

namespace Tests\Feature\Instructor;

use App\Instructor;
use App\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login()
    {
        Instructor::factory()->create(['email' => 'i@x.sk', 'password' => 'secret12']);

        $this->postJson('/api/instructor/auth/login', ['instructor' => ['email' => 'i@x.sk', 'password' => 'secret12']])
            ->assertOk()->assertJsonStructure(['access_token', 'token_type', 'expires_in']);
        $this->postJson('/api/instructor/auth/login', ['instructor' => ['email' => 'i@x.sk', 'password' => 'bad']])
            ->assertStatus(422);
    }

    public function test_admin_token_does_not_work_for_instructor_routes()
    {
        $this->getJson('/api/instructor/lessons', $this->adminHeaders())->assertUnauthorized();
    }

    public function test_lessons_only_own_and_paginated()
    {
        $me = Instructor::factory()->create();
        Lesson::factory()->count(3)->create(['instructor_id' => $me->id]);
        Lesson::factory()->create();

        $this->getJson('/api/instructor/lessons?limit=2', $this->instructorHeaders($me))
            ->assertOk()
            ->assertJsonCount(2, 'lessons')
            ->assertJsonPath('lessonsCount', 3)
            ->assertJsonStructure(['lessons' => [['id', 'from', 'to', 'name', 'type', 'price', 'status', 'persons_count', 'note']]]);
    }

    public function test_register_device_is_idempotent()
    {
        $me = Instructor::factory()->create();
        $h = $this->instructorHeaders($me);
        $body = ['device' => ['token' => 'abc123', 'type' => 'android']];

        $this->postJson('/api/instructor/devices', $body, $h)->assertOk();
        $this->postJson('/api/instructor/devices', $body, $h)->assertOk();
        $this->assertDatabaseCount('devices', 1);

        $this->getJson('/api/instructor/devices', $h)->assertOk()->assertJsonCount(1, 'devices');
    }

    public function test_me()
    {
        $me = Instructor::factory()->create();
        $this->getJson('/api/instructor/me', $this->instructorHeaders($me))
            ->assertOk()->assertJsonFragment(['email' => $me->email]);
    }
}
