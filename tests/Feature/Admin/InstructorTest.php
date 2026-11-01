<?php

namespace Tests\Feature\Admin;

use App\Instructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorTest extends TestCase
{
    use RefreshDatabase;

    private array $shape = ['id', 'name', 'email', 'phone', 'gender', 'teaching'];

    public function test_index_lists_and_filters_teaching()
    {
        Instructor::factory()->create(['teaching' => 'ski']);
        Instructor::factory()->create(['teaching' => 'snb']);
        Instructor::factory()->create(['teaching' => 'both']);
        $h = $this->adminHeaders();

        $this->getJson('/api/admin/instructors', $h)
            ->assertOk()->assertJsonCount(3, 'instructors')
            ->assertJsonStructure(['instructors' => [$this->shape]]);
        $this->getJson('/api/admin/instructors?teaching=ski', $h)->assertJsonCount(2, 'instructors');
    }

    public function test_index_with_date_includes_attendance_and_placeholder()
    {
        $present = Instructor::factory()->create();
        Instructor::factory()->create();
        Instructor::factory()->create(['email' => 'docasny@instruktor.sk']);
        $present->attendances()->create(['from' => '2025-01-15 08:30:00', 'to' => '2025-01-15 16:00:00']);

        $this->getJson('/api/admin/instructors?date=2025-01-15', $this->adminHeaders())
            ->assertOk()->assertJsonCount(2, 'instructors');
    }

    public function test_store_update_destroy()
    {
        $h = $this->adminHeaders();
        $body = ['instructor' => [
            'name' => 'Jane', 'email' => 'jane@x.sk', 'phone' => '0900000001',
            'gender' => 'female', 'teaching' => 'both', 'password' => 'secret12',
        ]];

        $id = $this->postJson('/api/admin/instructors', $body, $h)
            ->assertOk()->assertJsonStructure(['instructor' => $this->shape])
            ->json('instructor.id');

        $this->postJson('/api/admin/instructors', $body, $h)->assertStatus(422);

        $body['instructor']['name'] = 'Janet';
        unset($body['instructor']['password']);
        $this->putJson("/api/admin/instructors/$id", $body, $h)
            ->assertOk()->assertJsonPath('instructor.name', 'Janet');

        $this->deleteJson("/api/admin/instructors/$id", [], $h)->assertOk();
        $this->assertSoftDeleted('instructors', ['id' => $id]);
    }

    public function test_stored_instructor_can_log_in_to_instructor_app()
    {
        $this->postJson('/api/admin/instructors', ['instructor' => [
            'name' => 'Jane', 'email' => 'jane@x.sk', 'phone' => '0900000001',
            'gender' => 'female', 'teaching' => 'both', 'password' => 'secret12',
        ]], $this->adminHeaders())->assertOk();

        $this->postJson('/api/instructor/auth/login', ['instructor' => ['email' => 'jane@x.sk', 'password' => 'secret12']])
            ->assertOk()->assertJsonStructure(['access_token']);
    }
}
